<?php
/**
 * Step 2 of a password reset: enter the 6-digit code that was e-mailed (see forgot.php).
 * The code itself is never stored in plain text.
 */
declare(strict_types=1);

require __DIR__ . '/_layout.php';
admin_boot();

$pending = $_SESSION['pending'] ?? null;
if (!$pending || empty($pending['email']) || ($pending['purpose'] ?? '') !== 'reset') redirect('login.php');
$email = $pending['email'];
$purpose = 'reset';
$admin = null;

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (($_POST['action'] ?? '') === 'resend') {
        $error = issue_otp($email, $purpose, mustBeAdmin: true);
        if ($error === null) {
            flash('ok', 'If the address is registered, a new code is on its way.');
            redirect('verify.php');
        }
    } else {
        $result = verify_otp($email, $purpose, (string)($_POST['code'] ?? ''));
        if (is_string($result)) {
            $error = $result;
        } else {
            unset($_SESSION['pending']);
            session_regenerate_id(true);
            $_SESSION['reset_ok'] = ['email' => $email, 'until' => time() + 600]; // 10 min to choose a password
            redirect('reset.php');
        }
    }
}

// Mask the address: ad****@example.com
[$local, $domain] = explode('@', $email) + [1 => ''];
$masked = substr($local, 0, 2) . str_repeat('•', max(2, strlen($local) - 2)) . '@' . $domain;
$cooldown = otp_cooldown($email);
$headline = 'Check your e-mail';
$back = 'forgot.php';

layout_head('Verify code');
auth_card_open($headline, 'If <strong class="text-slate-200">' . e($masked) . '</strong> is registered, a 6-digit code was sent to it. It expires in ' . otp_minutes() . ' minutes.');
?>
    <?php if ($error): ?><div class="mt-5 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700 dark:text-red-200"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="mt-6 space-y-5" id="verify-form">
        <?= csrf_field() ?>
        <div>
            <label class="zx-label" for="code">Verification code</label>
            <input class="zx-input text-center font-mono text-2xl tracking-[0.6em] !py-3" id="code" name="code" required autofocus
                   inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" placeholder="••••••">
        </div>
        <button class="zx-btn zx-btn-primary w-full !py-3"><i data-lucide="shield-check" class="w-4 h-4"></i> Verify code</button>
    </form>
    <p class="mt-4 text-xs text-slate-500">Didn't get it? Check spam/promotions. If no code ever arrives, the site's SMTP settings need attention (an admin can see the reason in Security → Activity log).</p>
    <div class="mt-5 flex items-center justify-between text-sm">
        <a href="<?= e($back) ?>" class="text-slate-400 hover:text-white">← Use another e-mail</a>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="resend">
            <button id="resend" class="text-violet-300 hover:text-violet-200 disabled:text-slate-500 disabled:cursor-not-allowed" <?= $cooldown > 0 ? 'disabled' : '' ?>
                    data-wait="<?= $cooldown ?>">Resend code<?= $cooldown > 0 ? " in {$cooldown}s" : '' ?></button>
        </form>
    </div>
    <script nonce="<?= e(nonce()) ?>">
        // Resend countdown + auto-submit once 6 digits are typed or pasted.
        (() => {
            const btn = document.getElementById('resend');
            let wait = parseInt(btn.dataset.wait, 10) || 0;
            const tick = () => {
                if (wait <= 0) { btn.disabled = false; btn.textContent = 'Resend code'; return; }
                btn.textContent = `Resend code in ${wait}s`; wait--; setTimeout(tick, 1000);
            };
            tick();
            const code = document.getElementById('code');
            code.addEventListener('input', () => {
                code.value = code.value.replace(/\D/g, '').slice(0, 6);
                if (code.value.length === 6) document.getElementById('verify-form').requestSubmit();
            });
        })();
    </script>
<?php
auth_card_close();
layout_foot();
