<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_role(['admin', 'resepsionis']);
$pdo = get_db();

$resId = (int)($_GET['id'] ?? $_POST['reservation_id'] ?? 0);
if ($resId <= 0) {
    set_flash('error', 'Pilih reservasi yang ingin di-Check-Out terlebih dahulu.');
    header('Location: reservations.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $chargeTel = max(0, (float)($_POST['charge_telepon'] ?? 0));
    $chargeEtc = max(0, (float)($_POST['charge_lainnya'] ?? 0));
    $catatanCharge = trim($_POST['catatan_charge'] ?? '');

    $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = ?');
    $stmt->execute([$resId]);
    $res = $stmt->fetch();

    if ($res && $res['status'] === 'Checked-In') {
        $roomSubtotal = (int)$res['jumlah_malam'] * (float)$res['harga_per_malam'];
        $dpp = $roomSubtotal + $chargeTel + $chargeEtc;
        $pajak = $dpp * 0.10;
        $total = $dpp + $pajak;

        if ($action === 'update_charges') {
            $pdo->prepare('UPDATE reservations SET charge_telepon = ?, charge_lainnya = ?, catatan_charge = ?, pajak = ?, total_bayar = ? WHERE id = ?')
                ->execute([$chargeTel, $chargeEtc, $catatanCharge ?: null, $pajak, $total, $resId]);
            set_flash('success', 'Rincian biaya tambahan & pajak invoice berhasil diperbarui.');
        } elseif ($action === 'complete_checkout') {
            try {
                $pdo->beginTransaction();
                $pdo->prepare("
                    UPDATE reservations
                    SET charge_telepon = ?, charge_lainnya = ?, catatan_charge = ?, pajak = ?, total_bayar = ?,
                        status = 'Checked-Out', checked_out_at = NOW()
                    WHERE id = ? AND status = 'Checked-In'
                ")->execute([$chargeTel, $chargeEtc, $catatanCharge ?: null, $pajak, $total, $resId]);

                // Automatically set room status to Vacant Dirty (VD) for Housekeeping
                $pdo->prepare("UPDATE rooms SET status = 'VD', catatan = ? WHERE id = ?")
                    ->execute(['Tamu baru Check-Out (' . $res['kode_booking'] . '). Siap dibersihkan.', $res['room_id']]);

                $pdo->prepare('INSERT INTO housekeeping_logs (room_id, user_id, status_sebelum, status_sesudah, catatan) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$res['room_id'], $user['id'], 'OCC', 'VD', 'Otomatis menjadi VD setelah Check-Out ' . $res['kode_booking']]);

                $pdo->commit();
                set_flash('success', "Check-Out selesai! Tagihan lunas dan status kamar otomatis diubah ke Vacant Dirty (VD).");
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                log_app_error('COMPLETE_CHECKOUT', $e);
                set_flash('error', 'Gagal memproses Check-Out. Silakan coba lagi.');
            }
        }
    }
    header('Location: checkout.php?id=' . $resId);
    exit;
}

$stmt = $pdo->prepare("
    SELECT res.*, g.nama_lengkap, g.nik, g.no_hp, g.email, g.alamat,
           r.nomor_kamar, r.ext_telepon, r.lantai, rt.nama_tipe
    FROM reservations res
    JOIN guests g ON g.id = res.guest_id
    JOIN rooms r ON r.id = res.room_id
    JOIN room_types rt ON rt.id = r.room_type_id
    WHERE res.id = ?
    LIMIT 1
");
$stmt->execute([$resId]);
$inv = $stmt->fetch();

if (!$inv) {
    set_flash('error', 'Data invoice/reservasi tidak ditemukan.');
    header('Location: reservations.php');
    exit;
}

$roomTotal = (int)$inv['jumlah_malam'] * (float)$inv['harga_per_malam'];
$isCheckedOut = $inv['status'] === 'Checked-Out';
$isCheckedIn  = $inv['status'] === 'Checked-In';
$invoiceNo = 'INV-' . date('Ymd', strtotime($inv['checked_out_at'] ?? 'now')) . '-' . str_pad((string)$inv['id'], 2, '0', STR_PAD_LEFT);

render_layout_start(
    'Invoice & Check-Out Tamu',
    'reservations',
    'Invoice & Check-Out Tamu',
    "{$invoiceNo} • Kode Booking: {$inv['kode_booking']}"
);
?>

  <div class="no-print flex flex-wrap items-center justify-between gap-3">
    <a href="dashboard.php" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white border border-slate-300 text-slate-700 hover:bg-slate-50 text-sm font-semibold shadow-sm">
      <span class="material-symbols-outlined text-lg">arrow_back</span>
      <span>Kembali ke Room Rack</span>
    </a>
    <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold shadow-sm">
      <span class="material-symbols-outlined text-lg">print</span>
      <span>Cetak Invoice</span>
    </button>
  </div>

  <article class="max-w-4xl w-full mx-auto bg-white rounded-3xl border border-slate-200 shadow-lg overflow-hidden">
    <!-- Banner Header Hotel -->
    <header class="bg-slate-900 text-white p-8 flex flex-wrap items-start justify-between gap-4">
      <div class="flex items-center gap-4">
        <div class="w-14 h-14 rounded-2xl bg-white/95 p-1.5 flex items-center justify-center shadow shrink-0">
          <img src="assets/logos/logo-alana-penida.png" alt="<?= e(HOTEL_NAME) ?>" class="w-full h-full object-contain">
        </div>
        <div>
          <h2 class="font-headline font-bold text-xl"><?= e(HOTEL_NAME) ?></h2>
          <p class="text-xs text-slate-300"><?= e(HOTEL_ADDRESS) ?></p>
          <p class="text-xs text-teal-300 font-mono">Telp <?= e(HOTEL_PHONE) ?> • <?= e(HOTEL_EMAIL) ?></p>
        </div>
      </div>

      <div class="flex flex-col items-end gap-1.5">
        <span class="px-3 py-1 rounded-full text-xs font-bold <?= $isCheckedOut ? 'bg-emerald-400 text-slate-950' : 'bg-amber-400 text-slate-950' ?>">
          <?= $isCheckedOut ? 'Checked-Out • Lunas' : e($inv['status']) ?>
        </span>
        <span class="font-mono text-xs text-slate-200"><?= e($invoiceNo) ?></span>
        <span class="font-mono text-xs text-slate-300">Tgl Cetak: <?= e(format_tanggal(date('Y-m-d'))) ?></span>
      </div>
    </header>

    <div class="p-8 flex flex-col gap-6">
      <!-- Info Tamu & Kamar -->
      <section class="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-slate-50 rounded-2xl p-5 border border-slate-200/80">
        <div class="flex flex-col gap-1">
          <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Ditagihkan Kepada</span>
          <span class="font-headline font-bold text-base text-slate-900"><?= e($inv['nama_lengkap']) ?></span>
          <span class="font-mono text-xs text-slate-600">NIK: <?= e($inv['nik']) ?></span>
          <span class="font-mono text-xs text-slate-600">HP: <?= e($inv['no_hp']) ?></span>
          <?php if ($inv['alamat']): ?>
            <span class="text-xs text-slate-500"><?= e($inv['alamat']) ?></span>
          <?php endif; ?>
        </div>

        <div class="flex flex-col gap-1">
          <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Detail Menginap</span>
          <span class="font-headline font-bold text-base text-slate-900">Kamar <?= e($inv['nomor_kamar']) ?> — <?= e($inv['nama_tipe']) ?></span>
          <span class="font-mono text-xs text-slate-600">Kode Booking: <?= e($inv['kode_booking']) ?> (<?= e($inv['sumber']) ?>)</span>
          <span class="font-mono text-xs text-slate-600 tabular-nums">Check-In: <?= e(format_tanggal($inv['tgl_checkin'])) ?></span>
          <span class="font-mono text-xs text-slate-600 tabular-nums">Check-Out: <?= e(format_tanggal($inv['tgl_checkout'])) ?> (<?= (int)$inv['jumlah_malam'] ?> Malam)</span>
        </div>
      </section>

      <!-- Tabel Rincian Tagihan -->
      <form method="POST" action="checkout.php?id=<?= $resId ?>" class="flex flex-col gap-6">
        <?= csrf_field() ?>
        <input type="hidden" name="reservation_id" value="<?= $resId ?>">

        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-sm">
            <thead>
              <tr class="border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                <th class="py-3">Deskripsi Layanan</th>
                <th class="py-3 text-right">Qty</th>
                <th class="py-3 text-right">Harga Satuan</th>
                <th class="py-3 text-right">Subtotal</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr>
                <td class="py-4 font-medium text-slate-900">
                  Sewa Kamar <?= e($inv['nomor_kamar']) ?> (<?= e($inv['nama_tipe']) ?>)
                </td>
                <td class="py-4 font-mono text-xs text-right tabular-nums"><?= (int)$inv['jumlah_malam'] ?> Malam</td>
                <td class="py-4 font-mono text-xs text-right tabular-nums"><?= e(format_rupiah($inv['harga_per_malam'])) ?></td>
                <td class="py-4 font-mono text-xs font-semibold text-right tabular-nums"><?= e(format_rupiah($roomTotal)) ?></td>
              </tr>
              <tr>
                <td class="py-4">
                  <div class="font-medium text-slate-900">Charge Telepon PABX Kamar (Ext. <?= e($inv['ext_telepon']) ?>)</div>
                  <div class="text-xs text-slate-500">Pemakaian pulsa telepon keluar kamar</div>
                </td>
                <td class="py-4 font-mono text-xs text-right">1</td>
                <td class="py-4 text-right" colspan="2">
                  <?php if ($isCheckedIn): ?>
                    <input type="number" name="charge_telepon" min="0" step="1000" value="<?= (int)$inv['charge_telepon'] ?>" class="no-print w-36 text-right rounded-lg border-slate-300 py-1 px-2 font-mono text-xs">
                    <span class="hidden print:inline font-mono text-xs"><?= e(format_rupiah($inv['charge_telepon'])) ?></span>
                  <?php else: ?>
                    <span class="font-mono text-xs font-semibold tabular-nums"><?= e(format_rupiah($inv['charge_telepon'])) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
              <tr>
                <td class="py-4">
                  <div class="font-medium text-slate-900">Biaya Tambahan Lainnya (Minibar / Spa / Laundry)</div>
                  <?php if ($isCheckedIn): ?>
                    <input type="text" name="catatan_charge" value="<?= e($inv['catatan_charge']) ?>" placeholder="Keterangan charge tambahan..." class="no-print mt-1 w-full max-w-sm rounded-lg border-slate-300 py-1 px-2 text-xs">
                  <?php elseif ($inv['catatan_charge']): ?>
                    <div class="text-xs text-slate-500"><?= e($inv['catatan_charge']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="py-4 font-mono text-xs text-right">1</td>
                <td class="py-4 text-right" colspan="2">
                  <?php if ($isCheckedIn): ?>
                    <input type="number" name="charge_lainnya" min="0" step="1000" value="<?= (int)$inv['charge_lainnya'] ?>" class="no-print w-36 text-right rounded-lg border-slate-300 py-1 px-2 font-mono text-xs">
                    <span class="hidden print:inline font-mono text-xs"><?= e(format_rupiah($inv['charge_lainnya'])) ?></span>
                  <?php else: ?>
                    <span class="font-mono text-xs font-semibold tabular-nums"><?= e(format_rupiah($inv['charge_lainnya'])) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
              <tr>
                <td class="py-4 font-medium text-slate-700">Pajak Hotel &amp; Layanan (10%)</td>
                <td class="py-4 font-mono text-xs text-right">10%</td>
                <td class="py-4 text-right" colspan="2">
                  <span class="font-mono text-xs font-semibold tabular-nums"><?= e(format_rupiah($inv['pajak'])) ?></span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Total Footer -->
        <footer class="border-t border-slate-200 pt-5 flex flex-wrap items-center justify-between gap-4">
          <div>
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Tagihan</span>
            <div class="font-headline font-extrabold text-3xl text-indigo-700 tabular-nums"><?= e(format_rupiah($inv['total_bayar'])) ?></div>
          </div>

          <?php if ($isCheckedIn): ?>
            <div class="no-print flex flex-wrap items-center gap-2">
              <button type="submit" name="action" value="update_charges" class="px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-semibold text-sm">
                Hitung Ulang Charge
              </button>
              <button type="submit" name="action" value="complete_checkout" onclick="return confirm('Proses Check-Out kamar <?= e($inv['nomor_kamar']) ?> sekarang? Status kamar otomatis menjadi Vacant Dirty (VD).')" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg bg-[#1B3F7B] hover:bg-[#153263] text-white font-semibold text-sm shadow-sm">
                <span class="material-symbols-outlined text-lg">check_circle</span>
                <span>Proses Check-Out &amp; Set Vacant Dirty</span>
              </button>
            </div>
          <?php elseif ($isCheckedOut): ?>
            <div class="px-4 py-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
              Check-Out selesai pada <?= e($inv['checked_out_at'] ?? '-') ?>. Kamar <?= e($inv['nomor_kamar']) ?> diteruskan ke Housekeeping (VD).
            </div>
          <?php endif; ?>
        </footer>
      </form>
    </div>
  </article>

<?php render_layout_end(); ?>
