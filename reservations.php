<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_role(['admin', 'resepsionis']);
$pdo = get_db();
ensure_privacy_columns($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_reservation') {
        $nik      = trim($_POST['nik'] ?? '');
        $nama     = trim($_POST['nama_lengkap'] ?? '');
        $noHp     = trim($_POST['no_hp'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $alamat   = trim($_POST['alamat'] ?? '');
        $checkin  = trim($_POST['tgl_checkin'] ?? '');
        $checkout = trim($_POST['tgl_checkout'] ?? '');
        $roomId   = (int)($_POST['room_id'] ?? 0);
        $status      = ($_POST['status'] ?? 'Booked') === 'Checked-In' ? 'Checked-In' : 'Booked';
        $sumber      = sanitize_enum($_POST['sumber'] ?? 'Direct', ['Walk-In', 'Direct', 'Traveloka', 'Tiket.com', 'Booking.com', 'Agoda'], 'Direct');
        $isDnd       = isset($_POST['is_dnd']) ? 1 : 0;
        $isIncognito = isset($_POST['is_incognito']) ? 1 : 0;
        $catatan     = trim($_POST['catatan_tamu'] ?? '');

        if ($nik === '' || $nama === '' || $noHp === '' || $roomId <= 0) {
            set_flash('error', 'NIK, Nama Lengkap, No. HP, dan Pilihan Kamar wajib diisi.');
            header('Location: reservations.php');
            exit;
        }

        try {
            $pdo->beginTransaction();

            // Lock room row to guarantee atomic anti-double-booking check
            $lockStmt = $pdo->prepare('SELECT r.*, rt.harga_per_malam FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id WHERE r.id = ? FOR UPDATE');
            $lockStmt->execute([$roomId]);
            $room = $lockStmt->fetch();

            $requireClean = ($status === 'Checked-In');
            $avail = check_room_availability($pdo, $roomId, $checkin, $checkout, null, $requireClean);
            if (!$avail['available']) {
                $pdo->rollBack();
                set_flash('error', $avail['reason']);
                header('Location: reservations.php?checkin=' . urlencode($checkin) . '&checkout=' . urlencode($checkout));
                exit;
            }

            // Upsert guest by NIK
            $gStmt = $pdo->prepare('SELECT id FROM guests WHERE nik = ? LIMIT 1');
            $gStmt->execute([$nik]);
            $guestId = $gStmt->fetchColumn();
            if ($guestId) {
                $pdo->prepare('UPDATE guests SET nama_lengkap = ?, no_hp = ?, email = ?, alamat = ? WHERE id = ?')
                    ->execute([$nama, $noHp, $email ?: null, $alamat ?: null, $guestId]);
            } else {
                $pdo->prepare('INSERT INTO guests (nik, nama_lengkap, no_hp, email, alamat) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$nik, $nama, $noHp, $email ?: null, $alamat ?: null]);
                $guestId = (int)$pdo->lastInsertId();
            }

            $nights = calculate_nights($checkin, $checkout);
            $rate = (float)$room['harga_per_malam'];
            $subtotal = $nights * $rate;
            $tax = $subtotal * 0.10;
            $total = $subtotal + $tax;
            $kode = generate_booking_code($pdo);

            $pdo->prepare("
                INSERT INTO reservations
                (kode_booking, guest_id, room_id, user_id, tgl_checkin, tgl_checkout, jumlah_malam, harga_per_malam, pajak, total_bayar, status, sumber, is_dnd, is_incognito, catatan_tamu)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([$kode, $guestId, $roomId, $user['id'], $checkin, $checkout, $nights, $rate, $tax, $total, $status, $sumber, $isDnd, $isIncognito, $catatan ?: null]);

            if ($status === 'Checked-In') {
                $pdo->prepare("UPDATE rooms SET status = 'OCC', catatan = NULL WHERE id = ?")->execute([$roomId]);
            }

            $pdo->commit();
            set_flash('success', "Reservasi {$kode} atas nama {$nama} untuk Kamar {$room['nomor_kamar']} berhasil disimpan ({$status}).");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            log_app_error('CREATE_RESERVATION', $e);
            set_flash('error', 'Terjadi kesalahan saat menyimpan reservasi. Silakan coba lagi.');
        }
        header('Location: reservations.php');
        exit;
    }

    if ($action === 'create_group_reservation') {
        $nik         = trim($_POST['nik'] ?? '');
        $nama        = trim($_POST['nama_lengkap'] ?? '');
        $noHp        = trim($_POST['no_hp'] ?? '');
        $email       = trim($_POST['email'] ?? '');
        $alamat      = trim($_POST['alamat'] ?? '');
        $checkin     = trim($_POST['tgl_checkin'] ?? '');
        $checkout    = trim($_POST['tgl_checkout'] ?? '');
        $status      = ($_POST['status'] ?? 'Booked') === 'Checked-In' ? 'Checked-In' : 'Booked';
        $sumber      = sanitize_enum($_POST['sumber'] ?? 'Direct', ['Walk-In', 'Direct', 'Traveloka', 'Tiket.com', 'Booking.com', 'Agoda'], 'Direct');
        $isDnd       = isset($_POST['is_dnd']) ? 1 : 0;
        $isIncognito = isset($_POST['is_incognito']) ? 1 : 0;
        $catatan     = trim($_POST['catatan_tamu'] ?? '');
        $assignMode  = ($_POST['assign_mode'] ?? 'auto') === 'manual' ? 'manual' : 'auto';
        $groupQty    = max(1, min(100, (int)($_POST['group_qty'] ?? 1)));
        $filterType  = (int)($_POST['group_room_type_id'] ?? 0);
        $filterFloor = (int)($_POST['group_floor'] ?? 0);
        $selectedIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['group_room_ids'] ?? [])), static fn($v) => $v > 0)));

        if ($nik === '' || $nama === '' || $noHp === '') {
            set_flash('error', 'NIK, Nama Lengkap PIC/Grup, dan No. HP wajib diisi.');
            header('Location: reservations.php');
            exit;
        }

        if (!is_valid_date($checkin) || !is_valid_date($checkout) || $checkout <= $checkin) {
            set_flash('error', 'Tanggal Check-Out harus lebih besar dari tanggal Check-In (minimal 1 malam).');
            header('Location: reservations.php');
            exit;
        }

        try {
            $pdo->beginTransaction();
            $requireClean = ($status === 'Checked-In');

            $targetRoomIds = [];
            if ($assignMode === 'manual') {
                if (count($selectedIds) < 1) {
                    $pdo->rollBack();
                    set_flash('error', 'Pilih minimal 1 kamar pada daftar kamar Group Booking.');
                    header('Location: reservations.php');
                    exit;
                }
                $targetRoomIds = $selectedIds;
            } else {
                // Auto-assign available rooms matching optional type/floor filter
                $statusClause = $requireClean ? "r.status = 'VC'" : "r.status != 'OOO'";
                $autoSql = "
                    SELECT r.id
                    FROM rooms r
                    WHERE {$statusClause}
                      AND NOT EXISTS (
                          SELECT 1
                          FROM reservations res
                          WHERE res.room_id = r.id
                            AND res.status IN ('Booked', 'Checked-In')
                            AND res.tgl_checkin < :req_out
                            AND res.tgl_checkout > :req_in
                      )
                ";
                $autoParams = [':req_out' => $checkout, ':req_in' => $checkin];
                if ($filterType > 0) {
                    $autoSql .= ' AND r.room_type_id = :type_id';
                    $autoParams[':type_id'] = $filterType;
                }
                if ($filterFloor > 0) {
                    $autoSql .= ' AND r.lantai = :lantai';
                    $autoParams[':lantai'] = $filterFloor;
                }
                $autoSql .= ' ORDER BY r.lantai ASC, r.nomor_kamar ASC LIMIT ' . (int)$groupQty . ' FOR UPDATE';
                $autoStmt = $pdo->prepare($autoSql);
                $autoStmt->execute($autoParams);
                $targetRoomIds = array_map('intval', $autoStmt->fetchAll(PDO::FETCH_COLUMN));

                if (count($targetRoomIds) < $groupQty) {
                    $pdo->rollBack();
                    set_flash('error', "Kamar tersedia tidak mencukupi untuk Group Booking ({$groupQty} kamar diminta, hanya " . count($targetRoomIds) . " kamar bebas bentrok ditemukan).");
                    header('Location: reservations.php?checkin=' . urlencode($checkin) . '&checkout=' . urlencode($checkout));
                    exit;
                }
            }

            // Upsert PIC / Guest by NIK
            $gStmt = $pdo->prepare('SELECT id FROM guests WHERE nik = ? LIMIT 1');
            $gStmt->execute([$nik]);
            $guestId = $gStmt->fetchColumn();
            if ($guestId) {
                $pdo->prepare('UPDATE guests SET nama_lengkap = ?, no_hp = ?, email = ?, alamat = ? WHERE id = ?')
                    ->execute([$nama, $noHp, $email ?: null, $alamat ?: null, $guestId]);
            } else {
                $pdo->prepare('INSERT INTO guests (nik, nama_lengkap, no_hp, email, alamat) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$nik, $nama, $noHp, $email ?: null, $alamat ?: null]);
                $guestId = (int)$pdo->lastInsertId();
            }

            $nights = calculate_nights($checkin, $checkout);
            $groupNote = '[Group: ' . count($targetRoomIds) . ' Kamar]' . ($catatan !== '' ? ' ' . $catatan : '');
            $assignedNumbers = [];

            $lockStmt = $pdo->prepare('SELECT r.*, rt.harga_per_malam FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id WHERE r.id = ? FOR UPDATE');
            $insStmt = $pdo->prepare("
                INSERT INTO reservations
                (kode_booking, guest_id, room_id, user_id, tgl_checkin, tgl_checkout, jumlah_malam, harga_per_malam, pajak, total_bayar, status, sumber, is_dnd, is_incognito, catatan_tamu)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $occStmt = $pdo->prepare("UPDATE rooms SET status = 'OCC', catatan = NULL WHERE id = ?");

            foreach ($targetRoomIds as $rid) {
                $lockStmt->execute([$rid]);
                $room = $lockStmt->fetch();

                $avail = check_room_availability($pdo, $rid, $checkin, $checkout, null, $requireClean);
                if (!$avail['available']) {
                    $pdo->rollBack();
                    set_flash('error', 'Group Booking dibatalkan: ' . $avail['reason']);
                    header('Location: reservations.php?checkin=' . urlencode($checkin) . '&checkout=' . urlencode($checkout));
                    exit;
                }

                $rate = (float)$room['harga_per_malam'];
                $subtotal = $nights * $rate;
                $tax = $subtotal * 0.10;
                $total = $subtotal + $tax;
                $kode = generate_booking_code($pdo);

                $insStmt->execute([$kode, $guestId, $rid, $user['id'], $checkin, $checkout, $nights, $rate, $tax, $total, $status, $sumber, $isDnd, $isIncognito, $groupNote]);
                if ($status === 'Checked-In') {
                    $occStmt->execute([$rid]);
                }
                $assignedNumbers[] = $room['nomor_kamar'];
            }

            $pdo->commit();
            $listStr = implode(', ', array_slice($assignedNumbers, 0, 12)) . (count($assignedNumbers) > 12 ? ', ...' : '');
            set_flash('success', 'Group Booking berhasil! ' . count($assignedNumbers) . " kamar ({$listStr}) atas nama {$nama} disimpan dengan status {$status}.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            log_app_error('CREATE_GROUP_RESERVATION', $e);
            set_flash('error', 'Terjadi kesalahan saat menyimpan Group Booking. Silakan coba lagi.');
        }
        header('Location: reservations.php');
        exit;
    }

    if ($action === 'checkin_booked') {
        $resId = (int)($_POST['reservation_id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = ? FOR UPDATE');
            $stmt->execute([$resId]);
            $res = $stmt->fetch();

            if (!$res || $res['status'] !== 'Booked') {
                $pdo->rollBack();
                set_flash('error', 'Reservasi tidak valid atau sudah bukan status Booked.');
                header('Location: reservations.php');
                exit;
            }

            $avail = check_room_availability($pdo, (int)$res['room_id'], $res['tgl_checkin'], $res['tgl_checkout'], $resId, true);
            if (!$avail['available']) {
                $pdo->rollBack();
                set_flash('error', $avail['reason']);
                header('Location: reservations.php');
                exit;
            }

            $pdo->prepare("UPDATE reservations SET status = 'Checked-In' WHERE id = ?")->execute([$resId]);
            $pdo->prepare("UPDATE rooms SET status = 'OCC', catatan = NULL WHERE id = ?")->execute([$res['room_id']]);
            $pdo->commit();
            set_flash('success', "Check-In berhasil untuk kode booking {$res['kode_booking']}. Kamar kini Occupied (OCC).");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            log_app_error('CHECKIN_BOOKED', $e);
            set_flash('error', 'Gagal memproses Check-In. Silakan coba lagi.');
        }
        header('Location: reservations.php');
        exit;
    }

    if ($action === 'cancel_booking') {
        $resId = (int)($_POST['reservation_id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE reservations SET status = 'Cancelled' WHERE id = ? AND status = 'Booked'");
        $stmt->execute([$resId]);
        set_flash('success', 'Reservasi berhasil dibatalkan. Jadwal kamar otomatis terbuka kembali.');
        header('Location: reservations.php');
        exit;
    }


    if ($action === 'toggle_dnd') {
        $resId = (int)($_POST['reservation_id'] ?? 0);
        $pdo->prepare("UPDATE reservations SET is_dnd = IF(is_dnd = 1, 0, 1) WHERE id = ? AND status IN ('Booked', 'Checked-In')")
            ->execute([$resId]);
        set_flash('success', 'Status Do Not Disturb (DND) tamu berhasil diperbarui.');
        header('Location: reservations.php');
        exit;
    }


    if ($action === 'toggle_incognito') {
        $resId = (int)($_POST['reservation_id'] ?? 0);
        $pdo->prepare("UPDATE reservations SET is_incognito = IF(is_incognito = 1, 0, 1) WHERE id = ? AND status IN ('Booked', 'Checked-In')")
            ->execute([$resId]);
        set_flash('success', 'Status Incognito (Privasi Tamu) berhasil diperbarui.');
        header('Location: reservations.php');
        exit;
    }

}

$defaultIn  = trim($_GET['checkin'] ?? date('Y-m-d'));
$defaultOut = trim($_GET['checkout'] ?? date('Y-m-d', strtotime('+2 days')));
if ($defaultOut <= $defaultIn) {
    $defaultOut = date('Y-m-d', strtotime($defaultIn . ' +1 day'));
}

$availableRooms = get_available_rooms($pdo, $defaultIn, $defaultOut, false);
$roomTypes = $pdo->query('SELECT id, nama_tipe, harga_per_malam FROM room_types ORDER BY harga_per_malam ASC')->fetchAll();
$previewCode = generate_booking_code($pdo);

$statusFilter = $_GET['filter_status'] ?? 'all';
$searchQ = trim($_GET['q'] ?? '');

$listSql = "
    SELECT res.*, g.nama_lengkap, g.nik, g.no_hp, r.nomor_kamar, rt.nama_tipe
    FROM reservations res
    JOIN guests g ON g.id = res.guest_id
    JOIN rooms r ON r.id = res.room_id
    JOIN room_types rt ON rt.id = r.room_type_id
    WHERE 1=1
";
$params = [];
if ($statusFilter !== 'all') {
    $listSql .= ' AND res.status = ?';
    $params[] = $statusFilter;
}
if ($searchQ !== '') {
    $listSql .= ' AND (res.kode_booking LIKE ? OR g.nama_lengkap LIKE ? OR r.nomor_kamar LIKE ?)';
    $like = '%' . $searchQ . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$listSql .= ' ORDER BY FIELD(res.status, "Checked-In", "Booked", "Checked-Out", "Cancelled"), res.tgl_checkin DESC, res.id DESC';
$stmt = $pdo->prepare($listSql);
$stmt->execute($params);
$reservations = $stmt->fetchAll();

render_layout_start(
    'Reservasi & Input Data Tamu',
    'reservations',
    'Reservasi & Input Data Tamu',
    'Catat identitas tamu, cek kamar bebas bentrok secara dinamis, dan proses Booking atau Check-In.'
);
?>

  <!-- Grid 2 Kolom: Form Input & Ringkasan Biaya -->
  <section class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">

    <form id="reservation-form" method="POST" action="reservations.php" class="xl:col-span-8 bg-white rounded-2xl border border-slate-200/90 p-6 shadow-sm flex flex-col gap-6">
      <?= csrf_field() ?>
      <input type="hidden" name="action" id="form-action" value="create_reservation">

      <!-- Mode Switcher: Single Room vs Group Booking -->
      <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100">
        <div class="inline-flex rounded-xl bg-slate-100 p-1 gap-1">
          <button type="button" id="mode-btn-single" onclick="setBookingMode('single')" class="px-4 py-2 rounded-lg text-xs font-bold bg-white text-slate-900 shadow-xs transition-all flex items-center gap-1.5">
            <span class="material-symbols-outlined text-[16px]">bed</span>
            <span>Single Room</span>
          </button>
          <button type="button" id="mode-btn-group" onclick="setBookingMode('group')" class="px-4 py-2 rounded-lg text-xs font-bold text-slate-600 hover:text-slate-900 transition-all flex items-center gap-1.5">
            <span class="material-symbols-outlined text-[16px]">groups</span>
            <span>Group Booking (Banyak Kamar)</span>
          </button>
        </div>
        <span id="mode-hint" class="text-xs text-slate-500">Reservasi untuk 1 unit kamar</span>
      </div>

      <!-- Bagian 1: Identitas Tamu -->
      <div class="flex flex-col gap-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
          <div class="flex items-center gap-2">
            <span class="w-7 h-7 rounded-lg bg-indigo-100 text-indigo-700 font-bold text-xs flex items-center justify-center">1</span>
            <h2 class="font-headline font-bold text-lg text-slate-900">Data Identitas Tamu</h2>
          </div>
          <span class="font-mono text-xs text-slate-400">Tabel: guests</span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">NIK / No. KTP / Paspor *</span>
            <input name="nik" type="text" required placeholder="Contoh: 5171011205900001" class="rounded-xl border-slate-300 bg-slate-50/50 px-3.5 py-2.5 font-mono text-sm focus:border-indigo-600 focus:ring-indigo-600">
          </label>
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Nama Lengkap Tamu *</span>
            <input name="nama_lengkap" type="text" required placeholder="Sesuai identitas resmi" class="rounded-xl border-slate-300 bg-slate-50/50 px-3.5 py-2.5 text-sm focus:border-indigo-600 focus:ring-indigo-600">
          </label>
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Nomor HP / WhatsApp *</span>
            <input name="no_hp" type="tel" required placeholder="0812xxxxxxxx" class="rounded-xl border-slate-300 bg-slate-50/50 px-3.5 py-2.5 font-mono text-sm focus:border-indigo-600 focus:ring-indigo-600">
          </label>
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Email Tamu (Opsional)</span>
            <input name="email" type="email" placeholder="tamu@email.com" class="rounded-xl border-slate-300 bg-slate-50/50 px-3.5 py-2.5 text-sm focus:border-indigo-600 focus:ring-indigo-600">
          </label>
          <label class="md:col-span-2 flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Alamat (Opsional)</span>
            <input name="alamat" type="text" placeholder="Kota / Alamat domisili" class="rounded-xl border-slate-300 bg-slate-50/50 px-3.5 py-2.5 text-sm focus:border-indigo-600 focus:ring-indigo-600">
          </label>
        </div>
      </div>

      <!-- Bagian 2: Jadwal & Pemilihan Kamar Anti-Double-Booking -->
      <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
          <div class="flex items-center gap-2">
            <span class="w-7 h-7 rounded-lg bg-teal-100 text-teal-700 font-bold text-xs flex items-center justify-center">2</span>
            <h2 class="font-headline font-bold text-lg text-slate-900">Jadwal &amp; Pemilihan Kamar</h2>
          </div>
          <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold">
            <span class="material-symbols-outlined text-sm">verified_user</span>
            Anti-Double-Booking Aktif
          </span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Tanggal Check-In *</span>
            <input id="input-checkin" name="tgl_checkin" type="date" value="<?= e($defaultIn) ?>" required class="rounded-xl border-slate-300 bg-slate-50/50 px-3.5 py-2.5 font-mono text-sm focus:border-indigo-600 focus:ring-indigo-600">
          </label>
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Tanggal Check-Out *</span>
            <input id="input-checkout" name="tgl_checkout" type="date" value="<?= e($defaultOut) ?>" required class="rounded-xl border-slate-300 bg-slate-50/50 px-3.5 py-2.5 font-mono text-sm focus:border-indigo-600 focus:ring-indigo-600">
          </label>

          <!-- Panel Single Room -->
          <label id="single-room-panel" class="md:col-span-2 flex flex-col gap-1">
            <div class="flex items-center justify-between">
              <span class="text-xs font-semibold text-slate-700">Pilih Kamar Bebas Bentrok *</span>
              <span id="avail-status-text" class="text-[11px] font-semibold text-teal-700"><?= count($availableRooms) ?> kamar tersedia pada tanggal ini</span>
            </div>
            <select id="input-kamar" name="room_id" required class="rounded-xl border-slate-300 bg-slate-50/50 px-3.5 py-2.5 text-sm focus:border-indigo-600 focus:ring-indigo-600">
              <?php if (empty($availableRooms)): ?>
                <option value="">Tidak ada kamar tersedia pada rentang tanggal ini</option>
              <?php else: ?>
                <?php foreach ($availableRooms as $ar): ?>
                  <option value="<?= (int)$ar['id'] ?>"
                    data-harga="<?= (float)$ar['harga_per_malam'] ?>"
                    data-nomor="<?= e($ar['nomor_kamar']) ?>"
                    data-tipe="<?= e($ar['nama_tipe']) ?>"
                    data-status="<?= e($ar['status']) ?>">
                    Kamar <?= e($ar['nomor_kamar']) ?> — <?= e($ar['nama_tipe']) ?> (Lt. <?= (int)$ar['lantai'] ?> • <?= e(format_rupiah($ar['harga_per_malam'])) ?>/mlm • Status: <?= e($ar['status']) ?>)
                  </option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
          </label>

          <!-- Panel Group Booking (Auto-Assign / Pilih Kamar) -->
          <div id="group-room-panel" class="hidden md:col-span-2 rounded-xl border border-slate-200 bg-slate-50/60 p-4 flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span class="text-xs font-bold uppercase tracking-wider text-slate-700">Pengaturan Kamar Group Booking</span>
              <div class="flex items-center gap-4 text-xs font-semibold">
                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                  <input type="radio" name="assign_mode" value="auto" checked onchange="toggleAssignMode('auto')" class="text-[#2B4C7E] focus:ring-[#2B4C7E]">
                  <span>Auto-Assign Kamar Kosong</span>
                </label>
                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                  <input type="radio" name="assign_mode" value="manual" onchange="toggleAssignMode('manual')" class="text-[#2B4C7E] focus:ring-[#2B4C7E]">
                  <span>Pilih Kamar Sendiri (Multi-Select)</span>
                </label>
              </div>
            </div>

            <!-- Mode Auto-Assign -->
            <div id="group-auto-box" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
              <label class="flex flex-col gap-1">
                <span class="text-xs font-semibold text-slate-700">Jumlah Kamar *</span>
                <input id="group-qty" name="group_qty" type="number" min="1" max="100" value="5" oninput="updateSummary()" class="rounded-xl border-slate-300 bg-white px-3 py-2 font-mono text-sm">
              </label>
              <label class="flex flex-col gap-1">
                <span class="text-xs font-semibold text-slate-700">Filter Tipe Kamar</span>
                <select id="group-type" name="group_room_type_id" onchange="updateSummary()" class="rounded-xl border-slate-300 bg-white px-3 py-2 text-sm">
                  <option value="0" data-harga="750000">Semua Tipe Kamar</option>
                  <?php foreach ($roomTypes as $rt): ?>
                    <option value="<?= (int)$rt['id'] ?>" data-harga="<?= (float)$rt['harga_per_malam'] ?>"><?= e($rt['nama_tipe']) ?> (<?= e(format_rupiah($rt['harga_per_malam'])) ?>)</option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label class="flex flex-col gap-1">
                <span class="text-xs font-semibold text-slate-700">Prioritas Lantai</span>
                <select name="group_floor" class="rounded-xl border-slate-300 bg-white px-3 py-2 text-sm">
                  <option value="0">Semua Lantai (Otomatis)</option>
                  <?php for ($fl = 1; $fl <= 30; $fl++): ?>
                    <option value="<?= $fl ?>">Lantai <?= $fl ?></option>
                  <?php endfor; ?>
                </select>
              </label>
            </div>

            <!-- Mode Manual Multi-Select -->
            <div id="group-manual-box" class="hidden flex-col gap-2">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <input id="group-room-search" type="search" placeholder="Cari nomor kamar / lantai (misal: 100 atau Deluxe)..." oninput="filterGroupRooms()" class="w-full sm:w-64 rounded-lg border-slate-300 bg-white px-3 py-1.5 text-xs">
                <div class="flex items-center gap-2">
                  <span id="group-selected-count" class="font-mono text-xs font-bold text-[#1B3F7B]">0 kamar dipilih</span>
                  <button type="button" onclick="clearGroupSelection()" class="text-xs font-semibold text-slate-500 hover:text-slate-800 underline">Bersihkan</button>
                </div>
              </div>
              <div id="group-room-list" class="max-h-56 overflow-y-auto grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2 p-2 rounded-xl border border-slate-200 bg-white">
                <?php foreach ($availableRooms as $ar): ?>
                  <label class="group-room-item flex items-center gap-2 p-2 rounded-lg border border-slate-200 hover:bg-slate-50 cursor-pointer text-xs"
                    data-search="<?= e(strtolower($ar['nomor_kamar'] . ' ' . $ar['nama_tipe'] . ' lt' . $ar['lantai'])) ?>">
                    <input type="checkbox" name="group_room_ids[]" value="<?= (int)$ar['id'] ?>" data-harga="<?= (float)$ar['harga_per_malam'] ?>" onchange="updateSummary()" class="group-room-cb rounded border-slate-300 text-[#2B4C7E]">
                    <div class="min-w-0">
                      <div class="font-mono font-bold text-slate-900"><?= e($ar['nomor_kamar']) ?> <span class="text-[10px] font-normal text-slate-400">Lt.<?= (int)$ar['lantai'] ?></span></div>
                      <div class="text-[10px] text-slate-500 truncate"><?= e($ar['nama_tipe']) ?></div>
                    </div>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
          </div>

          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Status Awal Reservasi</span>
            <select id="input-status" name="status" class="rounded-xl border-slate-300 bg-slate-50/50 px-3.5 py-2.5 text-sm focus:border-indigo-600 focus:ring-indigo-600">
              <option value="Booked">Booked (Reservasi Terjadwal)</option>
              <option value="Checked-In">Checked-In (Langsung Masuk / Set OCC — Wajib VC)</option>
            </select>
          </label>

          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Sumber Channel</span>
            <select name="sumber" class="rounded-xl border-slate-300 bg-slate-50/50 px-3.5 py-2.5 text-sm focus:border-indigo-600 focus:ring-indigo-600">
              <option value="Direct">Direct (Hotel / Telepon)</option>
              <option value="Walk-In">Walk-In</option>
              <option value="Traveloka">Traveloka</option>
              <option value="Tiket.com">Tiket.com</option>
              <option value="Booking.com">Booking.com</option>
              <option value="Agoda">Agoda</option>
            </select>
          </label>

          <label class="md:col-span-2 flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Catatan Permintaan Khusus (Opsional)</span>
            <input name="catatan_tamu" type="text" placeholder="Contoh: Non-smoking, honeymoon setup, late check-in" class="rounded-xl border-slate-300 bg-slate-50/50 px-3.5 py-2.5 text-sm focus:border-indigo-600 focus:ring-indigo-600">
          </label>

          <!-- Opsi Privasi Tamu: DND & Incognito -->
          <div class="md:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
            <label class="flex items-start gap-3 p-3 rounded-xl border border-slate-200 bg-slate-50/70 cursor-pointer hover:bg-slate-100/70 transition-colors">
              <input name="is_dnd" type="checkbox" value="1" class="mt-0.5 rounded border-slate-300 text-[#2B4C7E] focus:ring-[#2B4C7E]">
              <div class="flex flex-col">
                <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                  <span class="material-symbols-outlined text-[15px] text-rose-600">do_not_disturb_on</span>
                  <span>Aktifkan DND (Do Not Disturb)</span>
                </span>
                <span class="text-[11px] text-slate-500">Tandai agar Housekeeping &amp; staf tidak mengetuk atau mengganggu kamar.</span>
              </div>
            </label>

            <label class="flex items-start gap-3 p-3 rounded-xl border border-slate-200 bg-slate-50/70 cursor-pointer hover:bg-slate-100/70 transition-colors">
              <input name="is_incognito" type="checkbox" value="1" class="mt-0.5 rounded border-slate-300 text-[#2B4C7E] focus:ring-[#2B4C7E]">
              <div class="flex flex-col">
                <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                  <span class="material-symbols-outlined text-[15px] text-indigo-600">visibility_off</span>
                  <span>Aktifkan Incognito (Privasi)</span>
                </span>
                <span class="text-[11px] text-slate-500">Samarkan nama tamu pada Room Rack &amp; monitor publik demi privasi.</span>
              </div>
            </label>
          </div>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-slate-100">
        <span class="font-mono text-xs text-slate-500">Kode Booking Berikutnya: <strong class="text-indigo-700"><?= e($previewCode) ?></strong></span>
        <div class="flex gap-2">
          <button type="reset" onclick="setTimeout(refreshAvailability, 50)" class="px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 font-semibold text-sm hover:bg-slate-50">Reset</button>
          <button type="submit" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg bg-[#2B4C7E] hover:bg-[#223D66] text-white font-semibold text-sm shadow-xs">
            <span class="material-symbols-outlined text-lg">save</span>
            <span>Simpan Reservasi</span>
          </button>
        </div>
      </div>
    </form>

    <!-- Kolom Kanan: Ringkasan Tagihan -->
    <aside class="xl:col-span-4 bg-white rounded-2xl border border-slate-200/90 p-6 shadow-sm flex flex-col gap-4 sticky top-24">
      <header class="flex items-center justify-between border-b border-slate-100 pb-3">
        <div>
          <span class="text-[11px] font-bold uppercase tracking-wider text-teal-600"><?= e(HOTEL_NAME) ?></span>
          <h2 class="font-headline font-bold text-lg text-slate-900">Ringkasan Estimasi</h2>
        </div>
        <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
          <span class="material-symbols-outlined">receipt_long</span>
        </div>
      </header>

      <div class="flex flex-col gap-3 text-sm">
        <div class="flex justify-between items-center">
          <span class="text-slate-500">Kamar Terpilih</span>
          <span id="sum-kamar" class="font-mono font-semibold text-slate-900">-</span>
        </div>
        <div class="flex justify-between items-center">
          <span class="text-slate-500">Tarif per Malam</span>
          <span id="sum-tarif" class="font-mono text-slate-800 tabular-nums">Rp 0</span>
        </div>
        <div class="flex justify-between items-center">
          <span class="text-slate-500">Durasi Menginap</span>
          <span id="sum-malam" class="font-mono text-slate-800 tabular-nums">2 Malam</span>
        </div>
        <div class="flex justify-between items-center">
          <span class="text-slate-500">Pajak &amp; Layanan (10%)</span>
          <span id="sum-pajak" class="font-mono text-slate-800 tabular-nums">Rp 0</span>
        </div>
      </div>

      <div class="rounded-xl bg-slate-800 text-white p-4 flex items-center justify-between shadow-xs">
        <span class="text-sm font-semibold text-slate-200">Total Estimasi</span>
        <span id="sum-total" class="font-headline font-extrabold text-xl tabular-nums text-white">Rp 0</span>
      </div>

      <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 text-xs text-slate-700 leading-relaxed">
        <strong>Proteksi Double Booking:</strong> Sistem memeriksa irisan tanggal <code class="font-mono">tgl_checkin &lt; req_out AND tgl_checkout &gt; req_in</code> secara langsung ke MySQL dengan penguncian baris transaksi.
      </div>
    </aside>

  </section>

  <!-- Tabel Daftar Reservasi -->
  <section class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-sm">
    <header class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="font-headline font-bold text-lg text-slate-900">Daftar Seluruh Reservasi</h2>
        <p class="text-xs text-slate-500">Kelola tamu Booked, Checked-In (In-House), dan riwayat Checked-Out.</p>
      </div>
      <form method="GET" action="reservations.php" class="flex flex-wrap items-center gap-2">
        <input name="q" type="search" value="<?= e($searchQ) ?>" placeholder="Cari kode / tamu / kamar..." class="rounded-xl border-slate-300 px-3 py-1.5 text-sm">
        <select name="filter_status" onchange="this.form.submit()" class="rounded-xl border-slate-300 px-3 py-1.5 text-sm">
          <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Semua Status</option>
          <option value="Booked" <?= $statusFilter === 'Booked' ? 'selected' : '' ?>>Booked</option>
          <option value="Checked-In" <?= $statusFilter === 'Checked-In' ? 'selected' : '' ?>>Checked-In</option>
          <option value="Checked-Out" <?= $statusFilter === 'Checked-Out' ? 'selected' : '' ?>>Checked-Out</option>
          <option value="Cancelled" <?= $statusFilter === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
        </select>
        <button type="submit" class="px-3 py-1.5 rounded-xl bg-slate-900 text-white text-xs font-semibold">Cari</button>
      </form>
    </header>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse text-sm">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="px-5 py-3">Kode Booking</th>
            <th class="px-5 py-3">Tamu</th>
            <th class="px-5 py-3">Kamar</th>
            <th class="px-5 py-3">Jadwal Menginap</th>
            <th class="px-5 py-3">Total Estimasi</th>
            <th class="px-5 py-3">Status</th>
            <th class="px-5 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (empty($reservations)): ?>
            <tr>
              <td colspan="7" class="px-5 py-8 text-center text-slate-500">Tidak ada data reservasi ditemukan.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($reservations as $res):
              $stBadge = match ($res['status']) {
                  'Booked'      => 'bg-amber-100 text-amber-800 border border-amber-200',
                  'Checked-In'  => 'bg-blue-100 text-blue-800 border border-blue-200',
                  'Checked-Out' => 'bg-emerald-100 text-emerald-800 border border-emerald-200',
                  'Cancelled'   => 'bg-slate-100 text-slate-600 border border-slate-200',
                  default       => 'bg-slate-100 text-slate-700',
              };
            ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-5 py-3.5">
                  <div class="font-mono text-xs font-bold text-indigo-700"><?= e($res['kode_booking']) ?></div>
                  <div class="text-[11px] text-slate-400"><?= e($res['sumber']) ?></div>
                </td>
                <td class="px-5 py-3.5">
                  <div class="font-semibold text-slate-900"><?= e($res['nama_lengkap']) ?></div>
                  <div class="font-mono text-[11px] text-slate-500"><?= e($res['no_hp']) ?></div>
                </td>
                <td class="px-5 py-3.5 font-mono text-xs text-slate-800">
                  <?= e($res['nomor_kamar']) ?> • <?= e($res['nama_tipe']) ?>
                </td>
                <td class="px-5 py-3.5 font-mono text-xs text-slate-600 tabular-nums">
                  <?= e(format_tanggal($res['tgl_checkin'])) ?> – <?= e(format_tanggal($res['tgl_checkout'])) ?>
                  <span class="text-slate-400">(<?= (int)$res['jumlah_malam'] ?> mlm)</span>
                </td>
                <td class="px-5 py-3.5 font-mono text-xs font-semibold text-slate-900 tabular-nums">
                  <?= e(format_rupiah($res['total_bayar'])) ?>
                </td>
                <td class="px-5 py-3.5">
                  <div class="flex flex-wrap items-center gap-1">
                    <span class="px-2.5 py-1 rounded-full text-xs font-bold <?= $stBadge ?>"><?= e($res['status']) ?></span>
                    <?php if (!empty($res['is_dnd'])): ?>
                      <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold" title="Do Not Disturb Aktif">
                        <span class="material-symbols-outlined text-[12px]">do_not_disturb_on</span>DND
                      </span>
                    <?php endif; ?>
                    <?php if (!empty($res['is_incognito'])): ?>
                      <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold" title="Mode Privasi Incognito Aktif">
                        <span class="material-symbols-outlined text-[12px]">visibility_off</span>Incognito
                      </span>
                    <?php endif; ?>
                  </div>
                </td>
                <td class="px-5 py-3.5 text-right">
                  <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                    <?php if (in_array($res['status'], ['Booked', 'Checked-In'], true)): ?>
                      <form method="POST" action="reservations.php" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_dnd">
                        <input type="hidden" name="reservation_id" value="<?= (int)$res['id'] ?>">
                        <button type="submit" title="<?= !empty($res['is_dnd']) ? 'Nonaktifkan DND' : 'Aktifkan DND' ?>"
                          class="px-2 py-1.5 rounded-lg border text-[11px] font-semibold transition-colors <?= !empty($res['is_dnd']) ? 'bg-rose-50 border-rose-200 text-rose-700 hover:bg-rose-100' : 'border-slate-200 text-slate-600 hover:bg-slate-100' ?>">
                          <?= !empty($res['is_dnd']) ? 'DND: ON' : 'DND: OFF' ?>
                        </button>
                      </form>
                      <form method="POST" action="reservations.php" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_incognito">
                        <input type="hidden" name="reservation_id" value="<?= (int)$res['id'] ?>">
                        <button type="submit" title="<?= !empty($res['is_incognito']) ? 'Nonaktifkan Incognito' : 'Aktifkan Incognito' ?>"
                          class="px-2 py-1.5 rounded-lg border text-[11px] font-semibold transition-colors <?= !empty($res['is_incognito']) ? 'bg-indigo-50 border-indigo-200 text-indigo-700 hover:bg-indigo-100' : 'border-slate-200 text-slate-600 hover:bg-slate-100' ?>">
                          <?= !empty($res['is_incognito']) ? 'Incognito: ON' : 'Incognito: OFF' ?>
                        </button>
                      </form>
                    <?php endif; ?>
                    <?php if ($res['status'] === 'Booked'): ?>
                      <form method="POST" action="reservations.php" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="checkin_booked">
                        <input type="hidden" name="reservation_id" value="<?= (int)$res['id'] ?>">
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-semibold">Check-In</button>
                      </form>
                      <form method="POST" action="reservations.php" class="inline" onsubmit="return confirm('Batalkan reservasi <?= e($res['kode_booking']) ?>?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="cancel_booking">
                        <input type="hidden" name="reservation_id" value="<?= (int)$res['id'] ?>">
                        <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-rose-200 text-rose-700 hover:bg-rose-50 text-xs font-semibold">Batal</button>
                      </form>
                    <?php elseif ($res['status'] === 'Checked-In'): ?>
                      <a href="checkout.php?id=<?= (int)$res['id'] ?>" class="px-3 py-1.5 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 text-xs font-semibold">Check-Out &amp; Invoice</a>
                    <?php elseif ($res['status'] === 'Checked-Out'): ?>
                      <a href="checkout.php?id=<?= (int)$res['id'] ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">Lihat Invoice</a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <script>
    const elIn = document.getElementById('input-checkin');
    const elOut = document.getElementById('input-checkout');
    const elKamar = document.getElementById('input-kamar');
    const elStatus = document.getElementById('input-status');
    const elAvailText = document.getElementById('avail-status-text');
    let bookingMode = 'single';
    let assignMode = 'auto';

    function setBookingMode(mode) {
      bookingMode = mode;
      const isGroup = mode === 'group';
      document.getElementById('form-action').value = isGroup ? 'create_group_reservation' : 'create_reservation';
      document.getElementById('single-room-panel').classList.toggle('hidden', isGroup);
      document.getElementById('group-room-panel').classList.toggle('hidden', !isGroup);
      elKamar.required = !isGroup;

      document.getElementById('mode-btn-single').className = !isGroup
        ? 'px-4 py-2 rounded-lg text-xs font-bold bg-white text-slate-900 shadow-xs transition-all flex items-center gap-1.5'
        : 'px-4 py-2 rounded-lg text-xs font-bold text-slate-600 hover:text-slate-900 transition-all flex items-center gap-1.5';
      document.getElementById('mode-btn-group').className = isGroup
        ? 'px-4 py-2 rounded-lg text-xs font-bold bg-white text-slate-900 shadow-xs transition-all flex items-center gap-1.5'
        : 'px-4 py-2 rounded-lg text-xs font-bold text-slate-600 hover:text-slate-900 transition-all flex items-center gap-1.5';
      document.getElementById('mode-hint').textContent = isGroup
        ? 'Auto-assign kamar kosong atau pilih beberapa kamar sekaligus'
        : 'Reservasi untuk 1 unit kamar';
      updateSummary();
    }

    function toggleAssignMode(mode) {
      assignMode = mode;
      document.getElementById('group-auto-box').classList.toggle('hidden', mode !== 'auto');
      const manBox = document.getElementById('group-manual-box');
      manBox.classList.toggle('hidden', mode !== 'manual');
      manBox.classList.toggle('flex', mode === 'manual');
      updateSummary();
    }

    function filterGroupRooms() {
      const q = (document.getElementById('group-room-search').value || '').trim().toLowerCase();
      document.querySelectorAll('.group-room-item').forEach(el => {
        el.classList.toggle('hidden', q !== '' && !el.dataset.search.includes(q));
      });
    }

    function clearGroupSelection() {
      document.querySelectorAll('.group-room-cb').forEach(cb => { cb.checked = false; });
      updateSummary();
    }

    function updateSummary() {
      const dIn = new Date(elIn.value);
      const dOut = new Date(elOut.value);
      const nights = Math.max(1, Math.round((dOut - dIn) / 86400000) || 1);

      let subtotal = 0;
      let labelKamar = 'Tidak ada';
      let labelTarif = 'Rp 0';

      if (bookingMode === 'single') {
        const opt = elKamar.options[elKamar.selectedIndex];
        const harga = Number(opt?.dataset?.harga || 0);
        const nomor = opt?.dataset?.nomor || '-';
        const tipe = opt?.dataset?.tipe || '';
        subtotal = nights * harga;
        labelKamar = nomor !== '-' ? `${nomor} • ${tipe}` : 'Tidak ada';
        labelTarif = 'Rp ' + harga.toLocaleString('id-ID');
      } else if (assignMode === 'auto') {
        const qty = Math.max(1, Number(document.getElementById('group-qty').value || 1));
        const typeSel = document.getElementById('group-type');
        const harga = Number(typeSel.options[typeSel.selectedIndex]?.dataset?.harga || 750000);
        subtotal = qty * nights * harga;
        labelKamar = `Group Auto (${qty} Kamar)`;
        labelTarif = 'Est. Rp ' + harga.toLocaleString('id-ID') + '/kmr';
      } else {
        const checked = Array.from(document.querySelectorAll('.group-room-cb:checked'));
        let sumRate = 0;
        checked.forEach(cb => { sumRate += Number(cb.dataset.harga || 0); });
        subtotal = nights * sumRate;
        document.getElementById('group-selected-count').textContent = `${checked.length} kamar dipilih`;
        labelKamar = `Group Manual (${checked.length} Kamar)`;
        labelTarif = 'Rp ' + sumRate.toLocaleString('id-ID') + '/mlm';
      }

      const pajak = Math.round(subtotal * 0.10);
      const total = subtotal + pajak;

      document.getElementById('sum-kamar').textContent = labelKamar;
      document.getElementById('sum-tarif').textContent = labelTarif;
      document.getElementById('sum-malam').textContent = `${nights} Malam`;
      document.getElementById('sum-pajak').textContent = 'Rp ' + pajak.toLocaleString('id-ID');
      document.getElementById('sum-total').textContent = 'Rp ' + total.toLocaleString('id-ID');
    }

    async function refreshAvailability() {
      const checkin = elIn.value;
      const checkout = elOut.value;
      const onlyVc = elStatus.value === 'Checked-In' ? '1' : '0';
      const groupList = document.getElementById('group-room-list');

      if (!checkin || !checkout || checkout <= checkin) {
        elKamar.innerHTML = '<option value="">Tanggal Check-Out harus lebih besar dari Check-In</option>';
        groupList.innerHTML = '<div class="col-span-full text-xs text-rose-600 p-2">Tanggal Check-Out harus lebih besar dari Check-In.</div>';
        elAvailText.textContent = 'Rentang tanggal tidak valid';
        elAvailText.className = 'text-[11px] font-semibold text-rose-600';
        updateSummary();
        return;
      }

      try {
        const res = await fetch(`api_availability.php?checkin=${encodeURIComponent(checkin)}&checkout=${encodeURIComponent(checkout)}&only_vc=${onlyVc}`);
        const data = await res.json();
        if (!data.ok || !data.rooms.length) {
          elKamar.innerHTML = '<option value="">Tidak ada kamar bebas bentrok pada tanggal tersebut</option>';
          groupList.innerHTML = '<div class="col-span-full text-xs text-slate-500 p-2">Tidak ada kamar bebas bentrok pada tanggal tersebut.</div>';
          elAvailText.textContent = data.message || '0 kamar tersedia';
          elAvailText.className = 'text-[11px] font-semibold text-rose-600';
        } else {
          elKamar.innerHTML = data.rooms.map(r => {
            const p = Number(r.harga_per_malam).toLocaleString('id-ID');
            return `<option value="${r.id}" data-harga="${r.harga_per_malam}" data-nomor="${r.nomor_kamar}" data-tipe="${r.nama_tipe}" data-status="${r.status}">
              Kamar ${r.nomor_kamar} — ${r.nama_tipe} (Lt. ${r.lantai} • Rp ${p}/mlm • Status: ${r.status})
            </option>`;
          }).join('');

          groupList.innerHTML = data.rooms.map(r => {
            const searchStr = `${r.nomor_kamar} ${r.nama_tipe} lt${r.lantai}`.toLowerCase();
            return `<label class="group-room-item flex items-center gap-2 p-2 rounded-lg border border-slate-200 hover:bg-slate-50 cursor-pointer text-xs" data-search="${searchStr}">
              <input type="checkbox" name="group_room_ids[]" value="${r.id}" data-harga="${r.harga_per_malam}" onchange="updateSummary()" class="group-room-cb rounded border-slate-300 text-[#2B4C7E]">
              <div class="min-w-0">
                <div class="font-mono font-bold text-slate-900">${r.nomor_kamar} <span class="text-[10px] font-normal text-slate-400">Lt.${r.lantai}</span></div>
                <div class="text-[10px] text-slate-500 truncate">${r.nama_tipe}</div>
              </div>
            </label>`;
          }).join('');

          elAvailText.textContent = `${data.rooms.length} kamar tersedia & bebas bentrok`;
          elAvailText.className = 'text-[11px] font-semibold text-teal-700';
        }
      } catch (err) {
        console.error(err);
      }
      updateSummary();
    }

    elIn.addEventListener('change', refreshAvailability);
    elOut.addEventListener('change', refreshAvailability);
    elStatus.addEventListener('change', refreshAvailability);
    elKamar.addEventListener('change', updateSummary);

    updateSummary();
  </script>

<?php render_layout_end(); ?>
