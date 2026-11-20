<?php
/**
 * First-time setup. Protected by a one-time setup key written to data/setup-key.txt on the server,
 * so only someone with access to the hosting files can create the first admin.
 * The admin e-mail is confirmed with a code before it is saved, which also proves SMTP works.
 */
declare(strict_types=1);

require __DIR__ . '/_layout.php';
admin_boot();

if (admin_exists()) redirect('login.php');

$keyFile = ZX_DATA . '/setup-key.txt';
db();
if (!is_file($keyFile)) {
    file_put_contents($keyFile, strtoupper(bin2hex(random_bytes(10))) . "\n", LOCK_EX);
    @chmod($keyFile, 0600);
}
$setupKey = trim((string)file_get_contents($keyFile));

$error = null;
$smtp = setting('smtp', []) + ['host' => '', 'port' => 587, 'encryption' => 'tls', 'username' => '', 'from_email' => '', 'from_name' => 'Zenvix'];
$form = ['name' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $form = ['name' => trim((string)($_POST['name'] ?? '')), 'email' => strtolower(trim((string)($_POST['email'] ?? '')))];
    $ip = client_ip();
    if (hits('setup_fail:' . $ip, 3600) >= 10) {
        $error = 'Too many wrong setup keys. Try again in an hour.';
    } elseif (!hash_equals($setupKey, strtoupper(trim((string)($_POST['setup_key'] ?? ''))))) {
        hit('setup_fail:' . $ip);
        audit('Wrong setup key');
        $error = 'The setup key is not correct.';
    } else {
        $smtp = [
            'host' => trim((string)($_POST['smtp_host'] ?? '')),
            'port' => (int)($_POST['smtp_port'] ?? 587),
            'encryption' => in_array($_POST['smtp_encryption'] ?? '', ['ssl', 'tls', 'none'], true) ? $_POST['smtp_encryption'] : 'tls',
            'username' => trim((string)($_POST['smtp_username'] ?? '')),
            'password' => encrypt_secret((string)($_POST['smtp_password'] ?? '')),
            'from_email' => trim((string)($_POST['smtp_from_email'] ?? '')),
            'from_name' => trim((string)($_POST['smtp_from_name'] ?? '')) ?: 'Zenvix',
        ];
        set_setting('smtp', $smtp);
        $error = issue_otp($form['email'], 'setup', mustBeAdmin: false, payload: json_encode(['name' => $form['name']]));
        if ($error === null) {
            $_SESSION['pending'] = ['email' => $form['email'], 'purpose' => 'setup', 'payload' => json_encode(['name' => $form['name']])];
            redirect('verify.php');
        }
    }
}

$relKey = str_replace('\\', '/', str_starts_with($keyFile, ZX_ROOT) ? substr($keyFile, strlen(ZX_ROOT) + 1) : $keyFile);
layout_head('Set up');
auth_card_open('Set up the admin panel', 'One time only. You need the setup key from <code class="text-violet-300">' . e($relKey) . '</code> on your server (File Manager / FTP).');
?>
    <?php if ($error): ?><div class="mt-5 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-200"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="mt-6 space-y-5">
        <?= csrf_field() ?>
        <div>
            <label class="zx-label">Setup key</label>
            <input class="zx-input font-mono uppercase" name="setup_key" required autocomplete="off" placeholder="From data/setup-key.txt">
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div><label class="zx-label">Your name</label><input class="zx-input" name="name" maxlength="80" value="<?= e($form['name']) ?>"></div>
            <div><label class="zx-label">Admin e-mail</label><input class="zx-input" type="email" name="email" required maxlength="190" value="<?= e($form['email']) ?>"></div>
        </div>
        <div class="pt-2 border-t border-ink-700">
            <p class="text-sm font-semibold text-white mt-4">E-mail sending (SMTP)</p>
            <p class="text-xs text-slate-400 mb-4">Used to send sign-in codes. Gmail: smtp.gmail.com · 587 · TLS with an App Password. You can change this later.</p>
            <div class="grid sm:grid-cols-3 gap-4">
                <div class="sm:col-span-2"><label class="zx-label">SMTP host</label><input class="zx-input" name="smtp_host" required value="<?= e($smtp['host']) ?>" placeholder="smtp.example.com"></div>
                <div><label class="zx-label">Port</label><input class="zx-input" name="smtp_port" type="number" required value="<?= e($smtp['port']) ?>"></div>
                <div><label class="zx-label">Encryption</label>
                    <select class="zx-input" name="smtp_encryption">
                        <?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'None (local only)'] as $v => $l): ?>
                            <option value="<?= $v ?>" <?= $smtp['encryption'] === $v ? 'selected' : '' ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div><label class="zx-label">Username</label><input class="zx-input" name="smtp_username" value="<?= e($smtp['username']) ?>" autocomplete="off"></div>
                <div><label class="zx-label">Password</label><input class="zx-input" name="smtp_password" type="password" autocomplete="new-password"></div>
                <div class="sm:col-span-2"><label class="zx-label">From e-mail</label><input class="zx-input" type="email" name="smtp_from_email" required value="<?= e($smtp['from_email']) ?>"></div>
                <div><label class="zx-label">From name</label><input class="zx-input" name="smtp_from_name" value="<?= e($smtp['from_name']) ?>"></div>
            </div>
        </div>
        <button class="zx-btn zx-btn-primary w-full !py-3"><i data-lucide="send" class="w-4 h-4"></i> Send verification code</button>
    </form>
<?php
auth_card_close();
layout_foot();
