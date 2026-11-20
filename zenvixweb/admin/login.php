<?php
declare(strict_types=1);

require __DIR__ . '/_layout.php';
admin_boot();

if (!admin_exists()) redirect('setup.php');
if (current_admin()) redirect('index.php');

$error = null;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $error = issue_otp($email, 'login', mustBeAdmin: true);
    if ($error === null) {
        $_SESSION['pending'] = ['email' => $email, 'purpose' => 'login'];
        redirect('verify.php');
    }
}

layout_head('Sign in');
auth_card_open('Admin sign in', 'Enter your admin e-mail. We\'ll send you a one-time code.');
?>
    <?php if ($error): ?><div class="mt-5 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-200"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="mt-6 space-y-5" autocomplete="on">
        <?= csrf_field() ?>
        <div>
            <label class="zx-label" for="email">E-mail address</label>
            <input class="zx-input" id="email" name="email" type="email" required autofocus maxlength="190" autocomplete="email" value="<?= e($email) ?>" placeholder="you@example.com">
        </div>
        <button class="zx-btn zx-btn-primary w-full !py-3"><i data-lucide="send" class="w-4 h-4"></i> Send code</button>
    </form>
<?php
auth_card_close();
layout_foot();
