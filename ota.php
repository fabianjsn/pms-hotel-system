<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_role(['admin', 'resepsionis']);
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'sync_all') {
        $pdo->exec("UPDATE ota_channels SET last_sync = NOW() WHERE status_koneksi = 'Connected'");
        set_flash('success', 'Sinkronisasi ketersediaan kamar & tarif ke seluruh channel OTA aktif berhasil diperbarui.');
        header('Location: ota.php');
        exit;
    }

    if ($action === 'toggle_channel') {
        $cid = (int)($_POST['channel_id'] ?? 0);
        $pdo->prepare("UPDATE ota_channels SET status_koneksi = IF(status_koneksi='Connected','Paused','Connected'), last_sync = NOW() WHERE id = ?")->execute([$cid]);
        set_flash('success', 'Status koneksi channel OTA berhasil diperbarui.');
        header('Location: ota.php');
        exit;
    }

    if ($action === 'simulate_ota_booking') {
        $channelId = (int)($_POST['channel_id'] ?? 0);
        $roomId    = (int)($_POST['room_id'] ?? 0);
        $namaTamu  = trim($_POST['nama_tamu'] ?? '');
        $noHp      = trim($_POST['no_hp'] ?? '081200009999');
        $checkin   = trim($_POST['tgl_checkin'] ?? '');
        $checkout  = trim($_POST['tgl_checkout'] ?? '');

        $chStmt = $pdo->prepare('SELECT * FROM ota_channels WHERE id = ?');
        $chStmt->execute([$channelId]);
        $channel = $chStmt->fetch();

        if ($namaTamu === '') {
            set_flash('error', 'Nama tamu wajib diisi.');
            header('Location: ota.php');
            exit;
        }

        if (!$channel || $channel['status_koneksi'] !== 'Connected') {
            set_flash('error', 'Channel OTA tidak aktif atau sedang Paused.');
            header('Location: ota.php');
            exit;
        }

        try {
            $pdo->beginTransaction();
            $avail = check_room_availability($pdo, $roomId, $checkin, $checkout, null, false);
            if (!$avail['available']) {
                $pdo->rollBack();
                set_flash('error', 'Sinkronisasi OTA ditolak (Anti-Double-Booking): ' . $avail['reason']);
                header('Location: ota.php');
                exit;
            }

            $room = $avail['room'];
            $nik = 'OTA-' . strtoupper(substr(md5($namaTamu . microtime()), 0, 10));
            $pdo->prepare('INSERT INTO guests (nik, nama_lengkap, no_hp) VALUES (?, ?, ?)')->execute([$nik, $namaTamu, $noHp]);
            $guestId = (int)$pdo->lastInsertId();

            $nights = calculate_nights($checkin, $checkout);
            $rate = (float)$room['harga_per_malam'];
            $sub = $nights * $rate;
            $tax = $sub * 0.10;
            $total = $sub + $tax;
            $kode = generate_booking_code($pdo);
            $refOta = $channel['kode_channel'] . '-' . random_int(1000000, 9999999);

            $pdo->prepare("
                INSERT INTO reservations
                (kode_booking, guest_id, room_id, user_id, tgl_checkin, tgl_checkout, jumlah_malam, harga_per_malam, pajak, total_bayar, status, sumber)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Booked', ?)
            ")->execute([$kode, $guestId, $roomId, $user['id'], $checkin, $checkout, $nights, $rate, $tax, $total, $channel['nama_channel']]);
            $resId = (int)$pdo->lastInsertId();

            $pdo->prepare("INSERT INTO ota_logs (channel_id, ref_ota, reservation_id, nama_tamu, room_id, tgl_checkin, tgl_checkout, status_sync) VALUES (?, ?, ?, ?, ?, ?, ?, 'Tersinkron')")
                ->execute([$channelId, $refOta, $resId, $namaTamu, $roomId, $checkin, $checkout]);

            $pdo->prepare('UPDATE ota_channels SET last_sync = NOW() WHERE id = ?')->execute([$channelId]);
            $pdo->commit();
            set_flash('success', "Booking OTA {$refOta} ({$channel['nama_channel']}) berhasil disinkronkan ke {$kode} (Kamar {$room['nomor_kamar']}).");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            log_app_error('OTA_BOOKING', $e);
            set_flash('error', 'Gagal memproses booking OTA. Silakan coba lagi.');
        }
        header('Location: ota.php');
        exit;
    }
}

