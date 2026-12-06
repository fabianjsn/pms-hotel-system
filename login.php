<?php
require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
    header('Location: index.php');
    exit;
}

$error = '';
$usernameVal = '';

// Rate limiting sederhana berbasis session (maks 5 percobaan gagal per 5 menit)
$maxAttempts = 5;
$lockSeconds = 300;
$attempts = (int)($_SESSION['login_attempts'] ?? 0);
$lockUntil = (int)($_SESSION['login_lock_until'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if ($lockUntil > time()) {
        $waitMin = (int)ceil(($lockUntil - time()) / 60);
        $error = "Terlalu banyak percobaan login gagal. Silakan coba lagi dalam {$waitMin} menit.";
    } else {
        if ($lockUntil !== 0 && $lockUntil <= time()) {
            $_SESSION['login_attempts'] = 0;
            $_SESSION['login_lock_until'] = 0;
            $attempts = 0;
        }

        $username = trim($_POST['username'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $usernameVal = $username;

        if ($username === '' || $password === '') {
            $error = 'Username dan password wajib diisi.';
        } else {
            $pdo = get_db();
            $stmt = $pdo->prepare('SELECT id, nama, username, password, role, is_active FROM users WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password'])) {
                $attempts++;
                $_SESSION['login_attempts'] = $attempts;
                if ($attempts >= $maxAttempts) {
                    $_SESSION['login_lock_until'] = time() + $lockSeconds;
                    $error = 'Terlalu banyak percobaan login gagal. Akun dikunci sementara selama 5 menit.';
                } else {
                    $error = 'Username atau password salah.';
                }
            } elseif ((int)$user['is_active'] !== 1) {
                $error = 'Akun Anda sedang dinonaktifkan oleh Administrator.';
            } else {
                $_SESSION['login_attempts'] = 0;
                $_SESSION['login_lock_until'] = 0;
                session_regenerate_id(true);
                $_SESSION['pms_user'] = [
                    'id'       => (int)$user['id'],
                    'nama'     => $user['nama'],
                    'username' => $user['username'],
                    'role'     => $user['role'],
                ];
                set_flash('success', "Selamat datang kembali, {$user['nama']} ({$user['role']})!");
                header('Location: index.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login Core PMS | <?= e(HOTEL_NAME) ?></title>
  <link rel="icon" type="image/png" href="assets/logos/logo-alana-penida.png">
  <script>
    (function () {
      try {
        var saved = localStorage.getItem('pms_theme');
        if (saved === 'dark' || (!saved && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
          document.documentElement.classList.add('dark');
        }
      } catch (e) {}
    })();
  </script>
  <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
  <script>tailwind.config = { darkMode: 'class' };</script>
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
  <style>
    body {
      font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "SF Pro Display", system-ui, sans-serif;
      -webkit-font-smoothing: antialiased;
      -moz-osx-font-smoothing: grayscale;
    }
    h1, h2, .font-headline {
      font-family: -apple-system, BlinkMacSystemFont, "SF Pro Display", "SF Pro Text", system-ui, sans-serif;
      letter-spacing: -0.015em;
    }
    .font-mono {
      font-family: "SF Mono", ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    }
    .material-symbols-outlined { display: inline-block; width: 1em; height: 1em; line-height: 1 !important; overflow: hidden; vertical-align: middle; }
    html.dark body { background-color: #0F172A !important; color: #F1F5F9 !important; }
    html.dark .bg-white { background-color: #1E293B !important; }
    html.dark .border-slate-200, html.dark .border-slate-100 { border-color: #334155 !important; }
    html.dark .text-slate-900 { color: #F1F5F9 !important; }
    html.dark .text-slate-700 { color: #E2E8F0 !important; }
    html.dark .text-slate-500, html.dark .text-slate-400 { color: #94A3B8 !important; }
    html.dark input:not([type="submit"]):not([type="button"]) { background-color: #0F172A !important; border-color: #334155 !important; color: #F1F5F9 !important; }
  </style>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4 sm:p-8 transition-colors duration-150">

  <main class="w-full max-w-4xl grid grid-cols-1 lg:grid-cols-12 rounded-2xl overflow-hidden shadow-xl border border-slate-200 bg-white">

    <!-- Panel Kiri: Identitas The Alana Hotel Bali -->
    <section class="lg:col-span-5 bg-slate-800 text-white p-8 flex flex-col justify-between gap-8 relative overflow-hidden">
      <div class="relative z-10 flex flex-col gap-5">
        <div class="w-16 h-16 rounded-xl bg-white p-2 flex items-center justify-center shadow-sm">
          <img src="assets/logos/logo-alana-penida.png" alt="<?= e(HOTEL_NAME) ?>" class="w-full h-full object-contain">
        </div>
        <div>
          <span class="inline-block px-3 py-1 rounded-full bg-white/10 border border-white/15 text-slate-200 text-xs font-semibold tracking-wide uppercase mb-3">
            Property Management System
          </span>
          <h1 class="font-headline font-extrabold text-3xl leading-tight tracking-tight">
            <?= e(HOTEL_NAME) ?>
          </h1>
          <p class="mt-2 text-sm text-slate-300 leading-relaxed">
            Portal operasional internal untuk Front Office, Housekeeping, dan Manajemen Properti.
          </p>
        </div>
      </div>

      <div class="relative z-10 flex flex-col gap-3 text-xs text-slate-300 border-t border-white/15 pt-5">
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined text-amber-300 text-base">location_on</span>
          <span><?= e(HOTEL_ADDRESS) ?></span>
        </div>
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined text-slate-300 text-base">call</span>
          <span>Front Desk: <?= e(HOTEL_PHONE) ?></span>
        </div>
      </div>
    </section>

    <!-- Panel Kanan: Form Login -->
    <section class="lg:col-span-7 p-8 sm:p-10 flex flex-col justify-center gap-6 bg-white relative">
      <button type="button" onclick="toggleLoginTheme()" title="Ganti Tema (Light / Dark)" aria-label="Ganti Tema" class="absolute top-6 right-6 w-9 h-9 rounded-lg border border-slate-200 text-slate-500 hover:bg-slate-100 flex items-center justify-center transition-colors">
        <span id="login-theme-icon" class="material-symbols-outlined text-[18px]">dark_mode</span>
      </button>
      <div>
        <h2 class="font-headline font-bold text-2xl text-slate-900">Login Staf</h2>
        <p class="text-sm text-slate-500 mt-1">Silakan masuk menggunakan akun karyawan yang terdaftar.</p>
      </div>

      <?php if ($error !== ''): ?>
        <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm font-medium">
          <span class="material-symbols-outlined text-lg">error</span>
          <span><?= e($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" action="login.php" class="flex flex-col gap-4">
        <?= csrf_field() ?>
        <label class="flex flex-col gap-1.5">
          <span class="text-sm font-semibold text-slate-700">Username</span>
          <div class="relative">
            <span class="material-symbols-outlined text-slate-400 text-lg absolute left-3.5 top-1/2 -translate-y-1/2">person</span>
            <input id="login-user" name="username" type="text" required value="<?= e($usernameVal) ?>" placeholder="Masukkan username"
              class="w-full rounded-xl border-slate-300 bg-slate-50/60 pl-10 pr-4 py-2.5 font-mono text-sm text-slate-900 focus:border-indigo-600 focus:ring-indigo-600">
          </div>
        </label>

        <label class="flex flex-col gap-1.5">
          <span class="text-sm font-semibold text-slate-700">Password</span>
          <div class="relative">
            <span class="material-symbols-outlined text-slate-400 text-lg absolute left-3.5 top-1/2 -translate-y-1/2">lock</span>
            <input id="login-pass" name="password" type="password" required placeholder="Masukkan password"
              class="w-full rounded-xl border-slate-300 bg-slate-50/60 pl-10 pr-11 py-2.5 text-sm text-slate-900 focus:border-indigo-600 focus:ring-indigo-600">
            <button type="button" onclick="togglePass()" aria-label="Tampilkan password" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700">
              <span id="pass-icon" class="material-symbols-outlined text-lg">visibility</span>
            </button>
          </div>
        </label>

        <button type="submit" class="mt-2 w-full py-3 px-4 rounded-xl bg-[#2B4C7E] hover:bg-[#223D66] text-white font-semibold text-sm shadow-xs transition-colors flex items-center justify-center gap-2">
          <span>Masuk ke Sistem PMS</span>
          <span class="material-symbols-outlined text-lg">arrow_forward</span>
        </button>
      </form>

      <footer class="pt-4 border-t border-slate-100 text-center">
        <span class="font-mono text-[11px] text-slate-400">&copy; Fabian Jason Song - 231011400173 - 07TPLE004</span>
      </footer>
    </section>

  </main>

  <script>
    function syncLoginTheme() {
      const isDark = document.documentElement.classList.contains('dark');
      const ico = document.getElementById('login-theme-icon');
      if (ico) ico.textContent = isDark ? 'light_mode' : 'dark_mode';
    }
    function toggleLoginTheme() {
      const html = document.documentElement;
      const next = !html.classList.contains('dark');
      html.classList.toggle('dark', next);
      try { localStorage.setItem('pms_theme', next ? 'dark' : 'light'); } catch (e) {}
      syncLoginTheme();
    }
    syncLoginTheme();

    function togglePass() {
      const inp = document.getElementById('login-pass');
      const ico = document.getElementById('pass-icon');
      if (inp.type === 'password') {
        inp.type = 'text';
        ico.textContent = 'visibility_off';
      } else {
        inp.type = 'password';
        ico.textContent = 'visibility';
      }
    }
  </script>
</body>
</html>
