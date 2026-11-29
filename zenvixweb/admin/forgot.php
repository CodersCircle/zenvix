<?php
/** Forgotten password: e-mail a reset code (needs SMTP from Admin → Email & SMTP). */
declare(strict_types=1);

require __DIR__ . '/_layout.php';
admin_boot();

if (current_admin()) redirect('index.php');

$error = null;
$email = '';
$smtp = smtp_ready();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $smtp) {
    require_csrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $error = issue_otp($email, 'reset', mustBeAdmin: true);
    if ($error === null) {
        $_SESSION['pending'] = ['email' => $email, 'purpose' => 'reset'];
        redirect('verify.php');
    }
}

layout_head('Reset password');
auth_card_open('Reset your password', 'Enter your admin e-mail. If it is registered, we\'ll send a 6-digit reset code.');
?>
    <?php if (!$smtp): ?>
        <div class="mt-5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-100">
            Password reset by e-mail needs SMTP, which isn't set up yet. Ask another admin to set it up in <strong>Email &amp; SMTP</strong>,
            or reset the password in your database (see ADMIN.md).
        </div>
    <?php endif; ?>
    <?php if ($error): ?><div class="mt-5 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700 dark:text-red-200"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="mt-6 space-y-5">
        <?= csrf_field() ?>
        <div>
            <label class="zx-label" for="email">E-mail address</label>
            <input class="zx-input" id="email" name="email" type="email" required autofocus maxlength="190" value="<?= e($email) ?>" <?= $smtp ? '' : 'disabled' ?>>
        </div>
        <button class="zx-btn zx-btn-primary w-full !py-3" <?= $smtp ? '' : 'disabled' ?>><i data-lucide="send" class="w-4 h-4"></i> Send reset code</button>
    </form>
    <p class="mt-5 text-sm"><a href="login.php" class="text-slate-400 hover:text-white">← Back to sign in</a></p>
<?php
auth_card_close();
layout_foot();
