<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$currentUser = require_role(['admin']);
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_user') {
        $id       = (int)($_POST['id'] ?? 0);
        $nama     = trim($_POST['nama'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $role     = $_POST['role'] ?? 'resepsionis';
        $active   = isset($_POST['is_active']) ? 1 : 0;

        if ($id === (int)$currentUser['id']) {
            $role = $currentUser['role'];
            $active = 1;
        }

        if ($nama === '' || $username === '' || !in_array($role, ['admin', 'resepsionis', 'housekeeping'], true)) {
            set_flash('error', 'Nama, username, dan role wajib valid.');
        } elseif ($id === 0 && strlen($password) < 6) {
            set_flash('error', 'Password user baru minimal 6 karakter.');
        } elseif ($id > 0 && $password !== '' && strlen($password) < 6) {
            set_flash('error', 'Password baru minimal 6 karakter.');
        } else {
            try {
                if ($id > 0) {
                    if ($password !== '') {
                        $hash = password_hash($password, PASSWORD_BCRYPT);
                        $pdo->prepare('UPDATE users SET nama = ?, username = ?, password = ?, role = ?, is_active = ? WHERE id = ?')
                            ->execute([$nama, $username, $hash, $role, $active, $id]);
                    } else {
                        $pdo->prepare('UPDATE users SET nama = ?, username = ?, role = ?, is_active = ? WHERE id = ?')
                            ->execute([$nama, $username, $role, $active, $id]);
                    }
                    set_flash('success', "Akun {$username} berhasil diperbarui.");
                } else {
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $pdo->prepare('INSERT INTO users (nama, username, password, role, is_active) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$nama, $username, $hash, $role, 1]);
                    set_flash('success', "User baru {$username} ({$role}) berhasil ditambahkan.");
                }
            } catch (PDOException $e) {
                log_app_error('SAVE_USER', $e);
                set_flash('error', 'Gagal menyimpan user. Pastikan username belum digunakan.');
            }
        }
        header('Location: users.php');
        exit;
    }

    if ($action === 'delete_user') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$currentUser['id']) {
            set_flash('error', 'Anda tidak dapat menghapus akun Anda sendiri yang sedang login.');
        } else {
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            set_flash('success', 'Akun staf berhasil dihapus.');
        }
        header('Location: users.php');
        exit;
    }
}

$roleFilter = $_GET['role'] ?? 'all';
$q = trim($_GET['q'] ?? '');

$cntAdmin = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
$cntFo    = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'resepsionis'")->fetchColumn();
$cntHk    = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'housekeeping'")->fetchColumn();

$sql = 'SELECT id, nama, username, role, is_active, created_at FROM users WHERE 1=1';
$params = [];
if ($roleFilter !== 'all') {
    $sql .= ' AND role = ?';
    $params[] = $roleFilter;
}
if ($q !== '') {
    $sql .= ' AND (nama LIKE ? OR username LIKE ?)';
    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
}
$sql .= ' ORDER BY id ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

