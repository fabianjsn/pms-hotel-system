<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_role(['admin', 'resepsionis']);
$pdo = get_db();

$startDate = trim($_GET['start'] ?? '2026-11-01');
$endDate   = trim($_GET['end'] ?? date('Y-m-d'));
if (!is_valid_date($startDate)) {
    $startDate = '2026-11-01';
}
if (!is_valid_date($endDate)) {
    $endDate = date('Y-m-d');
}
if ($endDate < $startDate) {
    $endDate = $startDate;
}

// Aggregate KPIs from Checked-In & Checked-Out reservations within date range
$kpiStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_trx,
        COALESCE(SUM(jumlah_malam), 0) AS malam_terjual,
        COALESCE(SUM(total_bayar), 0) AS total_pendapatan,
        COALESCE(AVG(harga_per_malam), 0) AS adr
    FROM reservations
    WHERE status IN ('Checked-In', 'Checked-Out')
      AND tgl_checkin BETWEEN ? AND ?
");
$kpiStmt->execute([$startDate, $endDate]);
$kpi = $kpiStmt->fetch();

$totalRooms = max(1, (int)$pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn());
$daysInRange = max(1, calculate_nights($startDate, $endDate));
$maxRoomNights = $totalRooms * $daysInRange;
$occRate = min(100, round(((int)$kpi['malam_terjual'] / $maxRoomNights) * 100, 1));

