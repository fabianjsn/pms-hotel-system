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
  <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
  <script>
    tailwind.config = {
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
    @media print {
      .no-print { display: none !important; }
      body { background: #ffffff !important; }
      main { padding: 0 !important; }
    }
  </style>
</head>
<body class="bg-slate-50 min-h-screen antialiased">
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
            return 'flex items-center justify-between px-3 py-2.5 rounded-lg bg-[#1B3F7B] text-white font-semibold shadow-sm transition-colors';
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
        <button type="button" onclick="document.getElementById('mobile-sidebar').classList.toggle('hidden')" class="p-2 rounded-lg bg-white/10 text-white hover:bg-white/20" aria-label="Menu">
          <span class="material-symbols-outlined">menu</span>
        </button>
      </div>

      <!-- Sidebar Navigasi Profesional -->
      <aside id="mobile-sidebar" class="no-print hidden lg:flex w-full lg:w-64 shrink-0 bg-slate-900 text-white flex-col justify-between border-r border-slate-800">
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

          <div class="flex items-center gap-3">
            <div class="hidden sm:flex items-center gap-2 px-3 py-2 rounded-lg bg-slate-50 border border-slate-200 text-slate-700">
              <span class="material-symbols-outlined text-[17px] text-[#1B3F7B]">calendar_today</span>
              <span class="font-mono text-xs font-semibold tabular-nums"><?= e($todayDisplay) ?></span>
            </div>
            <?php if ($ctaButton): ?>
              <a href="<?= e($ctaButton['href']) ?>" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-[#1B3F7B] hover:bg-[#153263] text-white font-semibold text-sm shadow-sm transition-colors">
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
  </body>
</html>
    <?php
}
