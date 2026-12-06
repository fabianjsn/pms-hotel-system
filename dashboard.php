<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_role(['admin', 'resepsionis']);
$pdo = get_db();
ensure_privacy_columns($pdo);

// Handle POST actions on Room Rack (Quick Check-In, Quick Mark Clean VC, Activate OOO -> VC)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'quick_checkin') {
        $roomId   = (int)($_POST['room_id'] ?? 0);
        $nik      = trim($_POST['nik'] ?? '');
        $nama     = trim($_POST['nama_lengkap'] ?? '');
        $noHp     = trim($_POST['no_hp'] ?? '');
        $checkin  = trim($_POST['tgl_checkin'] ?? '');
        $checkout    = trim($_POST['tgl_checkout'] ?? '');
        $sumber      = sanitize_enum($_POST['sumber'] ?? 'Walk-In', ['Walk-In', 'Direct', 'Traveloka', 'Tiket.com', 'Booking.com', 'Agoda'], 'Walk-In');
        $isDnd       = isset($_POST['is_dnd']) ? 1 : 0;
        $isIncognito = isset($_POST['is_incognito']) ? 1 : 0;

        if ($roomId <= 0 || $nama === '' || $nik === '' || $noHp === '') {
            set_flash('error', 'Data tamu (NIK, Nama Lengkap, dan No. HP) wajib diisi untuk Check-In.');
            header('Location: dashboard.php');
            exit;
        }

        try {
            $pdo->beginTransaction();

            // Lock room row to prevent race condition double-booking
            $lockStmt = $pdo->prepare('SELECT r.*, rt.harga_per_malam FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id WHERE r.id = ? FOR UPDATE');
            $lockStmt->execute([$roomId]);
            $lockedRoom = $lockStmt->fetch();

            $avail = check_room_availability($pdo, $roomId, $checkin, $checkout, null, true);
            if (!$avail['available']) {
                $pdo->rollBack();
                set_flash('error', $avail['reason']);
                header('Location: dashboard.php');
                exit;
            }

            // Find or insert guest by NIK
            $gStmt = $pdo->prepare('SELECT id FROM guests WHERE nik = ? LIMIT 1');
            $gStmt->execute([$nik]);
            $guestId = $gStmt->fetchColumn();
            if ($guestId) {
                $pdo->prepare('UPDATE guests SET nama_lengkap = ?, no_hp = ? WHERE id = ?')->execute([$nama, $noHp, $guestId]);
            } else {
                $pdo->prepare('INSERT INTO guests (nik, nama_lengkap, no_hp) VALUES (?, ?, ?)')->execute([$nik, $nama, $noHp]);
                $guestId = (int)$pdo->lastInsertId();
            }

            $nights = calculate_nights($checkin, $checkout);
            $rate = (float)$lockedRoom['harga_per_malam'];
            $subtotal = $nights * $rate;
            $tax = $subtotal * 0.10;
            $total = $subtotal + $tax;
            $kode = generate_booking_code($pdo);

            $ins = $pdo->prepare("
                INSERT INTO reservations
                (kode_booking, guest_id, room_id, user_id, tgl_checkin, tgl_checkout, jumlah_malam, harga_per_malam, pajak, total_bayar, status, sumber, is_dnd, is_incognito)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Checked-In', ?, ?, ?)
            ");
            $ins->execute([$kode, $guestId, $roomId, $user['id'], $checkin, $checkout, $nights, $rate, $tax, $total, $sumber, $isDnd, $isIncognito]);

            $pdo->prepare("UPDATE rooms SET status = 'OCC', catatan = NULL WHERE id = ?")->execute([$roomId]);

            $pdo->commit();
            set_flash('success', "Check-In berhasil! Kamar {$lockedRoom['nomor_kamar']} kini Occupied (OCC) atas nama {$nama} ({$kode}).");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            log_app_error('QUICK_CHECKIN', $e);
            set_flash('error', 'Terjadi kesalahan saat memproses Check-In. Silakan coba lagi.');
        }
        header('Location: dashboard.php');
        exit;
    }

    if ($action === 'mark_vc') {
        $roomId = (int)($_POST['room_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id, nomor_kamar, status FROM rooms WHERE id = ?');
        $stmt->execute([$roomId]);
        $r = $stmt->fetch();
        if ($r && in_array($r['status'], ['VD', 'OOO'], true)) {
            $pdo->prepare("UPDATE rooms SET status = 'VC', catatan = NULL WHERE id = ?")->execute([$roomId]);
            $pdo->prepare('INSERT INTO housekeeping_logs (room_id, user_id, status_sebelum, status_sesudah, catatan) VALUES (?, ?, ?, ?, ?)')
                ->execute([$roomId, $user['id'], $r['status'], 'VC', 'Diperbarui cepat dari Room Rack']);
            set_flash('success', "Kamar {$r['nomor_kamar']} berhasil diubah menjadi Vacant Clean (VC) dan siap dijual.");
        }
        header('Location: dashboard.php');
        exit;
    }
}

