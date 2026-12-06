<?php
/**
 * Shared Layout Template — The Alana Hotel Bali Core PMS
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

function render_head(string $pageTitle): void
{
    $title = e($pageTitle) . ' | ' . HOTEL_NAME . ' PMS';
    echo <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$title}</title>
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
  <script>
    tailwind.config = {
      darkMode: 'class',
      theme: {
        extend: {
          fontFamily: {
            display: ['-apple-system', 'BlinkMacSystemFont', '"SF Pro Display"', '"SF Pro Text"', 'system-ui', 'sans-serif'],
            headline: ['-apple-system', 'BlinkMacSystemFont', '"SF Pro Display"', '"SF Pro Text"', 'system-ui', 'sans-serif'],
            body: ['-apple-system', 'BlinkMacSystemFont', '"SF Pro Text"', '"SF Pro Display"', 'system-ui', 'sans-serif'],
            sans: ['-apple-system', 'BlinkMacSystemFont', '"SF Pro Text"', '"SF Pro Display"', 'system-ui', 'sans-serif'],
            mono: ['"SF Mono"', 'ui-monospace', 'SFMono-Regular', 'Menlo', 'Monaco', 'Consolas', 'monospace'],
          },
          colors: {
            alana: {
              navy: '#1B3F7B',
              dark: '#0F172A',
              slate: '#334155',
            }
          }
        }
      }
    };
  </script>
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
  <style>
    body {
      font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "SF Pro Display", system-ui, -apple-system, sans-serif;
      background-color: #F8FAFC;
      color: #0F172A;
      -webkit-font-smoothing: antialiased;
      -moz-osx-font-smoothing: grayscale;
    }
    h1, h2, h3, .font-headline {
      font-family: -apple-system, BlinkMacSystemFont, "SF Pro Display", "SF Pro Text", system-ui, sans-serif;
      letter-spacing: -0.015em;
    }
    .font-mono {
      font-family: "SF Mono", ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    }
    .material-symbols-outlined {
      display: inline-block; width: 1em; height: 1em; line-height: 1 !important;
      overflow: hidden; white-space: nowrap; direction: ltr; vertical-align: middle;
    }

    /* Dark Mode Theme Overrides (Soft Slate Palette) */
    html.dark body { background-color: #0F172A !important; color: #F1F5F9 !important; }
    html.dark .bg-white,
    html.dark .bg-white\/60,
    html.dark .bg-white\/80 { background-color: #1E293B !important; }
    html.dark .bg-slate-50,
    html.dark .bg-slate-50\/50,
    html.dark .bg-slate-50\/60,
    html.dark .bg-slate-50\/70 { background-color: #162032 !important; }
    html.dark .bg-slate-100 { background-color: #263348 !important; }
    html.dark .border-slate-100,
    html.dark .border-slate-200,
    html.dark .border-slate-200\/60,
    html.dark .border-slate-200\/70,
    html.dark .border-slate-200\/80,
    html.dark .border-slate-200\/90,
    html.dark .border-slate-300 { border-color: #334155 !important; }
    html.dark .divide-slate-100 > :not([hidden]) ~ :not([hidden]) { border-color: #334155 !important; }

    html.dark .text-slate-900,
    html.dark .text-slate-800 { color: #F1F5F9 !important; }
    html.dark .text-slate-700 { color: #E2E8F0 !important; }
    html.dark .text-slate-600 { color: #CBD5E1 !important; }
    html.dark .text-slate-500,
    html.dark .text-slate-400 { color: #94A3B8 !important; }
    html.dark .text-\[\#1B3F7B\] { color: #93C5FD !important; }

    html.dark input:not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="button"]),
    html.dark select,
    html.dark textarea {
      background-color: #0F172A !important;
      border-color: #334155 !important;
      color: #F1F5F9 !important;
    }
    html.dark input::placeholder,
    html.dark textarea::placeholder { color: #64748B !important; }

    html.dark .hover\:bg-slate-50:hover,
    html.dark .hover\:bg-slate-50\/70:hover,
    html.dark .hover\:bg-slate-100:hover { background-color: #263348 !important; }

    /* Soft Status Flags in Dark Mode */
    html.dark .bg-emerald-50, html.dark .bg-emerald-50\/70, html.dark .bg-emerald-50\/80, html.dark .bg-emerald-100 { background-color: rgba(16, 185, 129, 0.14) !important; }
    html.dark .border-emerald-200, html.dark .border-emerald-200\/70, html.dark .border-emerald-200\/80, html.dark .border-emerald-200\/90, html.dark .border-emerald-300 { border-color: rgba(16, 185, 129, 0.35) !important; }
    html.dark .text-emerald-700, html.dark .text-emerald-800, html.dark .text-emerald-600\/80 { color: #6EE7B7 !important; }

    html.dark .bg-sky-50, html.dark .bg-sky-50\/70, html.dark .bg-sky-50\/80, html.dark .bg-sky-100,
    html.dark .bg-blue-50, html.dark .bg-blue-100 { background-color: rgba(56, 189, 248, 0.14) !important; }
    html.dark .border-sky-200, html.dark .border-sky-200\/70, html.dark .border-sky-200\/80, html.dark .border-sky-200\/90, html.dark .border-sky-300,
    html.dark .border-blue-200 { border-color: rgba(56, 189, 248, 0.35) !important; }
    html.dark .text-sky-700, html.dark .text-sky-800, html.dark .text-sky-900, html.dark .text-sky-600\/80, html.dark .text-sky-700\/75,
    html.dark .text-blue-700, html.dark .text-blue-800 { color: #7DD3FC !important; }

    html.dark .bg-amber-50, html.dark .bg-amber-50\/70, html.dark .bg-amber-50\/80, html.dark .bg-amber-100 { background-color: rgba(245, 158, 11, 0.14) !important; }
    html.dark .border-amber-200, html.dark .border-amber-200\/70, html.dark .border-amber-200\/80, html.dark .border-amber-200\/90, html.dark .border-amber-300 { border-color: rgba(245, 158, 11, 0.35) !important; }
    html.dark .text-amber-700, html.dark .text-amber-800, html.dark .text-amber-900, html.dark .text-amber-600\/80 { color: #FCD34D !important; }

    html.dark .bg-rose-50, html.dark .bg-rose-50\/70, html.dark .bg-rose-50\/80, html.dark .bg-rose-100 { background-color: rgba(244, 63, 94, 0.14) !important; }
    html.dark .border-rose-200, html.dark .border-rose-200\/70, html.dark .border-rose-200\/80, html.dark .border-rose-200\/90, html.dark .border-rose-300 { border-color: rgba(244, 63, 94, 0.35) !important; }
    html.dark .text-rose-700, html.dark .text-rose-800, html.dark .text-rose-600\/80 { color: #FDA4AF !important; }

    html.dark .bg-indigo-50, html.dark .bg-indigo-100 { background-color: rgba(99, 102, 241, 0.16) !important; }
    html.dark .border-indigo-200 { border-color: rgba(99, 102, 241, 0.35) !important; }
    html.dark .text-indigo-700, html.dark .text-indigo-800 { color: #A5B4FC !important; }

    @media print {
      .no-print { display: none !important; }
      html.dark body, body { background: #ffffff !important; color: #0F172A !important; }
      html.dark .bg-white { background-color: #ffffff !important; }
      html.dark .text-slate-900, html.dark .text-slate-800, html.dark .text-slate-700 { color: #0F172A !important; }
      main { padding: 0 !important; }
    }
  </style>
</head>
<body class="bg-slate-50 min-h-screen antialiased transition-colors duration-150">
HTML;
}

function render_layout_start(string $pageTitle, string $activeNav, string $headerTitle, string $headerSubtitle, ?array $ctaButton = null): void
{
    $user = require_login();
    $pdo = get_db();
    $hkPending = get_hk_pending_count($pdo);
    $flash = get_flash();
    $todayDisplay = format_tanggal(date('Y-m-d'));

    render_head($pageTitle);

    $role = $user['role'];
    $roleLabel = match ($role) {
        'admin'        => 'Administrator',
        'resepsionis'  => 'Resepsionis',
        'housekeeping' => 'Housekeeping',
        default        => ucfirst($role),
    };
    $roleBadgeClass = match ($role) {
        'admin'        => 'bg-indigo-500/20 text-indigo-200 border border-indigo-400/30',
        'resepsionis'  => 'bg-teal-500/20 text-teal-200 border border-teal-400/30',
        'housekeeping' => 'bg-amber-500/20 text-amber-200 border border-amber-400/30',
        default        => 'bg-slate-700 text-slate-200',
    };

    $navClass = static function (string $key) use ($activeNav): string {
        if ($key === $activeNav) {
            return 'flex items-center justify-between px-3 py-2.5 rounded-lg bg-slate-700/80 text-white font-semibold transition-colors';
        }
        return 'flex items-center justify-between px-3 py-2.5 rounded-lg text-slate-300 hover:bg-white/10 hover:text-white font-medium transition-colors';
    };

    $userInitials = e(initials($user['nama']));
    $userName = e($user['nama']);
    ?>
    <div class="min-h-screen flex flex-col lg:flex-row">

      <!-- Mobile Header Bar -->
      <div class="no-print lg:hidden bg-slate-900 text-white px-4 py-3 flex items-center justify-between border-b border-slate-800">
        <div class="flex items-center gap-2.5">
          <div class="w-10 h-10 rounded-lg bg-white p-1 flex items-center justify-center shrink-0">
            <img src="assets/logos/logo-alana-penida.png" alt="<?= e(HOTEL_NAME) ?>" class="w-full h-full object-contain">
          </div>
          <div>
            <div class="font-headline font-bold text-sm leading-tight"><?= e(HOTEL_NAME) ?></div>
            <div class="text-[11px] text-slate-400 font-mono">Core PMS</div>
          </div>
        </div>
        <button type="button" onclick="toggleDarkMode()" title="Ganti Tema (Light / Dark)" aria-label="Ganti Tema" class="p-2 rounded-lg bg-white/10 text-white hover:bg-white/20 mr-1">
          <span class="material-symbols-outlined theme-toggle-icon text-[20px]">dark_mode</span>
        </button>
        <button type="button" onclick="document.getElementById('mobile-sidebar').classList.toggle('hidden')" class="p-2 rounded-lg bg-white/10 text-white hover:bg-white/20" aria-label="Menu">
          <span class="material-symbols-outlined">menu</span>
        </button>
      </div>

      <!-- Sidebar Navigasi Profesional (Sticky / Fixed saat scroll) -->
      <aside id="mobile-sidebar" class="no-print hidden lg:flex w-full lg:w-64 shrink-0 lg:sticky lg:top-0 lg:h-screen lg:overflow-y-auto bg-slate-800 text-white flex-col justify-between border-r border-slate-700/60">
        <div class="p-5 flex flex-col gap-6">
          <!-- Brand Header -->
          <a href="index.php" class="flex items-center gap-3 px-1 group">
            <div class="w-11 h-11 rounded-xl bg-white p-1.5 flex items-center justify-center shadow-sm shrink-0">
              <img src="assets/logos/logo-alana-penida.png" alt="<?= e(HOTEL_NAME) ?>" class="w-full h-full object-contain">
            </div>
            <div class="flex flex-col min-w-0">
              <span class="font-headline font-bold text-[15px] tracking-tight text-white truncate">The Alana Bali</span>
              <span class="font-mono text-[11px] text-slate-400 truncate">Core PMS</span>
            </div>
          </a>

          <!-- Navigation -->
          <nav aria-label="Navigasi Utama" class="flex flex-col gap-1.5 text-sm">
            <?php if (is_role('admin', 'resepsionis')): ?>
              <div class="px-3 pt-1 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Front Office</div>
              <a href="dashboard.php" class="<?= $navClass('dashboard') ?>">
                <span class="flex items-center gap-2.5">
                  <span class="material-symbols-outlined text-[19px]">grid_view</span>
                  <span>Room Rack</span>
                </span>
              </a>
              <a href="reservations.php" class="<?= $navClass('reservations') ?>">
                <span class="flex items-center gap-2.5">
                  <span class="material-symbols-outlined text-[19px]">calendar_month</span>
                  <span>Reservasi &amp; Tamu</span>
                </span>
              </a>
            <?php endif; ?>

            <div class="px-3 pt-4 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Operasional</div>
            <a href="housekeeping.php" class="<?= $navClass('housekeeping') ?>">
              <span class="flex items-center gap-2.5">
                <span class="material-symbols-outlined text-[19px]">cleaning_services</span>
                <span>Housekeeping</span>
              </span>
              <?php if ($hkPending > 0): ?>
                <span class="inline-flex items-center justify-center min-w-[22px] h-[22px] px-1.5 rounded-full bg-amber-400 text-slate-950 font-mono text-[11px] font-bold tabular-nums shadow">
                  <?= $hkPending ?>
                </span>
              <?php endif; ?>
            </a>

            <?php if (is_role('admin', 'resepsionis')): ?>
              <div class="px-3 pt-4 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Manajemen &amp; Channel</div>
              <a href="rooms.php" class="<?= $navClass('rooms') ?>">
                <span class="flex items-center gap-2.5">
                  <span class="material-symbols-outlined text-[19px]">king_bed</span>
                  <span>Kamar &amp; Tipe</span>
                </span>
              </a>
              <a href="reports.php" class="<?= $navClass('reports') ?>">
                <span class="flex items-center gap-2.5">
                  <span class="material-symbols-outlined text-[19px]">monitoring</span>
                  <span>Laporan Okupansi</span>
                </span>
              </a>
              <a href="ota.php" class="<?= $navClass('ota') ?>">
                <span class="flex items-center gap-2.5">
                  <span class="material-symbols-outlined text-[19px]">sync_alt</span>
                  <span>Integrasi OTA</span>
                </span>
              </a>
            <?php endif; ?>

            <?php if (is_role('admin')): ?>
              <a href="users.php" class="<?= $navClass('users') ?>">
                <span class="flex items-center gap-2.5">
                  <span class="material-symbols-outlined text-[19px]">manage_accounts</span>
                  <span>Manajemen User</span>
                </span>
              </a>
            <?php endif; ?>
          </nav>
        </div>

        <!-- Active User Card -->
        <div class="p-4 border-t border-white/10 bg-black/20">
          <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0">
              <div class="w-9 h-9 rounded-lg bg-[#1B3F7B] text-white flex items-center justify-center font-headline font-bold text-xs shrink-0 border border-white/15">
                <?= $userInitials ?>
              </div>
              <div class="flex flex-col min-w-0">
                <span class="font-semibold text-sm text-white truncate"><?= $userName ?></span>
                <span class="inline-block w-fit mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-semibold <?= $roleBadgeClass ?>">
                  <?= e($roleLabel) ?>
                </span>
              </div>
            </div>
            <a href="logout.php" title="Keluar dari Sistem" aria-label="Keluar" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-rose-500/80 text-slate-200 hover:text-white flex items-center justify-center transition-colors shrink-0">
              <span class="material-symbols-outlined text-[18px]">logout</span>
            </a>
          </div>
        </div>
      </aside>

      <!-- Main Content Wrapper -->
      <div class="flex-1 flex flex-col min-w-0">
        <!-- Top Bar -->
        <header class="no-print bg-white border-b border-slate-200 px-6 py-4 flex flex-wrap items-center justify-between gap-4 sticky top-0 z-30">
          <div class="flex flex-col">
            <div class="flex items-center gap-2">
              <span class="inline-block w-2 h-2 rounded-full bg-[#1B3F7B]"></span>
              <span class="text-[11px] font-semibold uppercase tracking-wider text-[#1B3F7B]"><?= e(HOTEL_NAME) ?> • Seminyak</span>
            </div>
            <h1 class="font-headline font-bold text-xl sm:text-2xl text-slate-900 tracking-tight"><?= e($headerTitle) ?></h1>
            <p class="text-xs sm:text-sm text-slate-500"><?= e($headerSubtitle) ?></p>
          </div>

          <div class="flex items-center gap-2.5">
            <button type="button" onclick="toggleDarkMode()" title="Ganti Tema (Light / Dark)" aria-label="Ganti Tema" class="inline-flex items-center justify-center w-9 h-9 rounded-lg bg-slate-50 border border-slate-200 text-slate-600 hover:bg-slate-100 transition-colors">
              <span class="material-symbols-outlined theme-toggle-icon text-[18px]">dark_mode</span>
            </button>
            <div class="hidden sm:flex items-center gap-2 px-3 py-2 rounded-lg bg-slate-50 border border-slate-200 text-slate-700">
              <span class="material-symbols-outlined text-[17px] text-[#1B3F7B]">calendar_today</span>
              <span class="font-mono text-xs font-semibold tabular-nums"><?= e($todayDisplay) ?> • WITA</span>
            </div>
            <?php if ($ctaButton): ?>
              <a href="<?= e($ctaButton['href']) ?>" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-[#2B4C7E] hover:bg-[#223D66] text-white font-semibold text-sm shadow-xs transition-colors">
                <span class="material-symbols-outlined text-[18px]"><?= e($ctaButton['icon'] ?? 'add') ?></span>
                <span><?= e($ctaButton['label']) ?></span>
              </a>
            <?php endif; ?>
          </div>
        </header>

        <main class="p-4 sm:p-6 flex-1 flex flex-col gap-6">
          <?php if ($flash): ?>
            <?php
              $isErr = $flash['type'] === 'error';
              $fCls = $isErr
                ? 'bg-rose-50 border-rose-300 text-rose-800'
                : 'bg-emerald-50 border-emerald-300 text-emerald-800';
              $fIcon = $isErr ? 'error' : 'check_circle';
            ?>
            <div class="no-print flex items-center justify-between gap-3 px-4 py-3 rounded-xl border <?= $fCls ?> shadow-sm">
              <div class="flex items-center gap-2.5 text-sm font-medium">
                <span class="material-symbols-outlined text-lg"><?= $fIcon ?></span>
                <span><?= e($flash['message']) ?></span>
              </div>
              <button type="button" onclick="this.parentElement.remove()" class="opacity-60 hover:opacity-100">
                <span class="material-symbols-outlined text-base">close</span>
              </button>
            </div>
          <?php endif; ?>
    <?php
}

function render_layout_end(): void
{
    ?>
        </main>
        <footer class="no-print px-6 py-3 border-t border-slate-200/70 bg-white/60 text-xs text-slate-500 flex flex-wrap items-center justify-between gap-2">
          <span>&copy; <?= date('Y') ?> <strong><?= e(HOTEL_NAME) ?></strong> — <?= e(HOTEL_ADDRESS) ?></span>
          <span class="font-mono text-[11px] text-slate-400">&copy; Fabian Jason Song - 231011400173 - 07TPLE004</span>
        </footer>
      </div>
    </div>
    <script>
      function syncThemeIcons() {
        const isDark = document.documentElement.classList.contains('dark');
        document.querySelectorAll('.theme-toggle-icon').forEach(function (el) {
          el.textContent = isDark ? 'light_mode' : 'dark_mode';
        });
      }
      function toggleDarkMode() {
        const html = document.documentElement;
        const nextDark = !html.classList.contains('dark');
        html.classList.toggle('dark', nextDark);
        try { localStorage.setItem('pms_theme', nextDark ? 'dark' : 'light'); } catch (e) {}
        syncThemeIcons();
      }
      syncThemeIcons();
    </script>
  </body>
</html>
    <?php
}
