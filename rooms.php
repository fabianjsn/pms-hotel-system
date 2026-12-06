<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_role(['admin', 'resepsionis']);
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_room') {
        $id      = (int)($_POST['id'] ?? 0);
        $nomor   = trim($_POST['nomor_kamar'] ?? '');
        $typeId  = (int)($_POST['room_type_id'] ?? 0);
        $lantai  = max(1, (int)($_POST['lantai'] ?? 1));
        $ext     = trim($_POST['ext_telepon'] ?? '');
        $status  = sanitize_enum($_POST['status'] ?? 'VC', ['VC', 'OCC', 'VD', 'OOO'], 'VC');
        $catatan = trim($_POST['catatan'] ?? '');

        if ($nomor === '' || $typeId <= 0 || $ext === '') {
            set_flash('error', 'Nomor kamar, tipe kamar, dan ekstensi telepon wajib diisi.');
        } else {
            try {
                if ($id > 0) {
                    $pdo->prepare('UPDATE rooms SET nomor_kamar = ?, room_type_id = ?, lantai = ?, ext_telepon = ?, status = ?, catatan = ? WHERE id = ?')
                        ->execute([$nomor, $typeId, $lantai, $ext, $status, $catatan ?: null, $id]);
                    set_flash('success', "Data Kamar {$nomor} berhasil diperbarui.");
                } else {
                    $pdo->prepare('INSERT INTO rooms (nomor_kamar, room_type_id, lantai, ext_telepon, status, catatan) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$nomor, $typeId, $lantai, $ext, $status, $catatan ?: null]);
                    set_flash('success', "Kamar {$nomor} berhasil ditambahkan ke inventori hotel.");
                }
            } catch (PDOException $e) {
                log_app_error('SAVE_ROOM', $e);
                set_flash('error', 'Gagal menyimpan kamar. Pastikan nomor kamar belum digunakan.');
            }
        }
        header('Location: rooms.php?tab=kamar');
        exit;
    }

    if ($action === 'delete_room') {
        if (!is_role('admin')) {
            set_flash('error', 'Hanya Administrator yang berhak menghapus unit kamar.');
            header('Location: rooms.php?tab=kamar');
            exit;
        }
        $id = (int)($_POST['id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM rooms WHERE id = ?')->execute([$id]);
            set_flash('success', 'Unit kamar berhasil dihapus.');
        } catch (PDOException $e) {
            log_app_error('DELETE_ROOM', $e);
            set_flash('error', 'Kamar tidak dapat dihapus karena masih memiliki riwayat reservasi.');
        }
        header('Location: rooms.php?tab=kamar');
        exit;
    }

    if ($action === 'save_type') {
        $id        = (int)($_POST['id'] ?? 0);
        $namaTipe  = trim($_POST['nama_tipe'] ?? '');
        $harga     = max(0, (float)($_POST['harga_per_malam'] ?? 0));
        $kapasitas = max(1, (int)($_POST['kapasitas'] ?? 2));
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        if ($namaTipe === '' || $harga <= 0) {
            set_flash('error', 'Nama tipe kamar dan tarif per malam wajib diisi.');
        } else {
            if ($id > 0) {
                $pdo->prepare('UPDATE room_types SET nama_tipe = ?, harga_per_malam = ?, kapasitas = ?, deskripsi = ? WHERE id = ?')
                    ->execute([$namaTipe, $harga, $kapasitas, $deskripsi ?: null, $id]);
                set_flash('success', "Master Tipe Kamar '{$namaTipe}' berhasil diperbarui.");
            } else {
                $pdo->prepare('INSERT INTO room_types (nama_tipe, harga_per_malam, kapasitas, deskripsi) VALUES (?, ?, ?, ?)')
                    ->execute([$namaTipe, $harga, $kapasitas, $deskripsi ?: null]);
                set_flash('success', "Tipe Kamar '{$namaTipe}' berhasil ditambahkan.");
            }
        }
        header('Location: rooms.php?tab=tipe');
        exit;
    }
}