// Filters from GET
$defaultIn  = date('Y-m-d');
$defaultOut = date('Y-m-d', strtotime('+2 days'));
$reqIn      = trim($_GET['checkin'] ?? $defaultIn);
$reqOut     = trim($_GET['checkout'] ?? $defaultOut);
$filterAvail = isset($_GET['cek_avail']) && $_GET['cek_avail'] === '1';
$filterStatus = $_GET['status'] ?? 'all';
$filterFloor  = $_GET['floor'] ?? 'all';
$filterSearch = trim($_GET['q'] ?? '');

$dateValid = ($reqIn !== '' && $reqOut !== '' && $reqOut > $reqIn);

// Fetch all rooms with room type & current active Checked-In reservation (if any)
$roomsSql = "
    SELECT r.*, rt.nama_tipe, rt.harga_per_malam, rt.kapasitas,
           res.id AS active_res_id, res.kode_booking, res.tgl_checkin, res.tgl_checkout,
           res.total_bayar, res.sumber, res.is_dnd, res.is_incognito,
           g.nama_lengkap AS guest_name, g.no_hp AS guest_phone
    FROM rooms r
    JOIN room_types rt ON rt.id = r.room_type_id
    LEFT JOIN reservations res ON res.room_id = r.id AND res.status = 'Checked-In'
    LEFT JOIN guests g ON g.id = res.guest_id
    ORDER BY r.lantai ASC, r.nomor_kamar ASC
";
$allRooms = $pdo->query($roomsSql)->fetchAll();