$channels = $pdo->query("
    SELECT c.*,
           (SELECT COUNT(*) FROM ota_logs l WHERE l.channel_id = c.id) AS total_sync
    FROM ota_channels c
    ORDER BY c.id ASC
")->fetchAll();

$otaLogs = $pdo->query("
    SELECT l.*, c.nama_channel, c.kode_channel, r.nomor_kamar, rt.nama_tipe, res.kode_booking
    FROM ota_logs l
    JOIN ota_channels c ON c.id = l.channel_id
    JOIN rooms r ON r.id = l.room_id
    JOIN room_types rt ON rt.id = r.room_type_id
    LEFT JOIN reservations res ON res.id = l.reservation_id
    ORDER BY l.created_at DESC, l.id DESC
    LIMIT 15
")->fetchAll();

$allRooms = $pdo->query("SELECT r.id, r.nomor_kamar, rt.nama_tipe, r.status FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id WHERE r.status != 'OOO' ORDER BY r.nomor_kamar ASC")->fetchAll();

render_layout_start(
    'Integrasi OTA (Channel Manager)',
    'ota',
    'Integrasi OTA (Channel Manager)',
    'Sinkronisasi ketersediaan kamar, tarif, dan reservasi masuk dari Traveloka, Tiket.com, Booking.com, dan Agoda.'
);
?>

  <div class="flex flex-wrap items-center justify-between gap-3">
    <form method="POST" action="ota.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="sync_all">
      <button type="submit" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg bg-[#2B4C7E] hover:bg-[#223D66] text-white text-sm font-semibold shadow-xs">
        <span class="material-symbols-outlined text-lg">sync</span>
        <span>Sinkronisasi Semua OTA Aktif</span>
      </button>
    </form>

    <button type="button" onclick="document.getElementById('ota-sim-modal').classList.remove('hidden')" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-slate-800 text-sm font-semibold shadow-sm">
      <span class="material-symbols-outlined text-lg">cloud_download</span>
      <span>Simulasi Booking Masuk OTA</span>
    </button>
  </div>

  <!-- 4 Kartu Channel OTA -->
  <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
    <?php
      $brandColors = [
          'TRV' => [
              'bg'   => 'bg-sky-300',
              'tag'  => 'bg-sky-50 text-sky-700',
              'logo' => 'assets/logos/traveloka.png',
          ],
          'TKT' => [
              'bg'   => 'bg-amber-300',
              'tag'  => 'bg-amber-50 text-amber-800',
              'logo' => 'assets/logos/tiket.svg',
          ],
          'BDC' => [
              'bg'   => 'bg-blue-400',
              'tag'  => 'bg-blue-50 text-blue-700',
              'logo' => 'assets/logos/booking.svg',
          ],
          'AGD' => [
              'bg'   => 'bg-rose-300',
              'tag'  => 'bg-rose-50 text-rose-700',
              'logo' => 'assets/logos/agoda.svg',
          ],
      ];
      foreach ($channels as $ch):
        $bc = $brandColors[$ch['kode_channel']] ?? ['bg' => 'bg-slate-600', 'tag' => 'bg-slate-100 text-slate-800', 'logo' => ''];
        $isConn = $ch['status_koneksi'] === 'Connected';
    ?>
      <article class="bg-white rounded-xl border border-slate-200 overflow-hidden shadow-sm hover:shadow-md transition-all flex flex-col justify-between">
        <div>
          <div class="h-1.5 w-full <?= $bc['bg'] ?>"></div>
          <div class="p-5 flex flex-col gap-3">
            <div class="flex items-start justify-between gap-2">
              <div class="flex flex-col gap-1.5 min-w-0">
                <div class="h-10 flex items-center">
                  <?php if ($bc['logo'] !== ''): ?>
                    <div class="bg-white rounded-lg px-2 py-1 inline-flex items-center">
                      <img src="<?= e($bc['logo']) ?>" alt="Logo <?= e($ch['nama_channel']) ?>" class="max-h-7 max-w-[130px] w-auto object-contain">
                    </div>
                  <?php else: ?>
                    <span class="font-headline font-bold text-base text-slate-900"><?= e($ch['nama_channel']) ?></span>
                  <?php endif; ?>
                </div>
                <div class="flex items-center gap-2">
                  <h2 class="text-xs font-bold text-slate-700"><?= e($ch['nama_channel']) ?></h2>
                  <span class="text-[11px] text-slate-400">• Komisi <?= number_format((float)$ch['komisi_persen'], 1) ?>%</span>
                </div>
              </div>
              <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold shrink-0 <?= $isConn ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' ?>">
                <?= e($ch['status_koneksi']) ?>
              </span>
            </div>

            <div class="text-xs text-slate-500 flex flex-col gap-1 pt-2 border-t border-slate-100">
              <div class="flex justify-between">
                <span>Booking Tersinkron</span>
                <strong class="font-mono text-slate-900"><?= (int)$ch['total_sync'] ?></strong>
              </div>
              <div class="flex justify-between">
                <span>Sync Terakhir</span>
                <span class="font-mono text-[11px]"><?= $ch['last_sync'] ? e(date('d/m H:i', strtotime($ch['last_sync']))) : '-' ?></span>
              </div>
            </div>
          </div>
        </div>

        <footer class="px-5 pb-4">
          <form method="POST" action="ota.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="toggle_channel">
            <input type="hidden" name="channel_id" value="<?= (int)$ch['id'] ?>">
            <button type="submit" class="w-full py-2 rounded-xl border border-slate-300 hover:bg-slate-50 text-xs font-bold text-slate-700">
              <?= $isConn ? 'Jeda Sinkronisasi' : 'Aktifkan Koneksi' ?>
            </button>
          </form>
        </footer>
      </article>
    <?php endforeach; ?>
  </section>

  <!-- Log Sinkronisasi Booking OTA -->
  <section class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-sm">
    <header class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
      <h2 class="font-headline font-bold text-lg text-slate-900">Log Sinkronisasi Booking OTA Terbaru</h2>
      <span class="text-xs text-slate-500">Otomatis masuk ke tabel reservations &amp; dicegah bila tanggal bentrok</span>
    </header>
    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse text-sm">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="px-5 py-3">Channel OTA</th>
            <th class="px-5 py-3">Ref. OTA</th>
            <th class="px-5 py-3">Kode PMS</th>
            <th class="px-5 py-3">Nama Tamu</th>
            <th class="px-5 py-3">Kamar</th>
            <th class="px-5 py-3">Check-In / Out</th>
            <th class="px-5 py-3">Status</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($otaLogs as $ol):
            $logLogo = $brandColors[$ol['kode_channel']]['logo'] ?? '';
          ?>
            <tr class="hover:bg-slate-50/70">
              <td class="px-5 py-3">
                <?php if ($logLogo !== ''): ?>
                  <div class="bg-white rounded-md px-2 py-0.5 inline-flex items-center">
                    <img src="<?= e($logLogo) ?>" alt="<?= e($ol['nama_channel']) ?>" class="h-5 max-w-[95px] w-auto object-contain">
                  </div>
                <?php else: ?>
                  <span class="font-bold text-indigo-700"><?= e($ol['nama_channel']) ?></span>
                <?php endif; ?>
              </td>
              <td class="px-5 py-3 font-mono text-xs text-slate-800"><?= e($ol['ref_ota']) ?></td>
              <td class="px-5 py-3 font-mono text-xs text-slate-600"><?= e($ol['kode_booking'] ?? '-') ?></td>
              <td class="px-5 py-3 font-medium text-slate-900"><?= e($ol['nama_tamu']) ?></td>
              <td class="px-5 py-3 font-mono text-xs text-slate-700"><?= e($ol['nomor_kamar']) ?> • <?= e($ol['nama_tipe']) ?></td>
              <td class="px-5 py-3 font-mono text-xs text-slate-600 tabular-nums"><?= e(format_tanggal($ol['tgl_checkin'])) ?> – <?= e(format_tanggal($ol['tgl_checkout'])) ?></td>
              <td class="px-5 py-3"><span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold"><?= e($ol['status_sync']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Modal Simulasi Booking Masuk OTA -->
  <div id="ota-sim-modal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
      <header class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
        <h3 class="font-headline font-bold text-base">Simulasi Webhook Booking OTA</h3>
        <button type="button" onclick="document.getElementById('ota-sim-modal').classList.add('hidden')" class="text-slate-300 hover:text-white"><span class="material-symbols-outlined">close</span></button>
      </header>
      <form method="POST" action="ota.php" class="p-6 flex flex-col gap-3">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="simulate_ota_booking">
        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Channel OTA</span>
          <select name="channel_id" class="rounded-xl border-slate-300 text-sm">
            <?php foreach ($channels as $ch): if ($ch['status_koneksi'] === 'Connected'): ?>
              <option value="<?= (int)$ch['id'] ?>"><?= e($ch['nama_channel']) ?></option>
            <?php endif; endforeach; ?>
          </select>
        </label>
        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Nama Tamu</span>
          <input name="nama_tamu" type="text" required placeholder="Contoh: Putu Mahendra" class="rounded-xl border-slate-300 text-sm">
        </label>
        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Kamar yang Dipesan</span>
          <select name="room_id" class="rounded-xl border-slate-300 text-sm">
            <?php foreach ($allRooms as $ar): ?>
              <option value="<?= (int)$ar['id'] ?>">Kamar <?= e($ar['nomor_kamar']) ?> — <?= e($ar['nama_tipe']) ?> (<?= e($ar['status']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </label>
        <div class="grid grid-cols-2 gap-3">
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Check-In</span>
            <input name="tgl_checkin" type="date" required value="<?= e(date('Y-m-d', strtotime('+5 days'))) ?>" class="rounded-xl border-slate-300 font-mono text-sm">
          </label>
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Check-Out</span>
            <input name="tgl_checkout" type="date" required value="<?= e(date('Y-m-d', strtotime('+7 days'))) ?>" class="rounded-xl border-slate-300 font-mono text-sm">
          </label>
        </div>
        <p class="text-[11px] text-slate-500">Jika tanggal yang dipilih berbenturan dengan reservasi aktif di database, sistem otomatis menolak booking untuk mencegah double booking.</p>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" onclick="document.getElementById('ota-sim-modal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-semibold">Batal</button>
          <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Terima Booking OTA</button>
        </div>
      </form>
    </div>
  </div>

<?php render_layout_end(); ?>