$activeTab = ($_GET['tab'] ?? 'kamar') === 'tipe' ? 'tipe' : 'kamar';

$roomTypes = $pdo->query('SELECT rt.*, (SELECT COUNT(*) FROM rooms r WHERE r.room_type_id = rt.id) AS total_unit FROM room_types rt ORDER BY rt.harga_per_malam ASC')->fetchAll();
$rooms = $pdo->query('SELECT r.*, rt.nama_tipe, rt.harga_per_malam FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id ORDER BY r.lantai ASC, r.nomor_kamar ASC')->fetchAll();

render_layout_start(
    'Manajemen Kamar & Tipe',
    'rooms',
    'Manajemen Tipe & Nomor Kamar',
    'Kelola master tipe kamar, tarif per malam, kapasitas, dan daftar unit kamar hotel.',
    ['href' => 'reservations.php', 'label' => 'Reservasi Baru', 'icon' => 'add_circle']
);
?>

  <!-- Tab Switcher & Action -->
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div class="flex items-center gap-2">
      <a href="rooms.php?tab=kamar" class="px-4 py-2 rounded-lg text-sm font-bold transition-colors <?= $activeTab === 'kamar' ? 'bg-[#2B4C7E] text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
        Daftar Nomor Kamar (<?= count($rooms) ?>)
      </a>
      <a href="rooms.php?tab=tipe" class="px-4 py-2 rounded-lg text-sm font-bold transition-colors <?= $activeTab === 'tipe' ? 'bg-[#2B4C7E] text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
        Master Tipe Kamar (<?= count($roomTypes) ?>)
      </a>
    </div>

    <?php if ($activeTab === 'kamar'): ?>
      <button type="button" onclick="openRoomModal()" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-[#2B4C7E] hover:bg-[#223D66] text-white text-sm font-semibold shadow-xs">
        <span class="material-symbols-outlined text-lg">add_circle</span>
        <span>Tambah Nomor Kamar</span>
      </button>
    <?php else: ?>
      <button type="button" onclick="openTypeModal()" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-[#2B4C7E] hover:bg-[#223D66] text-white text-sm font-semibold shadow-xs">
        <span class="material-symbols-outlined text-lg">add_circle</span>
        <span>Tambah Tipe Kamar</span>
      </button>
    <?php endif; ?>
  </div>

  <?php if ($activeTab === 'kamar'): ?>
    <section class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-sm">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
              <th class="px-5 py-3">No. Kamar</th>
              <th class="px-5 py-3">Tipe Kamar</th>
              <th class="px-5 py-3">Lantai</th>
              <th class="px-5 py-3">Ext. PABX</th>
              <th class="px-5 py-3">Tarif / Malam</th>
              <th class="px-5 py-3">Status</th>
              <th class="px-5 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($rooms as $rm):
              $badge = match ($rm['status']) {
                  'VC'  => 'bg-emerald-100 text-emerald-800 border border-emerald-200',
                  'OCC' => 'bg-blue-100 text-blue-800 border border-blue-200',
                  'VD'  => 'bg-amber-100 text-amber-800 border border-amber-200',
                  'OOO' => 'bg-rose-100 text-rose-800 border border-rose-200',
                  default => 'bg-slate-100 text-slate-700',
              };
            ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-5 py-3.5 font-mono font-bold text-base text-slate-900"><?= e($rm['nomor_kamar']) ?></td>
                <td class="px-5 py-3.5 font-medium text-slate-800"><?= e($rm['nama_tipe']) ?></td>
                <td class="px-5 py-3.5 font-mono text-xs text-slate-600">Lantai <?= (int)$rm['lantai'] ?></td>
                <td class="px-5 py-3.5 font-mono text-xs text-slate-600"><?= e($rm['ext_telepon']) ?></td>
                <td class="px-5 py-3.5 font-mono text-xs font-semibold text-slate-900 tabular-nums"><?= e(format_rupiah($rm['harga_per_malam'])) ?></td>
                <td class="px-5 py-3.5"><span class="px-2.5 py-0.5 rounded-full text-xs font-bold <?= $badge ?>"><?= e($rm['status']) ?></span></td>
                <td class="px-5 py-3.5 text-right">
                  <div class="inline-flex items-center gap-1.5">
                    <button type="button" onclick='openRoomModal(<?= json_encode($rm, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)' class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">Edit</button>
                    <?php if (is_role('admin') && $rm['status'] !== 'OCC'): ?>
                      <form method="POST" action="rooms.php" class="inline" onsubmit="return confirm('Hapus unit kamar <?= e($rm['nomor_kamar']) ?>?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_room">
                        <input type="hidden" name="id" value="<?= (int)$rm['id'] ?>">
                        <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-rose-200 text-rose-700 hover:bg-rose-50 text-xs font-semibold">Hapus</button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php else: ?>
    <section class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <?php foreach ($roomTypes as $rt): ?>
        <article class="bg-white rounded-2xl border border-slate-200/90 p-6 shadow-sm flex flex-col justify-between gap-4 hover:shadow-md transition-all">
          <div class="flex flex-col gap-2">
            <div class="flex items-start justify-between gap-2">
              <div>
                <h2 class="font-headline font-bold text-lg text-slate-900"><?= e($rt['nama_tipe']) ?></h2>
                <span class="text-xs font-semibold text-slate-500">Kapasitas: <?= (int)$rt['kapasitas'] ?> Tamu • <?= (int)$rt['total_unit'] ?> Unit Kamar</span>
              </div>
              <span class="font-mono font-bold text-base text-indigo-700 tabular-nums"><?= e(format_rupiah($rt['harga_per_malam'])) ?><span class="text-xs font-normal text-slate-400">/mlm</span></span>
            </div>
            <p class="text-sm text-slate-600"><?= e($rt['deskripsi'] ?: '-') ?></p>
          </div>
          <div class="flex justify-end pt-3 border-t border-slate-100">
            <button type="button" onclick='openTypeModal(<?= json_encode($rt, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)' class="px-3.5 py-1.5 rounded-xl border border-slate-300 hover:bg-slate-50 text-xs font-bold text-slate-700">
              Ubah Tarif &amp; Detail
            </button>
          </div>
        </article>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>

  <!-- Modal Tambah / Edit Nomor Kamar -->
  <div id="room-modal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
      <header class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
        <h3 id="rm-modal-title" class="font-headline font-bold text-base">Tambah Nomor Kamar</h3>
        <button type="button" onclick="document.getElementById('room-modal').classList.add('hidden')" class="text-slate-300 hover:text-white"><span class="material-symbols-outlined">close</span></button>
      </header>
      <form method="POST" action="rooms.php" class="p-6 flex flex-col gap-3">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_room">
        <input type="hidden" name="id" id="rm-id" value="0">

        <div class="grid grid-cols-2 gap-3">
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">No. Kamar</span>
            <input id="rm-nomor" name="nomor_kamar" type="text" required placeholder="105" class="rounded-xl border-slate-300 font-mono text-sm">
          </label>
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Lantai</span>
            <input id="rm-lantai" name="lantai" type="number" min="1" required value="1" class="rounded-xl border-slate-300 font-mono text-sm">
          </label>
        </div>

        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Tipe Kamar</span>
          <select id="rm-type" name="room_type_id" required class="rounded-xl border-slate-300 text-sm">
            <?php foreach ($roomTypes as $rt): ?>
              <option value="<?= (int)$rt['id'] ?>"><?= e($rt['nama_tipe']) ?> (<?= e(format_rupiah($rt['harga_per_malam'])) ?>)</option>
            <?php endforeach; ?>
          </select>
        </label>

        <div class="grid grid-cols-2 gap-3">
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Ext. Telepon</span>
            <input id="rm-ext" name="ext_telepon" type="text" required placeholder="105" class="rounded-xl border-slate-300 font-mono text-sm">
          </label>
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Status</span>
            <select id="rm-status" name="status" class="rounded-xl border-slate-300 text-sm">
              <option value="VC">VC (Vacant Clean)</option>
              <option value="VD">VD (Vacant Dirty)</option>
              <option value="OOO">OOO (Out of Order)</option>
              <option value="OCC">OCC (Occupied)</option>
            </select>
          </label>
        </div>

        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Catatan (Opsional)</span>
          <input id="rm-catatan" name="catatan" type="text" placeholder="Catatan teknis / housekeeping" class="rounded-xl border-slate-300 text-sm">
        </label>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" onclick="document.getElementById('room-modal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-semibold">Batal</button>
          <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Simpan Kamar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Tambah / Edit Tipe Kamar -->
  <div id="type-modal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
      <header class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
        <h3 id="tp-modal-title" class="font-headline font-bold text-base">Tambah Tipe Kamar</h3>
        <button type="button" onclick="document.getElementById('type-modal').classList.add('hidden')" class="text-slate-300 hover:text-white"><span class="material-symbols-outlined">close</span></button>
      </header>
      <form method="POST" action="rooms.php" class="p-6 flex flex-col gap-3">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_type">
        <input type="hidden" name="id" id="tp-id" value="0">

        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Nama Tipe Kamar</span>
          <input id="tp-nama" name="nama_tipe" type="text" required placeholder="Contoh: Alana Ocean Villa" class="rounded-xl border-slate-300 text-sm">
        </label>
        <div class="grid grid-cols-2 gap-3">
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Harga / Malam (Rp)</span>
            <input id="tp-harga" name="harga_per_malam" type="number" min="50000" step="10000" required class="rounded-xl border-slate-300 font-mono text-sm">
          </label>
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold text-slate-700">Kapasitas Tamu</span>
            <input id="tp-kapasitas" name="kapasitas" type="number" min="1" required value="2" class="rounded-xl border-slate-300 font-mono text-sm">
          </label>
        </div>
        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Fasilitas &amp; Deskripsi</span>
          <textarea id="tp-desc" name="deskripsi" rows="3" class="rounded-xl border-slate-300 text-sm"></textarea>
        </label>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" onclick="document.getElementById('type-modal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-semibold">Batal</button>
          <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Simpan Tipe</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function openRoomModal(r = null) {
      document.getElementById('rm-modal-title').textContent = r ? `Edit Kamar ${r.nomor_kamar}` : 'Tambah Nomor Kamar';
      document.getElementById('rm-id').value = r ? r.id : 0;
      document.getElementById('rm-nomor').value = r ? r.nomor_kamar : '';
      document.getElementById('rm-lantai').value = r ? r.lantai : 1;
      document.getElementById('rm-type').value = r ? r.room_type_id : document.getElementById('rm-type').options[0]?.value;
      document.getElementById('rm-ext').value = r ? r.ext_telepon : '';
      document.getElementById('rm-status').value = r ? r.status : 'VC';
      document.getElementById('rm-catatan').value = r ? (r.catatan || '') : '';
      document.getElementById('room-modal').classList.remove('hidden');
    }
    function openTypeModal(t = null) {
      document.getElementById('tp-modal-title').textContent = t ? `Edit Tipe: ${t.nama_tipe}` : 'Tambah Tipe Kamar';
      document.getElementById('tp-id').value = t ? t.id : 0;
      document.getElementById('tp-nama').value = t ? t.nama_tipe : '';
      document.getElementById('tp-harga').value = t ? Math.round(t.harga_per_malam) : 650000;
      document.getElementById('tp-kapasitas').value = t ? t.kapasitas : 2;
      document.getElementById('tp-desc').value = t ? (t.deskripsi || '') : '';
      document.getElementById('type-modal').classList.remove('hidden');
    }
  </script>

<?php render_layout_end(); ?>
