<?php
/** Step 3 of a password reset: choose a new password (only after the e-mailed code was verified). */
declare(strict_types=1);

require __DIR__ . '/_layout.php';
admin_boot();

$reset = $_SESSION['reset_ok'] ?? null;
if (!$reset || $reset['until'] < time()) {
    unset($_SESSION['reset_ok']);
    redirect('forgot.php');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $new = (string)($_POST['password'] ?? '');
    $error = password_problem($new, (string)($_POST['password_confirm'] ?? ''));
    $admin = find_admin($reset['email']);
    if (!$error && $admin) {
        set_password((int)$admin['id'], $new);
        set_setting('security.session_gen', (int)setting('security.session_gen', 1) + 1); // sign out old sessions
        unset($_SESSION['reset_ok']);
        audit('Password reset by e-mail code', $admin['email']);
        sign_in($admin);
        $_SESSION['weak_password'] = false;
        flash('ok', 'Your password was changed. Other sessions were signed out.');
        redirect('index.php');
    }
}

layout_head('New password');
auth_card_open('Choose a new password', 'At least ' . PASSWORD_MIN . ' characters. Avoid common passwords.');
?>
    <?php if ($error): ?><div class="mt-5 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700 dark:text-red-200"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="mt-6 space-y-5">
        <?= csrf_field() ?>
        <div><label class="zx-label">New password</label><input class="zx-input" type="password" name="password" required minlength="<?= PASSWORD_MIN ?>" maxlength="200" autocomplete="new-password" autofocus></div>
        <div><label class="zx-label">Repeat new password</label><input class="zx-input" type="password" name="password_confirm" required maxlength="200" autocomplete="new-password"></div>
        <button class="zx-btn zx-btn-primary w-full !py-3"><i data-lucide="key-round" class="w-4 h-4"></i> Save password</button>
    </form>
<?php
auth_card_close();
layout_foot();
