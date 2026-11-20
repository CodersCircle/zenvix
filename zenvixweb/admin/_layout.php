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
    return '../' . ltrim($path, '/');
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
            theme: {
                extend: {
                    fontFamily: { sans: ['"Plus Jakarta Sans"', 'sans-serif'], display: ['Outfit', 'sans-serif'] },
                    colors: { ink: { 950: '#070a13', 900: '#0d1222', 800: '#141b31', 700: '#1e2745', 600: '#2a3560' } },
                },
            },
        };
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
    </style>
</head>
<body class="h-full bg-ink-950 text-slate-200 font-sans antialiased zx-glow">
<?php if ($admin):
    $tabs = [
        'overview' => ['Overview', 'layout-dashboard'],
        'content' => ['Website content', 'file-text'],
        'branding' => ['Logos & favicon', 'image'],
        'donation' => ['Donations', 'heart-handshake'],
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
                <img src="<?= $logo ?>" alt="Zenvix" class="h-8 w-auto">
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
                <a href="../" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-slate-400 hover:text-white hover:bg-ink-800"><i data-lucide="external-link" class="w-4 h-4"></i>View website</a>
                <form method="post" action="logout.php"><?= csrf_field() ?>
                    <button class="w-full flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-slate-400 hover:text-red-300 hover:bg-red-500/10"><i data-lucide="log-out" class="w-4 h-4"></i>Sign out</button>
                </form>
            </div>
        </nav>
    </aside>
    <main class="flex-1 min-w-0">
        <header class="flex items-center justify-between gap-4 px-5 sm:px-8 py-5 border-b border-ink-700/60">
            <h1 class="font-display text-xl sm:text-2xl font-bold text-white"><?= e($title) ?></h1>
            <a href="index.php?tab=profile" class="flex items-center gap-3">
                <span class="hidden sm:block text-right">
                    <span class="block text-sm font-semibold text-white"><?= e($admin['name'] ?: 'Admin') ?></span>
                    <span class="block text-xs text-slate-400"><?= e($admin['email']) ?></span>
                </span>
                <?php if ($avatar): ?><img src="<?= $avatar ?>" alt="" class="w-10 h-10 rounded-full object-cover border border-violet-500/40">
                <?php else: ?><span class="w-10 h-10 rounded-full grid place-items-center bg-gradient-to-br from-indigo-500 to-violet-500 font-bold text-white"><?= $initials ?></span><?php endif; ?>
            </a>
        </header>
        <div class="px-5 sm:px-8 py-6 max-w-6xl">
<?php endif;
    foreach (take_flashes() as [$type, $msg]):
        $cls = $type === 'ok' ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-200' : 'border-red-500/30 bg-red-500/10 text-red-200'; ?>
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
            <div class="flex justify-center mb-8"><img src="<?= $logo ?>" alt="Zenvix" class="h-10 w-auto"></div>
            <div class="zx-card p-7 sm:p-8 shadow-2xl shadow-violet-900/20">
                <h1 class="font-display text-2xl font-bold text-white"><?= e($heading) ?></h1>
                <p class="mt-1.5 text-sm text-slate-400"><?= $sub ?></p>
    <?php
}

function auth_card_close(): void
{
    ?>
            </div>
            <p class="mt-6 text-center text-xs text-slate-500 flex items-center justify-center gap-1.5"><i data-lucide="lock" class="w-3.5 h-3.5"></i> Passwordless sign-in · protected by one-time codes</p>
        </div>
    </div>
    <?php
}
