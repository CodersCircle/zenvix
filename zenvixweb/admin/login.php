<?php
declare(strict_types=1);

require __DIR__ . '/_layout.php';
admin_boot();

if (current_admin()) redirect('index.php');

$error = null;
$email = '';
try {
    $hasAdmin = admin_exists();
} catch (RuntimeException $ex) {
    $hasAdmin = false;
    $error = $ex->getMessage(); // database not configured / unreachable
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hasAdmin) {
    require_csrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $result = attempt_login($email, (string)($_POST['password'] ?? ''));
    if (is_string($result)) {
        $error = $result;
    } else {
        $weak = $_SESSION['weak_password'];
        sign_in($result);
        $_SESSION['weak_password'] = $weak;
        redirect('index.php');
    }
}

layout_head('Sign in');
auth_card_open('Admin sign in', 'Sign in to manage the Zenvix website.');
?>
    <?php if ($error): ?><div class="mt-5 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700 dark:text-red-200"><?= e($error) ?></div><?php endif; ?>
    <?php if (!$hasAdmin && !$error): ?>
        <div class="mt-5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-100">
            No admin account yet. Set <code>admin_email</code> and <code>admin_password</code> in <code>includes/config.php</code>, then reload this page.
        </div>
    <?php endif; ?>
    <form method="post" class="mt-6 space-y-5" autocomplete="on">
        <?= csrf_field() ?>
        <div>
            <label class="zx-label" for="email">E-mail address</label>
            <input class="zx-input" id="email" name="email" type="email" required autofocus maxlength="190" autocomplete="username" value="<?= e($email) ?>" placeholder="you@example.com">
        </div>
        <div>
            <div class="flex items-center justify-between">
                <label class="zx-label" for="password">Password</label>
                <a href="forgot.php" class="text-xs text-violet-300 hover:text-violet-200 mb-1.5">Forgot password?</a>
            </div>
            <div class="relative">
                <input class="zx-input pr-11" id="password" name="password" type="password" required maxlength="200" autocomplete="current-password">
                <button type="button" id="toggle-pw" class="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-white" aria-label="Show password"><i data-lucide="eye" class="w-4 h-4"></i></button>
            </div>
        </div>
        <button class="zx-btn zx-btn-primary w-full !py-3" <?= $hasAdmin ? '' : 'disabled' ?>><i data-lucide="log-in" class="w-4 h-4"></i> Sign in</button>
    </form>
    <script nonce="<?= e(nonce()) ?>">
        document.getElementById('toggle-pw').addEventListener('click', () => {
            const pw = document.getElementById('password');
            pw.type = pw.type === 'password' ? 'text' : 'password';
        });
    </script>
<?php
auth_card_close();
layout_foot();