// Find conflicting reservations for the requested range [reqIn, reqOut) to flag or filter
$conflictMap = [];
if ($dateValid) {
    $cStmt = $pdo->prepare("
        SELECT res.room_id, res.kode_booking, res.tgl_checkin, res.tgl_checkout, res.status, g.nama_lengkap
        FROM reservations res
        JOIN guests g ON g.id = res.guest_id
        WHERE res.status IN ('Booked', 'Checked-In')
          AND res.tgl_checkin < :req_out
          AND res.tgl_checkout > :req_in
    ");
    $cStmt->execute([':req_out' => $reqOut, ':req_in' => $reqIn]);
    foreach ($cStmt->fetchAll() as $row) {
        $conflictMap[(int)$row['room_id']] = $row;
    }
}

// KPI Counts
$totalRooms = count($allRooms);
$cntVC = 0; $cntOCC = 0; $cntVD = 0; $cntOOO = 0;
foreach ($allRooms as $rm) {
    match ($rm['status']) {
        'VC'  => $cntVC++,
        'OCC' => $cntOCC++,
        'VD'  => $cntVD++,
        'OOO' => $cntOOO++,
        default => null,
    };
}
$occPct = $totalRooms > 0 ? round(($cntOCC / $totalRooms) * 100, 1) : 0;

// Available floors
$floors = array_unique(array_map(static fn($r) => (int)$r['lantai'], $allRooms));
sort($floors);

// Filter displayed rooms
$displayRooms = array_filter($allRooms, static function ($r) use ($filterStatus, $filterFloor, $filterSearch, $filterAvail, $dateValid, $conflictMap) {
    if ($filterStatus !== 'all' && $r['status'] !== $filterStatus) {
        return false;
    }
    if ($filterFloor !== 'all' && (string)$r['lantai'] !== (string)$filterFloor) {
        return false;
    }
    if ($filterSearch !== '') {
        $needle = mb_strtolower($filterSearch);
        $hay = mb_strtolower($r['nomor_kamar'] . ' ' . $r['nama_tipe'] . ' ' . ($r['guest_name'] ?? '') . ' ' . ($r['kode_booking'] ?? ''));
        if (!str_contains($hay, $needle)) {
            return false;
        }
    }
    if ($filterAvail && $dateValid) {
        if ($r['status'] === 'OOO' || isset($conflictMap[(int)$r['id']])) {
            return false;
        }
    }
    return true;
});

// Upcoming Booked reservations
$upcomingBookings = $pdo->query("
    SELECT res.*, r.nomor_kamar, rt.nama_tipe, g.nama_lengkap
    FROM reservations res
    JOIN rooms r ON r.id = res.room_id
    JOIN room_types rt ON rt.id = r.room_type_id
    JOIN guests g ON g.id = res.guest_id
    WHERE res.status = 'Booked'
    ORDER BY res.tgl_checkin ASC
    LIMIT 5
")->fetchAll();

render_layout_start(
    'Dashboard Utama — Room Rack',
    'dashboard',
    'Dashboard Utama — Room Rack',
    'Visual status kamar berwarna secara real-time, cek ketersediaan anti-double-booking, dan aksi cepat Check-In / Check-Out.',
    ['href' => 'reservations.php', 'label' => 'Reservasi Baru', 'icon' => 'add_circle']
);
?>

  <!-- 4 Kartu KPI Ringkas -->
  <section aria-label="Ringkasan Status Kamar" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <article class="rounded-xl bg-white border border-slate-200 p-5 shadow-xs">
      <div class="flex items-start justify-between">
        <div>
          <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Kamar</span>
          <div class="mt-2 flex items-baseline gap-2">
            <span class="font-headline font-bold text-3xl text-slate-800 tabular-nums"><?= $totalRooms ?></span>
            <span class="text-xs font-medium text-slate-400"><?= count($floors) ?> Lantai</span>
          </div>
        </div>
        <div class="w-10 h-10 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center">
          <span class="material-symbols-outlined">apartment</span>
        </div>
      </div>
      <div class="mt-3 text-xs text-slate-400">Inventori unit aktif The Alana Bali</div>
    </article>

    <article class="rounded-xl bg-white border border-emerald-200/80 p-5 shadow-xs">
      <div class="flex items-start justify-between">
        <div>
          <span class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Vacant Clean (VC)</span>
          <div class="mt-2 flex items-baseline gap-2">
            <span class="font-headline font-bold text-3xl text-emerald-700 tabular-nums"><?= $cntVC ?></span>
            <span class="text-xs font-medium text-emerald-600/80">Siap Check-In</span>
          </div>
        </div>
        <div class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
          <span class="material-symbols-outlined">check_circle</span>
        </div>
      </div>
      <div class="mt-3 text-xs text-slate-400">Terverifikasi bersih oleh Housekeeping</div>
    </article>

    <article class="rounded-xl bg-white border border-sky-200/80 p-5 shadow-xs">
      <div class="flex items-start justify-between">
        <div>
          <span class="text-xs font-semibold uppercase tracking-wider text-sky-700">Occupied (OCC)</span>
          <div class="mt-2 flex items-baseline gap-2">
            <span class="font-headline font-bold text-3xl text-sky-700 tabular-nums"><?= $cntOCC ?></span>
            <span class="text-xs font-medium text-sky-600/80 tabular-nums">Okupansi <?= $occPct ?>%</span>
          </div>
        </div>
        <div class="w-10 h-10 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center">
          <span class="material-symbols-outlined">hotel</span>
        </div>
      </div>
      <div class="mt-3 text-xs text-slate-400">Kamar sedang ditempati tamu aktif</div>
    </article>

    <article class="rounded-xl bg-white border border-amber-200/80 p-5 shadow-xs">
      <div class="flex items-start justify-between">
        <div>
          <span class="text-xs font-semibold uppercase tracking-wider text-amber-700">Perlu Tindakan</span>
          <div class="mt-2 flex items-baseline gap-2">
            <span class="font-headline font-bold text-3xl text-amber-700 tabular-nums"><?= $cntVD + $cntOOO ?></span>
            <span class="text-xs font-medium text-amber-600/80 tabular-nums"><?= $cntVD ?> VD • <?= $cntOOO ?> OOO</span>
          </div>
        </div>
        <div class="w-10 h-10 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center">
          <span class="material-symbols-outlined">cleaning_services</span>
        </div>
      </div>
      <div class="mt-3 text-xs text-slate-400">Menunggu pembersihan / perbaikan</div>
    </article>
  </section>

  <!-- Panel Cek Ketersediaan Anti-Double-Booking & Filter Room Rack -->
  <section aria-label="Cek Ketersediaan dan Filter Kamar" class="rounded-2xl bg-white border border-slate-200/90 p-5 shadow-sm flex flex-col gap-4">
    <form method="GET" action="dashboard.php" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
      <label class="md:col-span-3 flex flex-col gap-1">
        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Tgl Check-In</span>
        <input name="checkin" type="date" value="<?= e($reqIn) ?>" class="rounded-xl border-slate-300 bg-slate-50/70 px-3 py-2 font-mono text-xs text-slate-900 focus:border-indigo-600 focus:ring-indigo-600">
      </label>

      <label class="md:col-span-3 flex flex-col gap-1">
        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Tgl Check-Out</span>
        <input name="checkout" type="date" value="<?= e($reqOut) ?>" class="rounded-xl border-slate-300 bg-slate-50/70 px-3 py-2 font-mono text-xs text-slate-900 focus:border-indigo-600 focus:ring-indigo-600">
      </label>

      <label class="md:col-span-2 flex flex-col gap-1">
        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Lantai</span>
        <select name="floor" class="rounded-xl border-slate-300 bg-slate-50/70 px-3 py-2 text-sm text-slate-900 focus:border-indigo-600 focus:ring-indigo-600">
          <option value="all">Semua Lantai</option>
          <?php foreach ($floors as $fl): ?>
            <option value="<?= $fl ?>" <?= (string)$filterFloor === (string)$fl ? 'selected' : '' ?>>Lantai <?= $fl ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="md:col-span-2 flex flex-col gap-1">
        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Cari Kamar / Tamu</span>
        <input name="q" type="search" value="<?= e($filterSearch) ?>" placeholder="101 atau Budi..." class="rounded-xl border-slate-300 bg-slate-50/70 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-600 focus:ring-indigo-600">
      </label>

      <input type="hidden" name="status" value="<?= e($filterStatus) ?>">
      <div class="md:col-span-2 flex gap-2">
        <button type="submit" name="cek_avail" value="1" class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-lg bg-[#1B3F7B] hover:bg-[#153263] text-white font-semibold text-xs shadow-sm transition-colors">
          <span class="material-symbols-outlined text-[17px]">event_available</span>
          <span>Cek Bebas Bentrok</span>
        </button>
        <?php if ($filterAvail || $filterStatus !== 'all' || $filterFloor !== 'all' || $filterSearch !== ''): ?>
          <a href="dashboard.php" title="Reset Filter" class="inline-flex items-center justify-center px-2.5 py-2.5 rounded-xl border border-slate-300 text-slate-600 hover:bg-slate-100">
            <span class="material-symbols-outlined text-[18px]">restart_alt</span>
          </a>
        <?php endif; ?>
      </div>
    </form>

    <!-- Legenda & Chip Filter Status Kamar Berwarna -->
    <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-100">
      <div class="flex flex-wrap items-center gap-2">
        <?php
          $chipUrl = static function (string $st) use ($reqIn, $reqOut, $filterFloor, $filterSearch, $filterAvail): string {
              return 'dashboard.php?' . http_build_query([
                  'status'    => $st,
                  'checkin'   => $reqIn,
                  'checkout'  => $reqOut,
                  'floor'     => $filterFloor,
                  'q'         => $filterSearch,
                  'cek_avail' => $filterAvail ? '1' : '0',
              ]);
          };
          $chips = [
              'all' => ['label' => "Semua ({$totalRooms})", 'active' => 'bg-slate-800 text-white', 'idle' => 'bg-slate-100 text-slate-600 hover:bg-slate-200'],
              'VC'  => ['label' => "VC • Vacant Clean ({$cntVC})", 'active' => 'bg-emerald-100 text-emerald-800 border border-emerald-300', 'idle' => 'bg-emerald-50/70 text-emerald-700 border border-emerald-200/70 hover:bg-emerald-100/70'],
              'OCC' => ['label' => "OCC • Occupied ({$cntOCC})", 'active' => 'bg-sky-100 text-sky-800 border border-sky-300', 'idle' => 'bg-sky-50/70 text-sky-700 border border-sky-200/70 hover:bg-sky-100/70'],
              'VD'  => ['label' => "VD • Vacant Dirty ({$cntVD})", 'active' => 'bg-amber-100 text-amber-900 border border-amber-300', 'idle' => 'bg-amber-50/70 text-amber-800 border border-amber-200/70 hover:bg-amber-100/70'],
              'OOO' => ['label' => "OOO • Out of Order ({$cntOOO})", 'active' => 'bg-rose-100 text-rose-800 border border-rose-300', 'idle' => 'bg-rose-50/70 text-rose-700 border border-rose-200/70 hover:bg-rose-100/70'],
          ];
        ?>
        <?php foreach ($chips as $key => $cfg): ?>
          <a href="<?= e($chipUrl($key)) ?>" class="px-3 py-1.5 rounded-full text-xs font-bold transition-all <?= $filterStatus === $key ? $cfg['active'] : $cfg['idle'] ?>">
            <?= e($cfg['label']) ?>
          </a>
        <?php endforeach; ?>
      </div>

      <div class="text-xs font-medium">
        <?php if ($filterAvail && !$dateValid): ?>
          <span class="text-rose-600 font-semibold">Tanggal Check-Out harus lebih besar dari Check-In!</span>
        <?php elseif ($filterAvail): ?>
          <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-teal-50 text-teal-800 border border-teal-200 font-semibold">
            <span class="material-symbols-outlined text-[15px]">verified</span>
            Menampilkan <?= count($displayRooms) ?> kamar tersedia &amp; bebas double-booking (<?= e(format_tanggal($reqIn)) ?> – <?= e(format_tanggal($reqOut)) ?>)
          </span>
        <?php else: ?>
          <span class="text-slate-500">Menampilkan <?= count($displayRooms) ?> dari <?= $totalRooms ?> unit kamar</span>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <!-- Room Rack Grid View Berwarna -->
  <section aria-label="Room Rack Grid View">
    <?php if (empty($displayRooms)): ?>
      <div class="rounded-2xl bg-white border border-slate-200 p-12 text-center flex flex-col items-center gap-2">
        <span class="material-symbols-outlined text-4xl text-slate-400">bed_off</span>
        <h3 class="font-headline font-bold text-lg text-slate-800">Tidak ada kamar yang sesuai filter</h3>
        <p class="text-sm text-slate-500">Coba ubah rentang tanggal Check-In/Out atau reset filter status kamar.</p>
      </div>
    <?php else: ?>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        <?php foreach ($displayRooms as $r):
          $rid = (int)$r['id'];
          $hasOverlapInRange = $dateValid && isset($conflictMap[$rid]);
          $style = match ($r['status']) {
              'VC' => [
                  'card'   => 'bg-white border-emerald-200/90',
                  'bar'    => 'bg-emerald-400',
                  'badge'  => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
                  'label'  => 'VC • Bersih',
                  'num'    => 'text-slate-800',
              ],
              'OCC' => [
                  'card'   => 'bg-white border-sky-200/90',
                  'bar'    => 'bg-sky-400',
                  'badge'  => 'bg-sky-50 text-sky-700 border border-sky-200',
                  'label'  => 'OCC • Terisi',
                  'num'    => 'text-slate-800',
              ],
              'VD' => [
                  'card'   => 'bg-white border-amber-200/90',
                  'bar'    => 'bg-amber-400',
                  'badge'  => 'bg-amber-50 text-amber-800 border border-amber-200',
                  'label'  => 'VD • Kotor',
                  'num'    => 'text-slate-800',
              ],
              'OOO' => [
                  'card'   => 'bg-white border-rose-200/90',
                  'bar'    => 'bg-rose-400',
                  'badge'  => 'bg-rose-50 text-rose-700 border border-rose-200',
                  'label'  => 'OOO • Perbaikan',
                  'num'    => 'text-slate-800',
              ],
              default => [
                  'card'   => 'bg-white border-slate-200',
                  'bar'    => 'bg-slate-400',
                  'badge'  => 'bg-slate-100 text-slate-700 border border-slate-200',
                  'label'  => $r['status'],
                  'num'    => 'text-slate-800',
              ],
          };
        ?>
          <article class="rounded-xl border <?= $style['card'] ?> overflow-hidden shadow-xs hover:shadow-md transition-all flex flex-col justify-between">
            <div>
              <div class="h-1 w-full <?= $style['bar'] ?>"></div>
              <div class="p-4 flex flex-col gap-3">
                <header class="flex items-start justify-between gap-2">
                  <div>
                    <div class="flex items-center gap-2">
                      <span class="font-mono font-bold text-2xl <?= $style['num'] ?> tabular-nums"><?= e($r['nomor_kamar']) ?></span>
                      <span class="text-[11px] font-semibold px-2 py-0.5 rounded-md bg-white/80 border border-slate-200/80 text-slate-600">Lt. <?= (int)$r['lantai'] ?></span>
                    </div>
                    <p class="text-xs font-medium text-slate-600 mt-0.5"><?= e($r['nama_tipe']) ?></p>
                  </div>
                  <span class="px-2.5 py-1 rounded-full text-[11px] font-bold tracking-wide shadow-sm <?= $style['badge'] ?> shrink-0">
                    <?= e($r['status']) ?>
                  </span>
                </header>

                <?php if ($r['status'] === 'OCC' && $r['guest_name']):
                  $isIncognito = !empty($r['is_incognito']);
                  $isDnd       = !empty($r['is_dnd']);
                  $displayGuest = $isIncognito ? mask_guest_name($r['guest_name']) : $r['guest_name'];
                ?>
                  <div class="rounded-lg bg-sky-50/80 border border-sky-200/70 px-3 py-2 flex flex-col gap-1">
                    <div class="flex items-center justify-between gap-2">
                      <span class="text-xs font-semibold text-sky-900 truncate" title="<?= $isIncognito ? 'Mode Privasi Incognito' : e($r['guest_name']) ?>">
                        <?= e($displayGuest) ?>
                      </span>
                      <span class="font-mono text-[11px] font-medium text-sky-700 shrink-0">Out <?= e(date('d/m', strtotime($r['tgl_checkout']))) ?></span>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-1">
                      <span class="font-mono text-[10px] text-sky-700/75"><?= e($r['kode_booking']) ?> • <?= e($r['sumber']) ?></span>
                      <?php if ($isDnd || $isIncognito): ?>
                        <div class="flex items-center gap-1">
                          <?php if ($isDnd): ?>
                            <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-[9px] font-bold" title="Do Not Disturb">
                              <span class="material-symbols-outlined text-[10px]">do_not_disturb_on</span>DND
                            </span>
                          <?php endif; ?>
                          <?php if ($isIncognito): ?>
                            <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[9px] font-bold" title="Incognito / Privasi">
                              <span class="material-symbols-outlined text-[10px]">visibility_off</span>Incognito
                            </span>
                          <?php endif; ?>
                        </div>
                      <?php endif; ?>
                    </div>
                  </div>
                <?php elseif ($r['status'] === 'OOO'): ?>
                  <div class="rounded-lg bg-rose-50/80 border border-rose-200/70 px-3 py-2 text-xs font-medium text-rose-800 line-clamp-2">
                    <?= e($r['catatan'] ?: 'Dalam perbaikan teknis') ?>
                  </div>
                <?php elseif ($r['status'] === 'VD'): ?>
                  <div class="rounded-lg bg-amber-50/80 border border-amber-200/70 px-3 py-2 text-xs font-medium text-amber-800 line-clamp-2">
                    <?= e($r['catatan'] ?: 'Perlu dibersihkan oleh Housekeeping') ?>
                  </div>
                <?php else: ?>
                  <div class="rounded-lg bg-emerald-50/80 border border-emerald-200/70 px-3 py-2 text-xs font-medium text-emerald-700 flex items-center justify-between">
                    <span>Siap untuk Check-In tamu</span>
                    <?php if ($hasOverlapInRange): ?>
                      <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-mono text-[10px] font-semibold">Booked</span>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>

                <div class="flex items-center justify-between pt-2 border-t border-slate-200/60 text-xs">
                  <span class="font-mono font-semibold text-slate-800 tabular-nums"><?= e(format_rupiah($r['harga_per_malam'])) ?><span class="text-slate-400 font-normal">/mlm</span></span>
                  <span class="font-mono text-slate-500">Ext. <?= e($r['ext_telepon']) ?></span>
                </div>
              </div>
            </div>

            <footer class="px-4 pb-4">
              <?php if ($r['status'] === 'VC'): ?>
                <button type="button"
                  onclick='openCheckInModal(<?= json_encode([
                      "id" => $rid,
                      "nomor" => $r["nomor_kamar"],
                      "tipe" => $r["nama_tipe"],
                      "harga" => (float)$r["harga_per_malam"]
                  ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'
                  class="w-full py-2 px-3 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 font-semibold text-xs transition-colors flex items-center justify-center gap-1.5">
                  <span class="material-symbols-outlined text-[16px]">login</span>
                  <span>Check-In Tamu</span>
                </button>
              <?php elseif ($r['status'] === 'OCC' && $r['active_res_id']): ?>
                <a href="checkout.php?id=<?= (int)$r['active_res_id'] ?>"
                  class="w-full py-2 px-3 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 font-semibold text-xs transition-colors flex items-center justify-center gap-1.5">
                  <span class="material-symbols-outlined text-[16px]">receipt_long</span>
                  <span>Check-Out &amp; Invoice</span>
                </a>
              <?php elseif ($r['status'] === 'VD'): ?>
                <form method="POST" action="dashboard.php">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="mark_vc">
                  <input type="hidden" name="room_id" value="<?= $rid ?>">
                  <button type="submit" class="w-full py-2 px-3 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-200 font-semibold text-xs transition-colors flex items-center justify-center gap-1.5">
                    <span class="material-symbols-outlined text-[16px]">cleaning_services</span>
                    <span>Tandai Bersih (VC)</span>
                  </button>
                </form>
              <?php else: ?>
                <form method="POST" action="dashboard.php">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="mark_vc">
                  <input type="hidden" name="room_id" value="<?= $rid ?>">
                  <button type="submit" class="w-full py-2 px-3 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-800 border border-rose-200 font-semibold text-xs transition-colors flex items-center justify-center gap-1.5">
                    <span class="material-symbols-outlined text-[16px]">build_circle</span>
                    <span>Selesai Perbaikan (VC)</span>
                  </button>
                </form>
              <?php endif; ?>
            </footer>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- Reservasi Terjadwal (Booked) Terdekat -->
  <?php if (!empty($upcomingBookings)): ?>
    <section class="rounded-2xl bg-white border border-slate-200/90 overflow-hidden shadow-sm">
      <header class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50/60">
        <div>
          <h2 class="font-headline font-bold text-base text-slate-900">Kedatangan Tamu Terjadwal (Booked)</h2>
          <p class="text-xs text-slate-500">Reservasi mendatang yang sudah mengunci ketersediaan kamar (anti-double-booking aktif).</p>
        </div>
        <a href="reservations.php" class="text-xs font-bold text-indigo-600 hover:text-indigo-800 flex items-center gap-1">
          <span>Kelola Semua Reservasi</span>
          <span class="material-symbols-outlined text-sm">arrow_forward</span>
        </a>
      </header>
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
          <thead>
            <tr class="bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200">
              <th class="px-5 py-3">Kode</th>
              <th class="px-5 py-3">Tamu</th>
              <th class="px-5 py-3">Kamar</th>
              <th class="px-5 py-3">Check-In</th>
              <th class="px-5 py-3">Check-Out</th>
              <th class="px-5 py-3">Sumber</th>
              <th class="px-5 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($upcomingBookings as $ub):
              $ubIncog = !empty($ub['is_incognito']);
              $ubDnd   = !empty($ub['is_dnd']);
            ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-5 py-3 font-mono text-xs font-semibold text-indigo-700"><?= e($ub['kode_booking']) ?></td>
                <td class="px-5 py-3 font-medium text-slate-900">
                  <div class="flex items-center gap-1.5">
                    <span><?= e($ubIncog ? mask_guest_name($ub['nama_lengkap']) : $ub['nama_lengkap']) ?></span>
                    <?php if ($ubDnd): ?>
                      <span class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold">DND</span>
                    <?php endif; ?>
                    <?php if ($ubIncog): ?>
                      <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold">Incognito</span>
                    <?php endif; ?>
                  </div>
                </td>
                <td class="px-5 py-3 font-mono text-xs text-slate-700"><?= e($ub['nomor_kamar']) ?> • <?= e($ub['nama_tipe']) ?></td>
                <td class="px-5 py-3 font-mono text-xs text-slate-600 tabular-nums"><?= e(format_tanggal($ub['tgl_checkin'])) ?></td>
                <td class="px-5 py-3 font-mono text-xs text-slate-600 tabular-nums"><?= e(format_tanggal($ub['tgl_checkout'])) ?></td>
                <td class="px-5 py-3"><span class="px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-semibold"><?= e($ub['sumber']) ?></span></td>
                <td class="px-5 py-3 text-right">
                  <a href="reservations.php" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-semibold">
                    <span>Proses Check-In</span>
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>

  <!-- Modal Quick Check-In untuk Kamar VC -->
  <div id="ci-modal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4" role="dialog" aria-modal="true">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg overflow-hidden">
      <header class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
        <div>
          <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-300">Walk-In / Quick Check-In</span>
          <h3 id="ci-modal-title" class="font-headline font-bold text-lg">Kamar 101</h3>
        </div>
        <button type="button" onclick="closeCheckInModal()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center">
          <span class="material-symbols-outlined text-lg">close</span>
        </button>
      </header>

      <form method="POST" action="dashboard.php" class="p-6 flex flex-col gap-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="quick_checkin">
        <input type="hidden" name="room_id" id="ci-room-id">

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">NIK / No. KTP</span>
            <input name="nik" type="text" required placeholder="517101..." class="rounded-xl border-slate-300 px-3 py-2 font-mono text-sm focus:border-indigo-600 focus:ring-indigo-600">
          </label>
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">No. HP / WhatsApp</span>
            <input name="no_hp" type="tel" required placeholder="0812..." class="rounded-xl border-slate-300 px-3 py-2 font-mono text-sm focus:border-indigo-600 focus:ring-indigo-600">
          </label>
        </div>

        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Nama Lengkap Tamu</span>
          <input name="nama_lengkap" type="text" required placeholder="Sesuai KTP / Paspor" class="rounded-xl border-slate-300 px-3 py-2 text-sm focus:border-indigo-600 focus:ring-indigo-600">
        </label>

        <div class="grid grid-cols-2 gap-3">
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Check-In</span>
            <input id="ci-in" name="tgl_checkin" type="date" required value="<?= e($reqIn) ?>" onchange="calcQuickTotal()" class="rounded-xl border-slate-300 px-3 py-2 font-mono text-sm">
          </label>
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Check-Out</span>
            <input id="ci-out" name="tgl_checkout" type="date" required value="<?= e($reqOut) ?>" onchange="calcQuickTotal()" class="rounded-xl border-slate-300 px-3 py-2 font-mono text-sm">
          </label>
        </div>

        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Sumber Kedatangan</span>
          <select name="sumber" class="rounded-xl border-slate-300 px-3 py-2 text-sm">
            <option value="Walk-In">Walk-In (Langsung di Resepsionis)</option>
            <option value="Direct">Direct (Telepon / WhatsApp)</option>
            <option value="Traveloka">Traveloka</option>
            <option value="Tiket.com">Tiket.com</option>
            <option value="Booking.com">Booking.com</option>
            <option value="Agoda">Agoda</option>
          </select>
        </label>

        <div class="grid grid-cols-2 gap-2.5">
          <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
            <input name="is_dnd" type="checkbox" value="1" class="rounded border-slate-300 text-[#2B4C7E]">
            <span class="text-xs font-semibold text-slate-700">DND (Jangan Ganggu)</span>
          </label>
          <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
            <input name="is_incognito" type="checkbox" value="1" class="rounded border-slate-300 text-[#2B4C7E]">
            <span class="text-xs font-semibold text-slate-700">Incognito (Privasi)</span>
          </label>
        </div>

        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 flex items-center justify-between">
          <div>
            <div class="text-xs text-slate-500">Estimasi Total (+10% Pajak)</div>
            <div id="ci-nights" class="font-mono text-xs font-semibold text-slate-700">2 Malam</div>
          </div>
          <div id="ci-total" class="font-headline font-bold text-lg text-indigo-700 tabular-nums">Rp 0</div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" onclick="closeCheckInModal()" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold hover:bg-slate-50">Batal</button>
          <button type="submit" class="px-5 py-2 rounded-lg bg-[#1B3F7B] hover:bg-[#153263] text-white text-sm font-semibold shadow-sm">Proses Check-In (OCC)</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    let currentRoomRate = 0;
    function openCheckInModal(room) {
      currentRoomRate = room.harga;
      document.getElementById('ci-room-id').value = room.id;
      document.getElementById('ci-modal-title').textContent = `Kamar ${room.nomor} — ${room.tipe}`;
      calcQuickTotal();
      document.getElementById('ci-modal').classList.remove('hidden');
    }
    function closeCheckInModal() {
      document.getElementById('ci-modal').classList.add('hidden');
    }
    function calcQuickTotal() {
      const dIn = new Date(document.getElementById('ci-in').value);
      const dOut = new Date(document.getElementById('ci-out').value);
      const nights = Math.max(1, Math.round((dOut - dIn) / 86400000) || 1);
      const total = Math.round(nights * currentRoomRate * 1.1);
      document.getElementById('ci-nights').textContent = `${nights} Malam`;
      document.getElementById('ci-total').textContent = 'Rp ' + total.toLocaleString('id-ID');
    }
  </script>

<?php render_layout_end(); ?>
