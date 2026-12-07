<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_role(['admin', 'resepsionis', 'housekeeping']);
$pdo = get_db();
ensure_privacy_columns($pdo);
ensure_hk_log_columns($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $roomId = (int)($_POST['room_id'] ?? 0);

    if ($action === 'set_status' && $roomId > 0) {
        $newStatus = sanitize_enum($_POST['new_status'] ?? '', ['VC', 'VD', 'OOO'], '');
        $kategori  = sanitize_enum(
            $_POST['kategori_temuan'] ?? 'Normal',
            ['Normal', 'Kerusakan (OOO)', 'Barang Tertinggal', 'Kondisi Ekstrem'],
            'Normal'
        );
        $catatan = trim($_POST['catatan'] ?? '');

        if ($newStatus === '') {
            set_flash('error', 'Status kamar baru tidak valid.');
            header('Location: housekeeping.php');
            exit;
        }

        if ($newStatus === 'OOO' && $kategori === 'Normal') {
            $kategori = 'Kerusakan (OOO)';
        }

        $stmt = $pdo->prepare('SELECT id, nomor_kamar, status FROM rooms WHERE id = ?');
        $stmt->execute([$roomId]);
        $r = $stmt->fetch();

        if (!$r) {
            set_flash('error', 'Unit kamar tidak ditemukan.');
            header('Location: housekeeping.php');
            exit;
        }

        if ($r['status'] === 'OCC') {
            set_flash('error', "Kamar {$r['nomor_kamar']} sedang ditempati tamu (OCC) dan tidak dapat diubah manual dari Housekeeping.");
            header('Location: housekeeping.php');
            exit;
        }

        $requiresPhoto = ($newStatus === 'OOO' || in_array($kategori, ['Kerusakan (OOO)', 'Barang Tertinggal', 'Kondisi Ekstrem'], true));
        $uploadedFilename = null;

        if ($requiresPhoto) {
            if (!isset($_FILES['bukti_foto']) || $_FILES['bukti_foto']['error'] !== UPLOAD_ERR_OK) {
                set_flash('error', "Bukti foto wajib dilampirkan untuk laporan {$kategori} / status {$newStatus}.");
                header('Location: housekeeping.php');
                exit;
            }
            if ((int)$_FILES['bukti_foto']['size'] > 5 * 1024 * 1024) {
                set_flash('error', 'Ukuran file bukti foto maksimal 5 MB.');
                header('Location: housekeeping.php');
                exit;
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['bukti_foto']['tmp_name']);
            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];
            if (!isset($allowedMimes[$mime])) {
                set_flash('error', 'Format bukti foto harus JPG, PNG, atau WEBP.');
                header('Location: housekeeping.php');
                exit;
            }

            $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'hk';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0750, true);
            }

            $ext = $allowedMimes[$mime];
            $uploadedFilename = 'hk_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $destPath = $uploadDir . DIRECTORY_SEPARATOR . $uploadedFilename;

            if (!move_uploaded_file($_FILES['bukti_foto']['tmp_name'], $destPath)) {
                set_flash('error', 'Gagal menyimpan file bukti foto ke server.');
                header('Location: housekeeping.php');
                exit;
            }
        }

        $nowWita = date('Y-m-d H:i:s');
        $noteToRoom = $newStatus === 'VC' && $kategori === 'Normal'
            ? null
            : ($catatan !== '' ? "[{$kategori}] {$catatan}" : "[{$kategori}]");
        $logNote = $catatan !== ''
            ? $catatan
            : ($newStatus === 'VC'
                ? "Pembersihan & inspeksi selesai ({$kategori})"
                : "Status diubah ke {$newStatus} ({$kategori})");

        $pdo->prepare('UPDATE rooms SET status = ?, catatan = ? WHERE id = ?')
            ->execute([$newStatus, $noteToRoom, $roomId]);

        $pdo->prepare('
            INSERT INTO housekeeping_logs
            (room_id, user_id, username, status_sebelum, status_sesudah, kategori_temuan, catatan, bukti_foto, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ')->execute([
            $roomId,
            $user['id'],
            $user['username'],
            $r['status'],
            $newStatus,
            $kategori,
            $logNote,
            $uploadedFilename,
            $nowWita,
        ]);

        $labelStatus = match ($newStatus) {
            'VC'  => 'Vacant Clean (VC)',
            'VD'  => 'Vacant Dirty (VD)',
            'OOO' => 'Out of Order (OOO)',
        };
        set_flash('success', "Kamar {$r['nomor_kamar']} diperbarui ke {$labelStatus} oleh @{$user['username']} pada {$nowWita} WITA.");
        header('Location: housekeeping.php');
        exit;
    }
}