// Revenue breakdown by Room Type
$typeStmt = $pdo->prepare("
    SELECT rt.nama_tipe,
           COALESCE(SUM(res.jumlah_malam), 0) AS nights,
           COALESCE(SUM(res.total_bayar), 0) AS revenue
    FROM room_types rt
    LEFT JOIN rooms r ON r.room_type_id = rt.id
    LEFT JOIN reservations res ON res.room_id = r.id
         AND res.status IN ('Checked-In', 'Checked-Out')
         AND res.tgl_checkin BETWEEN ? AND ?
    GROUP BY rt.id, rt.nama_tipe
    ORDER BY revenue DESC
");
$typeStmt->execute([$startDate, $endDate]);
$typeBreakdown = $typeStmt->fetchAll();
$grandRev = max(1, array_sum(array_column($typeBreakdown, 'revenue')));

// Transaction history
$trxStmt = $pdo->prepare("
    SELECT res.*, g.nama_lengkap, r.nomor_kamar, rt.nama_tipe
    FROM reservations res
    JOIN guests g ON g.id = res.guest_id
    JOIN rooms r ON r.id = res.room_id
    JOIN room_types rt ON rt.id = r.room_type_id
    WHERE res.status IN ('Checked-In', 'Checked-Out')
      AND res.tgl_checkin BETWEEN ? AND ?
    ORDER BY res.tgl_checkin DESC, res.id DESC
");
$trxStmt->execute([$startDate, $endDate]);
$transactions = $trxStmt->fetchAll();

render_layout_start(
    'Laporan Pendapatan & Okupansi',
    'reports',
    'Laporan Pendapatan & Okupansi Hotel',
    'Rekapitulasi pendapatan kamar, tingkat keterisian (occupancy rate), dan riwayat transaksi periode berjalan.',
    ['href' => 'reservations.php', 'label' => 'Reservasi Baru', 'icon' => 'add_circle']
);
?>

  <!-- Filter Periode -->
  <section class="no-print bg-white rounded-2xl border border-slate-200/90 p-5 shadow-sm">
    <form method="GET" action="reports.php" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
      <label class="md:col-span-4 flex flex-col gap-1">
        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Periode Mulai</span>
        <input name="start" type="date" value="<?= e($startDate) ?>" class="rounded-xl border-slate-300 font-mono text-sm">
      </label>
      <label class="md:col-span-4 flex flex-col gap-1">
        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Periode Selesai</span>
        <input name="end" type="date" value="<?= e($endDate) ?>" class="rounded-xl border-slate-300 font-mono text-sm">
      </label>
      <div class="md:col-span-4 flex justify-end gap-2">
        <button type="submit" class="px-5 py-2.5 rounded-lg bg-[#2B4C7E] hover:bg-[#223D66] text-white text-sm font-semibold shadow-xs">Terapkan Periode</button>
        <button type="button" onclick="window.print()" class="px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 text-sm font-semibold">Cetak</button>
      </div>
    </form>
  </section>

  <!-- 4 Kartu KPI -->
  <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <article class="rounded-xl bg-slate-800 text-white p-5 shadow-xs">
      <span class="text-xs font-bold uppercase tracking-wider text-slate-300">Total Pendapatan</span>
      <div class="mt-2 font-headline font-extrabold text-2xl tabular-nums text-white"><?= e(format_rupiah($kpi['total_pendapatan'])) ?></div>
      <div class="mt-1 text-xs text-slate-400">Termasuk pajak &amp; charge kamar</div>
    </article>

    <article class="rounded-2xl bg-white border border-slate-200/90 p-5 shadow-sm">
      <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Rata-Rata Okupansi</span>
      <div class="mt-2 font-headline font-extrabold text-2xl text-blue-700 tabular-nums"><?= $occRate ?>%</div>
      <div class="mt-1 text-xs text-slate-500"><?= (int)$kpi['malam_terjual'] ?> dari <?= $maxRoomNights ?> room-nights</div>
    </article>

    <article class="rounded-2xl bg-white border border-slate-200/90 p-5 shadow-sm">
      <span class="text-xs font-bold uppercase tracking-wider text-slate-500">ADR (Rata-Rata Tarif)</span>
      <div class="mt-2 font-headline font-extrabold text-2xl text-emerald-700 tabular-nums"><?= e(format_rupiah($kpi['adr'])) ?></div>
      <div class="mt-1 text-xs text-slate-500">Per kamar per malam</div>
    </article>

    <article class="rounded-2xl bg-white border border-slate-200/90 p-5 shadow-sm">
      <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Malam Terjual</span>
      <div class="mt-2 font-headline font-extrabold text-2xl text-slate-900 tabular-nums"><?= (int)$kpi['malam_terjual'] ?> Malam</div>
      <div class="mt-1 text-xs text-slate-500">Dari <?= (int)$kpi['total_trx'] ?> transaksi aktif/selesai</div>
    </article>
  </section>

  <!-- Kontribusi Pendapatan per Tipe Kamar -->
  <section class="bg-white rounded-2xl border border-slate-200/90 p-6 shadow-sm flex flex-col gap-4">
    <h2 class="font-headline font-bold text-lg text-slate-900">Kontribusi Pendapatan per Tipe Kamar</h2>
    <div class="flex flex-col gap-4">
      <?php
        $barColors = [
            'bg-[#2B4C7E]',
            'bg-emerald-500/80',
            'bg-sky-500/80',
            'bg-slate-400',
        ];
        foreach ($typeBreakdown as $idx => $tb):
          $pct = round(((float)$tb['revenue'] / $grandRev) * 100, 1);
          $clr = $barColors[$idx % count($barColors)];
      ?>
        <div class="flex flex-col gap-1.5">
          <div class="flex justify-between text-sm">
            <span class="font-semibold text-slate-800"><?= e($tb['nama_tipe']) ?> <span class="text-slate-400 font-normal">(<?= (int)$tb['nights'] ?> Malam)</span></span>
            <span class="font-mono text-xs font-bold text-slate-900 tabular-nums"><?= e(format_rupiah($tb['revenue'])) ?> (<?= $pct ?>%)</span>
          </div>
          <div class="w-full h-3 rounded-full bg-slate-100 overflow-hidden">
            <div class="h-full rounded-full <?= $clr ?>" style="width: <?= max(2, $pct) ?>%;"></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Tabel Transaksi -->
  <section class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-sm">
    <header class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
      <h2 class="font-headline font-bold text-lg text-slate-900">Riwayat Check-In &amp; Check-Out</h2>
    </header>
    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse text-sm">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="px-5 py-3">Kode Booking</th>
            <th class="px-5 py-3">Tamu</th>
            <th class="px-5 py-3">Kamar</th>
            <th class="px-5 py-3">Periode</th>
            <th class="px-5 py-3">Total Tagihan</th>
            <th class="px-5 py-3">Status</th>
            <th class="px-5 py-3 text-right">Invoice</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (empty($transactions)): ?>
            <tr><td colspan="7" class="px-5 py-8 text-center text-slate-500">Belum ada transaksi pada periode ini.</td></tr>
          <?php else: ?>
            <?php foreach ($transactions as $t): ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-5 py-3 font-mono text-xs font-bold text-indigo-700"><?= e($t['kode_booking']) ?></td>
                <td class="px-5 py-3 font-medium text-slate-900"><?= e($t['nama_lengkap']) ?></td>
                <td class="px-5 py-3 font-mono text-xs text-slate-700"><?= e($t['nomor_kamar']) ?> • <?= e($t['nama_tipe']) ?></td>
                <td class="px-5 py-3 font-mono text-xs text-slate-500 tabular-nums"><?= e(format_tanggal($t['tgl_checkin'])) ?> – <?= e(format_tanggal($t['tgl_checkout'])) ?></td>
                <td class="px-5 py-3 font-mono text-xs font-bold text-slate-900 tabular-nums"><?= e(format_rupiah($t['total_bayar'])) ?></td>
                <td class="px-5 py-3">
                  <span class="px-2.5 py-0.5 rounded-full text-xs font-bold <?= $t['status'] === 'Checked-Out' ? 'bg-emerald-100 text-emerald-800' : 'bg-blue-100 text-blue-800' ?>">
                    <?= e($t['status']) ?>
                  </span>
                </td>
                <td class="px-5 py-3 text-right">
                  <a href="checkout.php?id=<?= (int)$t['id'] ?>" class="text-xs font-bold text-indigo-600 hover:underline">Detail</a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

<?php render_layout_end(); ?>
