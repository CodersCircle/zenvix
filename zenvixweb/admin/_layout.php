<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/content.php';

/** Flash messages survive one redirect. */
function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function admin_asset(string $path): string
{
    if (preg_match('#^https?://#', $path)) return $path;
    return (admin_is_separate() ? site_url() . '/' : '../') . ltrim($path, '/');
}

function layout_head(string $title, ?array $admin = null, string $tab = ''): void
{
    $favicon = e(admin_asset((string)c('branding.favicon')));
    $logo = e(admin_asset((string)c('branding.admin_logo')));
    $n = e(nonce());
    ?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · Zenvix Admin</title>
    <link rel="icon" href="<?= $favicon ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script nonce="<?= $n ?>" src="https://cdn.tailwindcss.com/3.4.16"></script>
    <script nonce="<?= $n ?>">
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: { sans: ['"Plus Jakarta Sans"', 'sans-serif'], display: ['Outfit', 'sans-serif'] },
                    colors: { ink: { 950: '#070a13', 900: '#0d1222', 800: '#141b31', 700: '#1e2745', 600: '#2a3560' } },
                },
            },
        };
        // Apply theme immediately to prevent flashing
        (function() {
            var t = localStorage.getItem('zenvix_admin_theme') || 'system';
            var isDark = (t === 'dark') || (t === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('theme-light', !isDark);
            document.documentElement.classList.toggle('dark', isDark);
        })();
    </script>
    <style>
        .zx-input { width: 100%; border-radius: .75rem; background: #0d1222; border: 1px solid #2a3560; padding: .65rem .9rem; color: #f8fafc; font-size: .9rem; outline: none; transition: border-color .15s, box-shadow .15s; }
        .zx-input:focus { border-color: #8b5cf6; box-shadow: 0 0 0 3px rgba(139,92,246,.25); }
        .zx-label { display: block; font-size: .75rem; font-weight: 600; color: #94a3b8; margin-bottom: .35rem; letter-spacing: .02em; }
        .zx-btn { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; border-radius: .75rem; padding: .6rem 1.1rem; font-weight: 600; font-size: .875rem; transition: all .15s; }
        .zx-btn-primary { background: linear-gradient(135deg,#6366f1,#8b5cf6); color: #fff; box-shadow: 0 8px 24px -8px rgba(139,92,246,.6); }
        .zx-btn-primary:hover { filter: brightness(1.1); }
        .zx-btn-ghost { background: #141b31; border: 1px solid #2a3560; color: #e2e8f0; }
        .zx-btn-ghost:hover { border-color: #8b5cf6; }
        .zx-btn-danger { background: rgba(239,68,68,.12); border: 1px solid rgba(239,68,68,.35); color: #fca5a5; }
        .zx-card { background: rgba(13,18,34,.75); border: 1px solid #1e2745; border-radius: 1.1rem; }
        .zx-glow { background: radial-gradient(600px 300px at 10% -10%, rgba(139,92,246,.18), transparent 60%), radial-gradient(500px 300px at 100% 0%, rgba(6,182,212,.12), transparent 60%); }

        /* Light mode for Admin */
        html.theme-light body { background-color: #f8fafc !important; color: #1e293b !important; }
        html.theme-light .zx-card { background: #ffffff !important; border-color: #e2e8f0 !important; box-shadow: 0 4px 20px -2px rgba(0,0,0,0.05) !important; }
        html.theme-light .zx-input { background: #ffffff !important; border-color: #cbd5e1 !important; color: #0f172a !important; }
        html.theme-light .zx-input:focus { border-color: #7c3aed !important; box-shadow: 0 0 0 3px rgba(124,58,237,.18) !important; }
        html.theme-light .zx-btn-ghost { background: #ffffff !important; border-color: #cbd5e1 !important; color: #1e293b !important; }
        html.theme-light .zx-btn-ghost:hover { border-color: #7c3aed !important; background: #f1f5f9 !important; }
        html.theme-light aside { background: #ffffff !important; border-color: #e2e8f0 !important; }
        html.theme-light header { border-color: #e2e8f0 !important; }
        html.theme-light .text-white { color: #0f172a !important; }
        html.theme-light .text-slate-400 { color: #64748b !important; }
        html.theme-light .text-slate-300 { color: #475569 !important; }
        html.theme-light .text-slate-200 { color: #1e293b !important; }
        html.theme-light .border-ink-700 { border-color: #e2e8f0 !important; }
        html.theme-light .border-ink-600 { border-color: #cbd5e1 !important; }
        html.theme-light .bg-ink-900 { background: #ffffff !important; }
        html.theme-light .bg-ink-950 { background: #f8fafc !important; }
        html.theme-light .bg-ink-800 { background: #f1f5f9 !important; }
        html.theme-light .zx-label { color: #475569 !important; }
        html.theme-light .zx-glow { background: radial-gradient(600px 300px at 10% -10%, rgba(139,92,246,.08), transparent 60%), radial-gradient(500px 300px at 100% 0%, rgba(6,182,212,.06), transparent 60%) !important; }
    </style>
</head>
<body class="h-full bg-ink-950 text-slate-200 font-sans antialiased zx-glow">
<?php if ($admin):
    $tabs = [
        'overview' => ['Overview', 'layout-dashboard'],
        'content' => ['Website content', 'file-text'],
        'branding' => ['Logos & favicon', 'image'],
        'donation' => ['Donations', 'heart-handshake'],
        'demos' => ['Live demos', 'radio'],
        'legal' => ['Terms & Policies', 'file-check'],
        'email' => ['Email & SMTP', 'mail'],
        'security' => ['Security', 'shield-check'],
        'profile' => ['My profile', 'user-round'],
    ];
    $avatar = $admin['avatar'] ? e(admin_asset($admin['avatar'])) : '';
    $initials = e(strtoupper(substr($admin['name'] ?: $admin['email'], 0, 1)));
    ?>
<div class="min-h-full lg:flex">
    <aside class="lg:w-64 lg:shrink-0 lg:min-h-screen border-b lg:border-b-0 lg:border-r border-ink-700 bg-ink-900/80 backdrop-blur">
        <div class="flex items-center justify-between px-5 py-4 lg:py-6">
            <a href="index.php" class="flex items-center gap-3">
                <span class="inline-flex items-center rounded-xl bg-[#0b1020] px-3 py-2 ring-1 ring-white/10"><img src="<?= $logo ?>" alt="Zenvix" class="h-6 w-auto"></span>
                <span class="text-[10px] font-bold tracking-widest text-violet-300 bg-violet-500/10 border border-violet-500/30 rounded-full px-2 py-0.5">ADMIN</span>
            </a>
            <button id="nav-toggle" class="lg:hidden zx-btn zx-btn-ghost !p-2" aria-label="Menu"><i data-lucide="menu" class="w-5 h-5"></i></button>
        </div>
        <nav id="nav-menu" class="hidden lg:block px-3 pb-4 space-y-1">
            <?php foreach ($tabs as $key => [$label, $icon]): $active = $key === $tab; ?>
                <a href="index.php?tab=<?= $key ?>"
                   class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition <?= $active ? 'bg-gradient-to-r from-indigo-500/20 to-violet-500/10 text-white border border-violet-500/30' : 'text-slate-400 hover:text-white hover:bg-ink-800' ?>">
                    <i data-lucide="<?= $icon ?>" class="w-4 h-4"></i><?= e($label) ?>
                </a>
            <?php endforeach; ?>
            <div class="pt-4 mt-4 border-t border-ink-700 space-y-1">
                <a href="<?= e(admin_is_separate() ? site_url() . '/' : '../') ?>" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-slate-400 hover:text-white hover:bg-ink-800"><i data-lucide="external-link" class="w-4 h-4"></i>View website</a>
                <form method="post" action="logout.php"><?= csrf_field() ?>
                    <button class="w-full flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-slate-400 hover:text-red-300 hover:bg-red-500/10"><i data-lucide="log-out" class="w-4 h-4"></i>Sign out</button>
                </form>
            </div>
        </nav>
    </aside>
    <main class="flex-1 min-w-0">
        <header class="flex items-center justify-between gap-4 px-5 sm:px-8 py-5 border-b border-ink-700/60">
            <h1 class="font-display text-xl sm:text-2xl font-bold text-white"><?= e($title) ?></h1>
            <div class="flex items-center gap-3 sm:gap-5">
                <!-- Theme switcher for Admin -->
                <div class="relative">
                    <button type="button" id="admin-theme-btn" class="zx-btn zx-btn-ghost !py-1.5 !px-3 text-xs flex items-center gap-2" title="Toggle theme (Light, Dark, System)">
                        <i data-lucide="sun" id="admin-theme-icon" class="w-4 h-4 text-violet-400"></i>
                        <span id="admin-theme-label" class="hidden sm:inline font-medium">Theme</span>
                        <i data-lucide="chevron-down" class="w-3 h-3 text-slate-400"></i>
                    </button>
                    <div id="admin-theme-menu" class="hidden absolute right-0 mt-2 w-32 rounded-xl border border-ink-700 bg-ink-900 shadow-xl py-1 z-50 text-xs">
                        <button type="button" class="w-full text-left px-3 py-2 hover:bg-violet-500/10 flex items-center gap-2 text-slate-200" onclick="setAdminTheme('light')"><i data-lucide="sun" class="w-3.5 h-3.5 text-amber-400"></i> Light</button>
                        <button type="button" class="w-full text-left px-3 py-2 hover:bg-violet-500/10 flex items-center gap-2 text-slate-200" onclick="setAdminTheme('dark')"><i data-lucide="moon" class="w-3.5 h-3.5 text-violet-400"></i> Dark</button>
                        <button type="button" class="w-full text-left px-3 py-2 hover:bg-violet-500/10 flex items-center gap-2 text-slate-200" onclick="setAdminTheme('system')"><i data-lucide="monitor" class="w-3.5 h-3.5 text-cyan-400"></i> System</button>
                    </div>
                </div>

                <a href="index.php?tab=profile" class="flex items-center gap-3">
                    <span class="hidden sm:block text-right">
                        <span class="block text-sm font-semibold text-white"><?= e($admin['name'] ?: 'Admin') ?></span>
                        <span class="block text-xs text-slate-400"><?= e($admin['email']) ?></span>
                    </span>
                    <?php if ($avatar): ?><img src="<?= $avatar ?>" alt="" class="w-10 h-10 rounded-full object-cover border border-violet-500/40">
                    <?php else: ?><span class="w-10 h-10 rounded-full grid place-items-center bg-gradient-to-br from-indigo-500 to-violet-500 font-bold text-white"><?= $initials ?></span><?php endif; ?>
                </a>
            </div>
        </header>
        <div class="px-5 sm:px-8 py-6 max-w-6xl">
        <?php if (!empty($_SESSION['weak_password'])): ?>
            <a href="index.php?tab=profile#password" class="mb-5 flex items-start gap-3 rounded-xl border border-red-500/40 bg-red-500/10 px-4 py-3 text-sm text-red-800 dark:text-red-100 hover:bg-red-500/15">
                <i data-lucide="shield-alert" class="w-5 h-5 shrink-0 text-red-300"></i>
                <span><strong class="text-red-900 dark:text-white">You're using a common password.</strong> Anyone who guesses it controls your website. Change it now →</span>
            </a>
        <?php endif; ?>
<?php endif;
    foreach (take_flashes() as [$type, $msg]):
        $cls = $type === 'ok' ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-200' : 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-200'; ?>
        <div class="mb-5 rounded-xl border px-4 py-3 text-sm <?= $cls ?> <?= $admin ? '' : 'max-w-md mx-auto mt-6' ?>" role="status"><?= e($msg) ?></div>
    <?php endforeach;
}

function layout_foot(?array $admin = null): void
{
    $n = e(nonce());
    if ($admin) echo "        </div>\n    </main>\n</div>\n";
    ?>
<script nonce="<?= $n ?>" src="https://unpkg.com/lucide@0.469.0/dist/umd/lucide.min.js"></script>
<script nonce="<?= $n ?>">
    lucide.createIcons();
    document.getElementById('nav-toggle')?.addEventListener('click', () => document.getElementById('nav-menu').classList.toggle('hidden'));

    // Admin theme switcher logic
    function setAdminTheme(mode) {
        localStorage.setItem('zenvix_admin_theme', mode);
        applyAdminTheme();
        document.getElementById('admin-theme-menu')?.classList.add('hidden');
    }
    function applyAdminTheme() {
        var mode = localStorage.getItem('zenvix_admin_theme') || 'system';
        var isDark = (mode === 'dark') || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('theme-light', !isDark);
        document.documentElement.classList.toggle('dark', isDark);

        var icon = document.getElementById('admin-theme-icon');
        var label = document.getElementById('admin-theme-label');
        if (icon) {
            var iconName = mode === 'light' ? 'sun' : (mode === 'dark' ? 'moon' : 'monitor');
            icon.setAttribute('data-lucide', iconName);
        }
        if (label) {
            label.textContent = mode.charAt(0).toUpperCase() + mode.slice(1);
        }
        if (window.lucide) lucide.createIcons();
    }
    applyAdminTheme();

    document.getElementById('admin-theme-btn')?.addEventListener('click', (e) => {
        e.stopPropagation();
        document.getElementById('admin-theme-menu')?.classList.toggle('hidden');
    });
    document.addEventListener('click', () => {
        document.getElementById('admin-theme-menu')?.classList.add('hidden');
    });

    // Repeatable rows (features, steps, payment methods...)
    document.addEventListener('click', (ev) => {
        const add = ev.target.closest('[data-add-row]');
        if (add) {
            const list = document.getElementById(add.dataset.addRow);
            const tpl = document.getElementById(add.dataset.addRow + '-tpl');
            const idx = Date.now();
            list.insertAdjacentHTML('beforeend', tpl.innerHTML.replaceAll('__i__', idx));
            lucide.createIcons();
        }
        const del = ev.target.closest('[data-remove-row]');
        if (del) del.closest('[data-row]').remove();
        const up = ev.target.closest('[data-move-up]');
        if (up) { const row = up.closest('[data-row]'); row.previousElementSibling && row.parentNode.insertBefore(row, row.previousElementSibling); }
    });
    // Image previews before upload
    document.querySelectorAll('input[type=file][data-preview]').forEach((input) => input.addEventListener('change', () => {
        const img = document.getElementById(input.dataset.preview);
        if (input.files[0] && img) img.src = URL.createObjectURL(input.files[0]);
    }));
    // Confirm dangerous actions
    document.querySelectorAll('[data-confirm]').forEach((el) => el.addEventListener('click', (ev) => { if (!confirm(el.dataset.confirm)) ev.preventDefault(); }));
</script>
</body>
</html>
    <?php
}

/** A centred card for the sign-in pages. */
function auth_card_open(string $heading, string $sub): void
{
    $logo = e(admin_asset((string)c('branding.admin_logo')));
    ?>
    <div class="min-h-full flex items-center justify-center px-4 py-12">
        <div class="w-full max-w-md">
            <div class="flex justify-center mb-8"><span class="inline-flex items-center rounded-2xl bg-[#0b1020] px-6 py-3 shadow-lg shadow-indigo-900/20 ring-1 ring-white/10"><img src="<?= $logo ?>" alt="Zenvix" class="h-9 w-auto"></span></div>
            <div class="zx-card p-7 sm:p-8 shadow-2xl shadow-violet-900/20">
                <h1 class="font-display text-2xl font-bold text-white"><?= e($heading) ?></h1>
                <p class="mt-1.5 text-sm text-slate-400"><?= $sub ?></p>
    <?php
}

function auth_card_close(): void
{
    ?>
            </div>
            <p class="mt-6 text-center text-xs text-slate-500 flex items-center justify-center gap-1.5"><i data-lucide="shield-check" class="w-3.5 h-3.5"></i> Protected by encrypted credentials &amp; session security</p>
        </div>
    </div>
    <?php
}