$filter = sanitize_enum($_GET['filter'] ?? 'all', ['all', 'VD', 'OOO', 'VC'], 'all');
$filterFloor = $_GET['floor'] ?? 'all';
$searchQ = trim($_GET['q'] ?? '');

$vdCount  = (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'VD'")->fetchColumn();
$oooCount = (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'OOO'")->fetchColumn();
$vcCount  = (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'VC'")->fetchColumn();

$whereParts = [];
$params = [];
if ($filter === 'all') {
    $whereParts[] = "r.status IN ('VD', 'OOO')";
} else {
    $whereParts[] = 'r.status = ?';
    $params[] = $filter;
}
if ($filterFloor !== 'all' && ctype_digit((string)$filterFloor)) {
    $whereParts[] = 'r.lantai = ?';
    $params[] = (int)$filterFloor;
}
if ($searchQ !== '') {
    $whereParts[] = '(r.nomor_kamar LIKE ? OR rt.nama_tipe LIKE ?)';
    $params[] = "%{$searchQ}%";
    $params[] = "%{$searchQ}%";
}
$whereSql = implode(' AND ', $whereParts);

$taskStmt = $pdo->prepare("
    SELECT r.*, rt.nama_tipe
    FROM rooms r
    JOIN room_types rt ON rt.id = r.room_type_id
    WHERE {$whereSql}
    ORDER BY FIELD(r.status, 'VD', 'OOO', 'VC'), r.lantai ASC, r.nomor_kamar ASC
    LIMIT 60
");
$taskStmt->execute($params);
$tasks = $taskStmt->fetchAll();

// Seluruh kamar non-OCC untuk pemilih cepat di HP
$nonOccRooms = $pdo->query("
    SELECT r.id, r.nomor_kamar, r.lantai, r.status, rt.nama_tipe
    FROM rooms r
    JOIN room_types rt ON rt.id = r.room_type_id
    WHERE r.status != 'OCC'
    ORDER BY r.lantai ASC, r.nomor_kamar ASC
")->fetchAll();

$floors = $pdo->query('SELECT DISTINCT lantai FROM rooms ORDER BY lantai ASC')->fetchAll(PDO::FETCH_COLUMN);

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
    LIMIT 12
")->fetchAll();

render_layout_start(
    'Housekeeping Mobile',
    'housekeeping',
    'Housekeeping',
    'Pilih kamar, atur status kebersihan, lampirkan bukti foto temuan, dan konfirmasi perubahan.'
);
?>

  <!-- Ringkasan Cepat (Compact untuk HP) -->
  <section class="grid grid-cols-3 gap-2.5 sm:gap-4">
    <a href="housekeeping.php?filter=VD" class="rounded-xl bg-white border border-amber-200/80 p-3.5 sm:p-5 shadow-xs hover:bg-amber-50/40 transition-colors">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-amber-700">Kotor (VD)</div>
      <div class="mt-1 font-headline font-bold text-2xl sm:text-3xl text-amber-700 tabular-nums"><?= $vdCount ?></div>
    </a>
    <a href="housekeeping.php?filter=OOO" class="rounded-xl bg-white border border-rose-200/80 p-3.5 sm:p-5 shadow-xs hover:bg-rose-50/40 transition-colors">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-rose-700">Rusak (OOO)</div>
      <div class="mt-1 font-headline font-bold text-2xl sm:text-3xl text-rose-700 tabular-nums"><?= $oooCount ?></div>
    </a>
    <a href="housekeeping.php?filter=VC" class="rounded-xl bg-white border border-emerald-200/80 p-3.5 sm:p-5 shadow-xs hover:bg-emerald-50/40 transition-colors">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-emerald-700">Bersih (VC)</div>
      <div class="mt-1 font-headline font-bold text-2xl sm:text-3xl text-emerald-700 tabular-nums"><?= $vcCount ?></div>
    </a>
  </section>

  <!-- Panel Simpel Mobile-First: Pilih Kamar lalu Set Status + Bukti Foto -->
  <section class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-6 shadow-xs flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div>
        <h2 class="font-headline font-bold text-base sm:text-lg text-slate-900">Update Status &amp; Laporan Temuan</h2>
        <p class="text-xs text-slate-500">Username (<span class="font-mono font-semibold">@<?= e($user['username']) ?></span>) &amp; waktu WITA dicatat otomatis oleh sistem.</p>
      </div>
      <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 text-[11px] font-semibold">Mobile Ready</span>
    </div>

    <form id="quick-hk-form" method="POST" action="housekeeping.php" enctype="multipart/form-data" class="flex flex-col gap-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="set_status">

      <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
        <label class="sm:col-span-3 flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Filter Lantai</span>
          <select id="quick-floor-filter" onchange="filterQuickRooms()" class="rounded-xl border-slate-300 text-sm py-2.5">
            <option value="all">Semua Lantai</option>
            <?php foreach ($floors as $fl): ?>
              <option value="<?= (int)$fl ?>">Lantai <?= (int)$fl ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="sm:col-span-5 flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Pilih Kamar *</span>
          <select id="quick-room-select" name="room_id" required class="rounded-xl border-slate-300 text-sm py-2.5 font-mono">
            <?php foreach ($nonOccRooms as $nr): ?>
              <option value="<?= (int)$nr['id'] ?>"
                data-floor="<?= (int)$nr['lantai'] ?>"
                data-nomor="<?= e($nr['nomor_kamar']) ?>"
                data-tipe="<?= e($nr['nama_tipe']) ?>"
                data-current="<?= e($nr['status']) ?>">
                <?= e($nr['nomor_kamar']) ?> (<?= e($nr['status']) ?>) — Lt.<?= (int)$nr['lantai'] ?> <?= e($nr['nama_tipe']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="sm:col-span-4 flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Set Status Baru *</span>
          <select id="quick-new-status" name="new_status" onchange="syncPhotoRequirement()" class="rounded-xl border-slate-300 text-sm py-2.5">
            <option value="VC">VC — Vacant Clean (Bersih)</option>
            <option value="VD">VD — Vacant Dirty (Kotor)</option>
            <option value="OOO">OOO — Out of Order (Rusak)</option>
          </select>
        </label>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
        <label class="sm:col-span-5 flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Kondisi / Kategori Temuan</span>
          <select id="quick-finding" name="kategori_temuan" onchange="syncPhotoRequirement()" class="rounded-xl border-slate-300 text-sm py-2.5">
            <option value="Normal">Normal / Pembersihan Rutin</option>
            <option value="Kerusakan (OOO)">Kerusakan Kamar / Fasilitas (OOO)</option>
            <option value="Barang Tertinggal">Barang Tertinggal (Lost &amp; Found)</option>
            <option value="Kondisi Ekstrem">Kondisi Kamar Ekstrem</option>
          </select>
        </label>

        <label class="sm:col-span-7 flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Catatan (Wajib jika ada temuan / OOO)</span>
          <input id="quick-note" name="catatan" type="text" placeholder="Contoh: AC bocor, dompet tertinggal di meja, sprei bernoda ekstrem..." class="rounded-xl border-slate-300 text-sm py-2.5">
        </label>
      </div>

      <!-- Bukti Foto (Wajib jika OOO / Barang Tertinggal / Kondisi Ekstrem) -->
      <div id="photo-upload-box" class="hidden rounded-xl border border-amber-200 bg-amber-50/70 p-3.5 flex flex-col gap-2">
        <div class="flex items-center gap-2 text-xs font-bold text-amber-900">
          <span class="material-symbols-outlined text-[18px]">photo_camera</span>
          <span>Lampirkan Bukti Foto (Wajib untuk OOO / Barang Tertinggal / Kondisi Ekstrem)</span>
        </div>
        <input id="quick-photo" name="bukti_foto" type="file" accept="image/jpeg,image/png,image/webp" capture="environment"
          class="block w-full text-xs text-slate-700 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#2B4C7E] file:text-white hover:file:bg-[#223D66]">
        <span class="text-[11px] text-amber-800">Format JPG, PNG, atau WEBP (maks. 5 MB). Bisa langsung ambil dari kamera HP.</span>
      </div>

      <div class="flex justify-end pt-1">
        <button type="button" onclick="openConfirmFromQuick()" class="w-full sm:w-auto py-2.5 px-6 rounded-xl bg-[#2B4C7E] hover:bg-[#223D66] text-white font-semibold text-sm shadow-xs transition-colors flex items-center justify-center gap-1.5">
          <span class="material-symbols-outlined text-[18px]">check_circle</span>
          <span>Set Status &amp; Simpan</span>
        </button>
      </div>
    </form>
  </section>

  <!-- Peringatan Privasi Kamar Terisi (DND / Incognito) -->
  <?php if (!empty($privacyRooms)): ?>
    <section class="bg-white rounded-2xl border border-rose-200/80 overflow-hidden shadow-xs">
      <header class="px-4 sm:px-6 py-3 border-b border-rose-100 bg-rose-50/50 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined text-rose-600 text-lg">do_not_disturb_on</span>
          <h2 class="font-headline font-bold text-sm text-rose-900">Jangan Diganggu (DND / Incognito)</h2>
        </div>
        <span class="text-xs text-rose-700 font-medium"><?= count($privacyRooms) ?> kamar aktif</span>
      </header>
      <div class="p-3 sm:p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
        <?php foreach ($privacyRooms as $pr): ?>
          <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3 flex flex-col gap-1.5">
            <div class="flex items-center justify-between">
              <span class="font-mono font-bold text-sm text-slate-900">Kamar <?= e($pr['nomor_kamar']) ?></span>
              <span class="text-[11px] text-slate-500">Lt. <?= (int)$pr['lantai'] ?> • Out <?= e(format_tanggal($pr['tgl_checkout'])) ?></span>
            </div>
            <div class="flex flex-wrap gap-1.5">
              <?php if (!empty($pr['is_dnd'])): ?>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[11px] font-bold">
                  <span class="material-symbols-outlined text-[12px]">do_not_disturb_on</span>DND — Jangan Ketuk
                </span>
              <?php endif; ?>
              <?php if (!empty($pr['is_incognito'])): ?>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-bold">
                  <span class="material-symbols-outlined text-[12px]">visibility_off</span>Incognito
                </span>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <!-- Antrean Tugas Housekeeping (Simple Mobile Cards) -->
  <section class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
    <header class="px-4 sm:px-6 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-1.5">
        <?php
          $tabs = [
              'all' => ['label' => 'Perlu Tindakan (' . ($vdCount + $oooCount) . ')', 'cls' => $filter === 'all' ? 'bg-slate-800 text-white' : 'bg-slate-100 text-slate-700'],
              'VD'  => ['label' => "VD ({$vdCount})", 'cls' => $filter === 'VD' ? 'bg-amber-100 text-amber-900 border border-amber-300' : 'bg-amber-50 text-amber-800 border border-amber-200'],
              'OOO' => ['label' => "OOO ({$oooCount})", 'cls' => $filter === 'OOO' ? 'bg-rose-100 text-rose-900 border border-rose-300' : 'bg-rose-50 text-rose-800 border border-rose-200'],
              'VC'  => ['label' => "VC ({$vcCount})", 'cls' => $filter === 'VC' ? 'bg-emerald-100 text-emerald-900 border border-emerald-300' : 'bg-emerald-50 text-emerald-800 border border-emerald-200'],
          ];
          foreach ($tabs as $k => $t):
        ?>
          <a href="housekeeping.php?filter=<?= $k ?>&floor=<?= urlencode($filterFloor) ?>&q=<?= urlencode($searchQ) ?>" class="px-3 py-1.5 rounded-full text-xs font-bold transition-colors <?= $t['cls'] ?>">
            <?= e($t['label']) ?>
          </a>
        <?php endforeach; ?>
      </div>

      <form method="GET" action="housekeeping.php" class="flex items-center gap-2">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <select name="floor" onchange="this.form.submit()" class="rounded-xl border-slate-300 text-xs py-1.5">
          <option value="all">Semua Lantai</option>
          <?php foreach ($floors as $fl): ?>
            <option value="<?= (int)$fl ?>" <?= (string)$filterFloor === (string)$fl ? 'selected' : '' ?>>Lt. <?= (int)$fl ?></option>
          <?php endforeach; ?>
        </select>
        <input name="q" type="search" value="<?= e($searchQ) ?>" placeholder="Cari kamar..." class="w-28 sm:w-36 rounded-xl border-slate-300 text-xs py-1.5">
      </form>
    </header>

    <div class="divide-y divide-slate-100">
      <?php if (empty($tasks)): ?>
        <div class="p-10 text-center flex flex-col items-center gap-2">
          <span class="material-symbols-outlined text-4xl text-emerald-600">verified</span>
          <h3 class="font-headline font-bold text-base text-slate-900">Tidak ada antrean kamar</h3>
          <p class="text-xs text-slate-500">Semua kamar pada filter ini sudah bersih atau tidak ditemukan.</p>
        </div>
      <?php else: ?>
        <?php foreach ($tasks as $r):
          $badge = match ($r['status']) {
              'VD'    => ['cls' => 'bg-amber-50 text-amber-800 border border-amber-200', 'txt' => 'VD • Kotor', 'box' => 'bg-amber-50 border-amber-200 text-amber-900'],
              'OOO'   => ['cls' => 'bg-rose-50 text-rose-800 border border-rose-200', 'txt' => 'OOO • Perbaikan', 'box' => 'bg-rose-50 border-rose-200 text-rose-900'],
              default => ['cls' => 'bg-emerald-50 text-emerald-800 border border-emerald-200', 'txt' => 'VC • Bersih', 'box' => 'bg-emerald-50 border-emerald-200 text-emerald-900'],
          };
        ?>
          <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-start gap-3">
              <div class="w-14 h-14 rounded-xl border <?= $badge['box'] ?> flex flex-col items-center justify-center shrink-0">
                <span class="font-mono font-bold text-base tabular-nums"><?= e($r['nomor_kamar']) ?></span>
                <span class="text-[10px] font-medium">Lt.<?= (int)$r['lantai'] ?></span>
              </div>
              <div class="flex flex-col gap-0.5 min-w-0">
                <div class="flex flex-wrap items-center gap-1.5">
                  <span class="font-headline font-bold text-sm text-slate-900"><?= e($r['nama_tipe']) ?></span>
                  <span class="px-2 py-0.5 rounded-full text-[11px] font-bold <?= $badge['cls'] ?>"><?= e($badge['txt']) ?></span>
                </div>
                <p class="text-xs text-slate-500 line-clamp-2"><?= e($r['catatan'] ?: 'Siap untuk inspeksi / pembersihan.') ?></p>
              </div>
            </div>

            <?php if ($r['status'] !== 'VC'): ?>
              <button type="button"
                onclick='openHkConfirmVc(<?= json_encode([
                    "id"      => (int)$r["id"],
                    "nomor"   => $r["nomor_kamar"],
                    "tipe"    => $r["nama_tipe"],
                    "current" => $r["status"]
                ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'
                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-bold transition-colors shrink-0">
                <span class="material-symbols-outlined text-[17px]">check_circle</span>
                <span>Ubah ke VC (Bersih)</span>
              </button>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </section>

  <!-- Riwayat Log Pembersihan & Audit Trail -->
  <section class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
    <header class="px-4 sm:px-6 py-3.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
      <h2 class="font-headline font-bold text-sm sm:text-base text-slate-900">Log Audit Housekeeping (Username &amp; Timestamp WITA)</h2>
    </header>
    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse text-xs sm:text-sm">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="px-4 py-2.5">Timestamp (WITA)</th>
            <th class="px-4 py-2.5">Kamar</th>
            <th class="px-4 py-2.5">Status</th>
            <th class="px-4 py-2.5">Username</th>
            <th class="px-4 py-2.5">Temuan &amp; Catatan</th>
            <th class="px-4 py-2.5 text-right">Bukti Foto</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($logs as $lg):
            $uname = $lg['username'] ?: ($lg['staff_name'] ?: 'sistem');
            $kat = $lg['kategori_temuan'] ?? 'Normal';
          ?>
            <tr>
              <td class="px-4 py-2.5 font-mono text-[11px] text-slate-500 tabular-nums"><?= e($lg['created_at']) ?></td>
              <td class="px-4 py-2.5 font-mono font-bold text-slate-900"><?= e($lg['nomor_kamar']) ?></td>
              <td class="px-4 py-2.5 font-mono text-xs">
                <span class="text-slate-500"><?= e($lg['status_sebelum']) ?></span>
                <span class="mx-1 text-slate-400">&rarr;</span>
                <span class="font-bold text-emerald-700"><?= e($lg['status_sesudah']) ?></span>
              </td>
              <td class="px-4 py-2.5">
                <span class="font-mono text-xs font-semibold text-slate-800">@<?= e($uname) ?></span>
                <?php if (!empty($lg['staff_name'])): ?>
                  <div class="text-[11px] text-slate-400"><?= e($lg['staff_name']) ?></div>
                <?php endif; ?>
              </td>
              <td class="px-4 py-2.5 text-xs">
                <?php if ($kat !== 'Normal'): ?>
                  <span class="inline-block px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold mb-0.5"><?= e($kat) ?></span>
                <?php endif; ?>
                <div class="text-slate-600"><?= e($lg['catatan']) ?></div>
              </td>
              <td class="px-4 py-2.5 text-right">
                <?php if (!empty($lg['bukti_foto'])): ?>
                  <a href="hk_photo.php?f=<?= urlencode($lg['bukti_foto']) ?>" target="_blank" rel="noopener"
                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 text-[11px] font-semibold">
                    <span class="material-symbols-outlined text-[14px]">image</span>
                    <span>Lihat Foto</span>
                  </a>
                <?php else: ?>
                  <span class="text-[11px] text-slate-400">-</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Hidden Form untuk Aksi Cepat List VC -->
  <form id="hk-vc-form" method="POST" action="housekeeping.php" class="hidden">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="set_status">
    <input type="hidden" name="room_id" id="vc-form-room-id">
    <input type="hidden" name="new_status" value="VC">
    <input type="hidden" name="kategori_temuan" value="Normal">
  </form>

  <!-- Modal Konfirmasi Perubahan Status Kamar (Anti Kepencet) -->
  <div id="hk-confirm-modal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4" role="dialog" aria-modal="true">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-sm overflow-hidden">
      <header class="px-5 py-4 bg-slate-800 text-white flex items-center justify-between">
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined text-amber-300">verified</span>
          <h3 class="font-headline font-bold text-base">Konfirmasi Status Kamar</h3>
        </div>
        <button type="button" onclick="closeHkConfirm()" class="text-slate-300 hover:text-white">
          <span class="material-symbols-outlined">close</span>
        </button>
      </header>

      <div class="p-5 flex flex-col gap-4">
        <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 flex flex-col gap-2 text-center">
          <div id="conf-room-title" class="font-mono font-bold text-lg text-slate-900">Kamar 103</div>
          <div id="conf-room-type" class="text-xs text-slate-500">Alana Superior Queen</div>
          <div class="mt-1 inline-flex items-center justify-center gap-2 font-mono text-sm font-bold">
            <span id="conf-from" class="px-2.5 py-1 rounded-lg bg-amber-50 text-amber-800 border border-amber-200">VD</span>
            <span class="text-slate-400">&rarr;</span>
            <span id="conf-to" class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200">VC</span>
          </div>
          <div id="conf-meta" class="text-[11px] text-slate-500 pt-1">
            Dicatat sebagai <strong class="font-mono">@<?= e($user['username']) ?></strong> • Waktu WITA
          </div>
        </div>

        <p id="conf-desc" class="text-xs text-slate-600 text-center leading-relaxed">
          Pastikan kamar sudah diperiksa dan siap sesuai standar sebelum mengubah status.
        </p>

        <div class="grid grid-cols-2 gap-2.5">
          <button type="button" onclick="closeHkConfirm()" class="py-2.5 px-4 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold hover:bg-slate-50">
            Batal
          </button>
          <button type="button" onclick="submitConfirmedAction()" class="py-2.5 px-4 rounded-xl bg-[#2B4C7E] hover:bg-[#223D66] text-white text-sm font-semibold shadow-xs">
            Ya, Ubah Status
          </button>
        </div>
      </div>
    </div>
  </div>

  <script>
    let pendingFormId = null;

    function filterQuickRooms() {
      const fl = document.getElementById('quick-floor-filter').value;
      const sel = document.getElementById('quick-room-select');
      let firstVisible = null;
      Array.from(sel.options).forEach(opt => {
        const show = (fl === 'all' || opt.dataset.floor === fl);
        opt.hidden = !show;
        if (show && !firstVisible) firstVisible = opt;
      });
      if (firstVisible) sel.value = firstVisible.value;
    }

    function isPhotoRequired() {
      const st = document.getElementById('quick-new-status').value;
      const finding = document.getElementById('quick-finding').value;
      return st === 'OOO' || finding !== 'Normal';
    }

    function syncPhotoRequirement() {
      const req = isPhotoRequired();
      const box = document.getElementById('photo-upload-box');
      const fileInp = document.getElementById('quick-photo');
      box.classList.toggle('hidden', !req);
      fileInp.required = req;
    }

    function openConfirmFromQuick() {
      const sel = document.getElementById('quick-room-select');
      const opt = sel.options[sel.selectedIndex];
      if (!opt) return;

      const target = document.getElementById('quick-new-status').value;
      const finding = document.getElementById('quick-finding').value;
      const note = document.getElementById('quick-note').value.trim();
      const fileInp = document.getElementById('quick-photo');

      if (isPhotoRequired()) {
        if (note === '') {
          alert('Mohon isi catatan detail untuk laporan ' + finding + ' / status ' + target + '.');
          document.getElementById('quick-note').focus();
          return;
        }
        if (!fileInp.files || fileInp.files.length === 0) {
          alert('Bukti foto wajib dilampirkan untuk kerusakan (OOO), barang tertinggal, atau kondisi kamar ekstrem.');
          fileInp.focus();
          return;
        }
      }

      pendingFormId = 'quick-hk-form';
      showConfirmModal({
        nomor: opt.dataset.nomor,
        tipe: opt.dataset.tipe,
        current: opt.dataset.current,
        target: target,
        finding: finding,
        hasPhoto: fileInp.files && fileInp.files.length > 0
      });
    }

    function openHkConfirmVc(data) {
      document.getElementById('vc-form-room-id').value = data.id;
      pendingFormId = 'hk-vc-form';
      showConfirmModal({
        nomor: data.nomor,
        tipe: data.tipe,
        current: data.current,
        target: 'VC',
        finding: 'Normal',
        hasPhoto: false
      });
    }

    function showConfirmModal(info) {
      document.getElementById('conf-room-title').textContent = 'Kamar ' + info.nomor;
      document.getElementById('conf-room-type').textContent = info.tipe + (info.finding !== 'Normal' ? ' • ' + info.finding : '');
      document.getElementById('conf-from').textContent = info.current;
      document.getElementById('conf-to').textContent = info.target;

      let desc = info.target === 'VC'
        ? 'Pastikan kamar sudah bersih, amenities lengkap, dan siap dijual oleh Front Office.'
        : (info.target === 'OOO'
            ? 'Kamar akan dikunci sebagai Out of Order (tidak dapat dipesan tamu).'
            : 'Kamar akan ditandai Vacant Dirty.');
      if (info.hasPhoto) {
        desc += ' Bukti foto siap diunggah.';
      }
      document.getElementById('conf-desc').textContent = desc;
      document.getElementById('hk-confirm-modal').classList.remove('hidden');
    }

    function submitConfirmedAction() {
      if (!pendingFormId) return;
      document.getElementById(pendingFormId).submit();
    }

    function closeHkConfirm() {
      document.getElementById('hk-confirm-modal').classList.add('hidden');
    }

    syncPhotoRequirement();
  </script>

<?php render_layout_end(); ?>