render_layout_start(
    'Manajemen User',
    'users',
    'Manajemen User & Hak Akses',
    'Kelola akun staf The Alana Hotel Bali berdasarkan 3 role operasional (Admin, Resepsionis, Housekeeping).'
);
?>

  <!-- Ringkasan Role -->
  <section class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <article class="rounded-xl bg-white border border-slate-200 p-5 shadow-sm flex items-center justify-between">
      <div>
        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Role Admin</span>
        <div class="font-headline font-extrabold text-3xl text-slate-900 mt-1 tabular-nums"><?= $cntAdmin ?></div>
      </div>
      <span class="px-3 py-1 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-bold">Akses Penuh</span>
    </article>

    <article class="rounded-xl bg-white border border-slate-200 p-5 shadow-sm flex items-center justify-between">
      <div>
        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Role Resepsionis</span>
        <div class="font-headline font-extrabold text-3xl text-slate-900 mt-1 tabular-nums"><?= $cntFo ?></div>
      </div>
      <span class="px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold">Front Office</span>
    </article>

    <article class="rounded-xl bg-white border border-slate-200 p-5 shadow-sm flex items-center justify-between">
      <div>
        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Role Housekeeping</span>
        <div class="font-headline font-extrabold text-3xl text-slate-900 mt-1 tabular-nums"><?= $cntHk ?></div>
      </div>
      <span class="px-3 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-xs font-bold">Kebersihan Kamar</span>
    </article>
  </section>

  <!-- Toolbar & Tabel -->
  <section class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-sm">
    <header class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
      <form method="GET" action="users.php" class="flex flex-wrap items-center gap-2">
        <input name="q" type="search" value="<?= e($q) ?>" placeholder="Cari nama atau username..." class="rounded-xl border-slate-300 px-3 py-1.5 text-sm">
        <select name="role" onchange="this.form.submit()" class="rounded-xl border-slate-300 px-3 py-1.5 text-sm">
          <option value="all" <?= $roleFilter === 'all' ? 'selected' : '' ?>>Semua Role</option>
          <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>admin</option>
          <option value="resepsionis" <?= $roleFilter === 'resepsionis' ? 'selected' : '' ?>>resepsionis</option>
          <option value="housekeeping" <?= $roleFilter === 'housekeeping' ? 'selected' : '' ?>>housekeeping</option>
        </select>
        <button type="submit" class="px-3 py-1.5 rounded-xl bg-slate-900 text-white text-xs font-semibold">Filter</button>
      </form>

      <button type="button" onclick="openUserModal()" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-[#1B3F7B] hover:bg-[#153263] text-white text-sm font-semibold shadow-sm">
        <span class="material-symbols-outlined text-lg">person_add</span>
        <span>Tambah User</span>
      </button>
    </header>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse text-sm">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="px-5 py-3">ID</th>
            <th class="px-5 py-3">Nama Staf</th>
            <th class="px-5 py-3">Username</th>
            <th class="px-5 py-3">Role</th>
            <th class="px-5 py-3">Status</th>
            <th class="px-5 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($users as $u):
            $rBadge = match ($u['role']) {
                'admin'        => 'bg-indigo-100 text-indigo-800 border border-indigo-200',
                'resepsionis'  => 'bg-teal-100 text-teal-800 border border-teal-200',
                'housekeeping' => 'bg-amber-100 text-amber-800 border border-amber-200',
                default        => 'bg-slate-100 text-slate-700',
            };
          ?>
            <tr class="hover:bg-slate-50/70">
              <td class="px-5 py-3.5 font-mono text-xs text-slate-500">#<?= (int)$u['id'] ?></td>
              <td class="px-5 py-3.5 font-semibold text-slate-900"><?= e($u['nama']) ?></td>
              <td class="px-5 py-3.5 font-mono text-xs text-slate-700"><?= e($u['username']) ?></td>
              <td class="px-5 py-3.5"><span class="px-2.5 py-0.5 rounded-full text-xs font-bold <?= $rBadge ?>"><?= e($u['role']) ?></span></td>
              <td class="px-5 py-3.5">
                <?php if ((int)$u['is_active'] === 1): ?>
                  <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold">Aktif</span>
                <?php else: ?>
                  <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-500 text-xs font-bold">Nonaktif</span>
                <?php endif; ?>
              </td>
              <td class="px-5 py-3.5 text-right">
                <div class="inline-flex items-center gap-1.5">
                  <button type="button" onclick='openUserModal(<?= json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)' class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">Edit</button>
                  <?php if ((int)$u['id'] !== (int)$currentUser['id']): ?>
                    <form method="POST" action="users.php" class="inline" onsubmit="return confirm('Hapus user <?= e($u['username']) ?>?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_user">
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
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

  <!-- Modal Tambah / Edit User -->
  <div id="user-modal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
      <header class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
        <h3 id="u-modal-title" class="font-headline font-bold text-base">Tambah Akun Staf</h3>
        <button type="button" onclick="document.getElementById('user-modal').classList.add('hidden')" class="text-slate-300 hover:text-white"><span class="material-symbols-outlined">close</span></button>
      </header>
      <form method="POST" action="users.php" class="p-6 flex flex-col gap-3">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_user">
        <input type="hidden" name="id" id="u-id" value="0">

        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Nama Lengkap</span>
          <input id="u-nama" name="nama" type="text" required placeholder="Contoh: Riko Pratama" class="rounded-xl border-slate-300 text-sm">
        </label>
        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Username</span>
          <input id="u-username" name="username" type="text" required placeholder="Contoh: riko.fo" class="rounded-xl border-slate-300 font-mono text-sm">
        </label>
        <label class="flex flex-col gap-1">
          <span id="u-pass-label" class="text-xs font-semibold text-slate-700">Password (Minimal 6 karakter)</span>
          <input id="u-pass" name="password" type="password" placeholder="••••••" class="rounded-xl border-slate-300 text-sm">
        </label>
        <label class="flex flex-col gap-1">
          <span class="text-xs font-semibold text-slate-700">Role</span>
          <select id="u-role" name="role" class="rounded-xl border-slate-300 text-sm">
            <option value="resepsionis">resepsionis</option>
            <option value="housekeeping">housekeeping</option>
            <option value="admin">admin</option>
          </select>
        </label>
        <label class="inline-flex items-center gap-2 pt-1">
          <input id="u-active" name="is_active" type="checkbox" checked class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
          <span class="text-sm text-slate-700 font-medium">Akun Aktif</span>
        </label>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" onclick="document.getElementById('user-modal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-semibold">Batal</button>
          <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Simpan User</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function openUserModal(u = null) {
      document.getElementById('u-modal-title').textContent = u ? `Edit Akun: ${u.username}` : 'Tambah Akun Staf';
      document.getElementById('u-id').value = u ? u.id : 0;
      document.getElementById('u-nama').value = u ? u.nama : '';
      document.getElementById('u-username').value = u ? u.username : '';
      document.getElementById('u-role').value = u ? u.role : 'resepsionis';
      document.getElementById('u-active').checked = u ? Number(u.is_active) === 1 : true;
      const passEl = document.getElementById('u-pass');
      passEl.value = '';
      passEl.required = !u;
      document.getElementById('u-pass-label').textContent = u ? 'Password Baru (Kosongkan jika tidak diubah)' : 'Password (Minimal 6 karakter)';
      document.getElementById('user-modal').classList.remove('hidden');
    }
  </script>

<?php render_layout_end(); ?>
