<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_role(['admin', 'resepsionis', 'housekeeping']);
$pdo = get_db();
ensure_privacy_columns($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $roomId = (int)($_POST['room_id'] ?? 0);

    if ($action === 'mark_vc' && $roomId > 0) {
        $stmt = $pdo->prepare('SELECT id, nomor_kamar, status FROM rooms WHERE id = ?');
        $stmt->execute([$roomId]);
        $r = $stmt->fetch();
        if ($r && $r['status'] !== 'OCC') {
            $pdo->prepare("UPDATE rooms SET status = 'VC', catatan = NULL WHERE id = ?")->execute([$roomId]);
            $pdo->prepare('INSERT INTO housekeeping_logs (room_id, user_id, status_sebelum, status_sesudah, catatan) VALUES (?, ?, ?, ?, ?)')
                ->execute([$roomId, $user['id'], $r['status'], 'VC', 'Pembersihan & inspeksi selesai oleh ' . $user['nama']]);
            set_flash('success', "Kamar {$r['nomor_kamar']} berhasil diperbarui ke Vacant Clean (VC).");
        }
        header('Location: housekeeping.php');
        exit;
    }

    if ($action === 'report_status' && $roomId > 0) {
        $newStatus = $_POST['new_status'] ?? '';
        $catatan = trim($_POST['catatan'] ?? '');
        if (in_array($newStatus, ['VD', 'OOO'], true)) {
            $stmt = $pdo->prepare('SELECT id, nomor_kamar, status FROM rooms WHERE id = ?');
            $stmt->execute([$roomId]);
            $r = $stmt->fetch();
            if ($r && $r['status'] !== 'OCC') {
                $pdo->prepare('UPDATE rooms SET status = ?, catatan = ? WHERE id = ?')->execute([$newStatus, $catatan ?: null, $roomId]);
                $pdo->prepare('INSERT INTO housekeeping_logs (room_id, user_id, status_sebelum, status_sesudah, catatan) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$roomId, $user['id'], $r['status'], $newStatus, $catatan ?: "Status diubah ke {$newStatus}"]);
                set_flash('success', "Kamar {$r['nomor_kamar']} ditandai sebagai {$newStatus}.");
            } else {
                set_flash('error', 'Kamar yang sedang Occupied (OCC) tidak dapat diubah manual dari Housekeeping.');
            }
        }
        header('Location: housekeeping.php');
        exit;
    }
}

$filter = $_GET['filter'] ?? 'all';

$vdCount  = (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'VD'")->fetchColumn();
$oooCount = (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'OOO'")->fetchColumn();
$vcCount  = (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'VC'")->fetchColumn();
$doneToday = (int)$pdo->query("SELECT COUNT(*) FROM housekeeping_logs WHERE status_sesudah = 'VC' AND DATE(created_at) = CURDATE()")->fetchColumn();
if ($doneToday === 0) {
    // Fallback count of VC logs seeded
    $doneToday = (int)$pdo->query("SELECT COUNT(*) FROM housekeeping_logs WHERE status_sesudah = 'VC'")->fetchColumn();
}

$where = "r.status IN ('VD', 'OOO')";
if ($filter === 'VD') {
    $where = "r.status = 'VD'";
} elseif ($filter === 'OOO') {
    $where = "r.status = 'OOO'";
} elseif ($filter === 'VC') {
    $where = "r.status = 'VC'";
}

$tasks = $pdo->query("
    SELECT r.*, rt.nama_tipe
    FROM rooms r
    JOIN room_types rt ON rt.id = r.room_type_id
    WHERE {$where}
    ORDER BY FIELD(r.status, 'VD', 'OOO', 'VC'), r.lantai ASC, r.nomor_kamar ASC
")->fetchAll();

$nonOccRooms = $pdo->query("SELECT id, nomor_kamar, status FROM rooms WHERE status != 'OCC' ORDER BY nomor_kamar ASC")->fetchAll();

// Kamar OCC dengan status DND / Incognito agar Housekeeping aware
$privacyRooms = $pdo->query("
    SELECT r.nomor_kamar, r.lantai, rt.nama_tipe, res.is_dnd, res.is_incognito, res.tgl_checkout
    FROM reservations res
    JOIN rooms r ON r.id = res.room_id
    JOIN room_types rt ON rt.id = r.room_type_id
    WHERE res.status = 'Checked-In'
      AND (res.is_dnd = 1 OR res.is_incognito = 1)
    ORDER BY r.lantai ASC, r.nomor_kamar ASC
")->fetchAll();

$logs = $pdo->query("
    SELECT l.*, r.nomor_kamar, u.nama AS staff_name
    FROM housekeeping_logs l
    JOIN rooms r ON r.id = l.room_id
    LEFT JOIN users u ON u.id = l.user_id
    ORDER BY l.created_at DESC, l.id DESC
    LIMIT 8
")->fetchAll();

render_layout_start(
    'Dashboard Housekeeping',
    'housekeeping',
    'Dashboard Housekeeping',
    'Antrean kamar Vacant Dirty (VD) dan Out of Order (OOO) dengan pembaruan cepat ke Vacant Clean (VC).'
);
?>

  <!-- KPI Cards -->
  <section class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <article class="rounded-xl bg-white border border-amber-200/80 p-5 shadow-xs">
      <div class="flex items-start justify-between">
        <div>
          <span class="text-xs font-semibold uppercase tracking-wider text-amber-700">Vacant Dirty (VD)</span>
          <div class="mt-2 flex items-baseline gap-2">
            <span class="font-headline font-bold text-3xl text-amber-700 tabular-nums"><?= $vdCount ?></span>
            <span class="text-xs text-amber-600/80">Menunggu dibersihkan</span>
          </div>
        </div>
        <div class="w-10 h-10 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center">
          <span class="material-symbols-outlined">cleaning_services</span>
        </div>
      </div>
    </article>

    <article class="rounded-xl bg-white border border-rose-200/80 p-5 shadow-xs">
      <div class="flex items-start justify-between">
        <div>
          <span class="text-xs font-semibold uppercase tracking-wider text-rose-700">Out of Order (OOO)</span>
          <div class="mt-2 flex items-baseline gap-2">
            <span class="font-headline font-bold text-3xl text-rose-700 tabular-nums"><?= $oooCount ?></span>
            <span class="text-xs text-rose-600/80">Dalam perbaikan teknis</span>
          </div>
        </div>
        <div class="w-10 h-10 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center">
          <span class="material-symbols-outlined">build</span>
        </div>
      </div>
    </article>

    <article class="rounded-xl bg-white border border-emerald-200/80 p-5 shadow-xs">
      <div class="flex items-start justify-between">
        <div>
          <span class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Siap Dijual (VC)</span>
          <div class="mt-2 flex items-baseline gap-2">
            <span class="font-headline font-bold text-3xl text-emerald-700 tabular-nums"><?= $vcCount ?></span>
            <span class="text-xs text-emerald-600/80"><?= $doneToday ?> log selesai</span>
          </div>
        </div>
        <div class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
          <span class="material-symbols-outlined">task_alt</span>
        </div>
      </div>
    </article>
  </section>

  <!-- Info Kamar OCC dengan Status DND / Incognito -->
  <?php if (!empty($privacyRooms)): ?>
    <section class="bg-white rounded-2xl border border-rose-200/80 overflow-hidden shadow-xs">
      <header class="px-6 py-3.5 border-b border-rose-100 bg-rose-50/50 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined text-rose-600 text-lg">do_not_disturb_on</span>
          <h2 class="font-headline font-bold text-sm text-rose-900">Peringatan Privasi Kamar Terisi (DND / Incognito)</h2>
        </div>
        <span class="text-xs text-rose-700 font-medium"><?= count($privacyRooms) ?> kamar aktif meminta privasi — jangan mengetuk kamar berstatus DND</span>
      </header>
      <div class="p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
        <?php foreach ($privacyRooms as $pr): ?>
          <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5 flex items-start justify-between gap-3">
            <div>
              <div class="flex items-center gap-2">
                <span class="font-mono font-bold text-base text-slate-900">Kamar <?= e($pr['nomor_kamar']) ?></span>
                <span class="text-[11px] text-slate-500">Lt. <?= (int)$pr['lantai'] ?></span>
              </div>
              <div class="text-xs text-slate-500 mt-0.5"><?= e($pr['nama_tipe']) ?> • Out <?= e(format_tanggal($pr['tgl_checkout'])) ?></div>
              <div class="mt-2 flex flex-wrap gap-1.5">
                <?php if (!empty($pr['is_dnd'])): ?>
                  <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[11px] font-bold">
                    <span class="material-symbols-outlined text-[13px]">do_not_disturb_on</span>
                    DND — Jangan Diganggu
                  </span>
                <?php endif; ?>
                <?php if (!empty($pr['is_incognito'])): ?>
                  <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-bold">
                    <span class="material-symbols-outlined text-[13px]">visibility_off</span>
                    Incognito — Privasi Tamu
                  </span>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <!-- Antrean Tugas Housekeeping -->
  <section class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-sm">
    <header class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2">
        <?php
          $tabs = [
              'all' => ['label' => 'Perlu Tindakan (' . ($vdCount + $oooCount) . ')', 'cls' => $filter === 'all' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'],
              'VD'  => ['label' => "Vacant Dirty ({$vdCount})", 'cls' => $filter === 'VD' ? 'bg-amber-600 text-white' : 'bg-amber-50 text-amber-800 border border-amber-200'],
              'OOO' => ['label' => "Out of Order ({$oooCount})", 'cls' => $filter === 'OOO' ? 'bg-rose-600 text-white' : 'bg-rose-50 text-rose-800 border border-rose-200'],
              'VC'  => ['label' => "Vacant Clean ({$vcCount})", 'cls' => $filter === 'VC' ? 'bg-emerald-600 text-white' : 'bg-emerald-50 text-emerald-800 border border-emerald-200'],
          ];
          foreach ($tabs as $k => $t):
        ?>
          <a href="housekeeping.php?filter=<?= $k ?>" class="px-3.5 py-1.5 rounded-full text-xs font-bold transition-all <?= $t['cls'] ?>">
            <?= e($t['label']) ?>
          </a>
        <?php endforeach; ?>
      </div>

      <button type="button" onclick="document.getElementById('hk-report-modal').classList.remove('hidden')" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-bold">
        <span class="material-symbols-outlined text-base text-rose-600">report_problem</span>
        <span>Lapor Kamar VD / OOO</span>
      </button>
    </header>

    <div class="divide-y divide-slate-100">
      <?php if (empty($tasks)): ?>
        <div class="p-12 text-center flex flex-col items-center gap-2">
          <span class="material-symbols-outlined text-4xl text-emerald-600">verified</span>
          <h3 class="font-headline font-bold text-lg text-slate-900">Semua kamar pada kategori ini sudah bersih!</h3>
          <p class="text-sm text-slate-500">Tidak ada antrean kamar VD atau OOO yang menunggu tindakan.</p>
        </div>
      <?php else: ?>
        <?php foreach ($tasks as $r):
          $badge = match ($r['status']) {
              'VD'  => ['cls' => 'bg-amber-100 text-amber-800 border border-amber-200', 'txt' => 'VD • Vacant Dirty', 'box' => 'bg-amber-50 border-amber-200 text-amber-900'],
              'OOO' => ['cls' => 'bg-rose-100 text-rose-800 border border-rose-200', 'txt' => 'OOO • Out of Order', 'box' => 'bg-rose-50 border-rose-200 text-rose-900'],
              default => ['cls' => 'bg-emerald-100 text-emerald-800 border border-emerald-200', 'txt' => 'VC • Vacant Clean', 'box' => 'bg-emerald-50 border-emerald-200 text-emerald-900'],
          };
        ?>
          <div class="p-5 flex flex-col md:flex-row md:items-center justify-between gap-4 hover:bg-slate-50/70 transition-colors">
            <div class="flex items-start gap-4">
              <div class="w-16 h-16 rounded-2xl border <?= $badge['box'] ?> flex flex-col items-center justify-center shrink-0">
                <span class="font-mono font-bold text-lg tabular-nums"><?= e($r['nomor_kamar']) ?></span>
                <span class="text-[11px] font-medium">Lt. <?= (int)$r['lantai'] ?></span>
              </div>
              <div class="flex flex-col gap-1">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="font-headline font-bold text-base text-slate-900"><?= e($r['nama_tipe']) ?></span>
                  <span class="px-2.5 py-0.5 rounded-full text-xs font-bold <?= $badge['cls'] ?>"><?= e($badge['txt']) ?></span>
                  <span class="font-mono text-xs text-slate-500">Ext. <?= e($r['ext_telepon']) ?></span>
                </div>
                <p class="text-sm text-slate-600"><?= e($r['catatan'] ?: 'Siap untuk inspeksi / pembersihan standar The Alana Bali.') ?></p>
              </div>
            </div>

            <?php if ($r['status'] !== 'VC'): ?>
              <form method="POST" action="housekeeping.php" class="shrink-0">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="mark_vc">
                <input type="hidden" name="room_id" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-semibold transition-colors">
                  <span class="material-symbols-outlined text-lg">check_circle</span>
                  <span>Ubah ke Vacant Clean (VC)</span>
                </button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </section>

  <!-- Riwayat Log Pembersihan -->
  <section class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-sm">
    <header class="px-6 py-4 border-b border-slate-100">
      <h2 class="font-headline font-bold text-base text-slate-900">Log Aktivitas Housekeeping Terbaru</h2>
    </header>
    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse text-sm">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="px-5 py-3">Waktu</th>
            <th class="px-5 py-3">Kamar</th>
            <th class="px-5 py-3">Perubahan Status</th>
            <th class="px-5 py-3">Petugas</th>
            <th class="px-5 py-3">Catatan</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($logs as $lg): ?>
            <tr>
              <td class="px-5 py-3 font-mono text-xs text-slate-500 tabular-nums"><?= e($lg['created_at']) ?></td>
              <td class="px-5 py-3 font-mono font-bold text-slate-900"><?= e($lg['nomor_kamar']) ?></td>
              <td class="px-5 py-3 font-mono text-xs">
                <span class="text-slate-500"><?= e($lg['status_sebelum']) ?></span>
                <span class="mx-1 text-slate-400">&rarr;</span>
                <span class="font-bold text-emerald-700"><?= e($lg['status_sesudah']) ?></span>
              </td>
              <td class="px-5 py-3 text-slate-700"><?= e($lg['staff_name'] ?? 'Sistem') ?></td>
              <td class="px-5 py-3 text-slate-600 text-xs"><?= e($lg['catatan']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Modal Lapor VD / OOO -->
  <div id="hk-report-modal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
      <header class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
        <h3 class="font-headline font-bold text-base">Lapor Status Kamar (VD / OOO)</h3>
        <button type="button" onclick="document.getElementById('hk-report-modal').classList.add('hidden')" class="text-slate-300 hover:text-white">
          <span class="material-symbols-outlined">close</span>
        </button>
      </header>
      <form method="POST" action="housekeeping.php" class="p-6 flex flex-col gap-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="report_status">
        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Pilih Unit Kamar</span>
          <select name="room_id" required class="rounded-xl border-slate-300 text-sm">
            <?php foreach ($nonOccRooms as $nr): ?>
              <option value="<?= (int)$nr['id'] ?>">Kamar <?= e($nr['nomor_kamar']) ?> (Saat ini: <?= e($nr['status']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Status Baru</span>
          <select name="new_status" required class="rounded-xl border-slate-300 text-sm">
            <option value="VD">VD — Vacant Dirty (Perlu Dibersihkan)</option>
            <option value="OOO">OOO — Out of Order (Kerusakan / Maintenance)</option>
          </select>
        </label>
        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Catatan Kerusakan / Kebersihan</span>
          <textarea name="catatan" rows="3" required placeholder="Contoh: AC kurang dingin, perlu teknisi engineering." class="rounded-xl border-slate-300 text-sm"></textarea>
        </label>
        <div class="flex justify-end gap-2">
          <button type="button" onclick="document.getElementById('hk-report-modal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-semibold">Batal</button>
          <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold">Simpan Status</button>
        </div>
      </form>
    </div>
  </div>

<?php render_layout_end(); ?>
