<?php
/**
 * Admin authentication: e-mail + password.
 *
 * - Passwords are stored only as password_hash() (bcrypt/argon2) and re-hashed when PHP's default improves.
 * - Lockouts: 5 failed sign-ins per account or 10 per IP within 15 minutes.
 * - The same message for "no such admin" and "wrong password", with the same timing (no account discovery).
 * - Forgotten password: a 6-digit code is e-mailed (needs SMTP). Codes are stored only as an HMAC,
 *   expire (default 10 min), are single use and burned after 5 wrong tries; resend after 60 s,
 *   5 per hour per e-mail, 10 per hour per IP.
 * - Sessions: strict cookies, regenerated on login, 30 min idle / 8 h absolute timeout,
 *   bound to the browser, "sign out everywhere" via a session generation counter.
 * - Every form carries a CSRF token.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/mailer.php';

const LOGIN_WINDOW = 900;               // 15 minutes
const LOGIN_FAILS_PER_ACCOUNT = 5;
const LOGIN_FAILS_PER_IP = 10;
const PASSWORD_MIN = 8;
/** Verified against when the e-mail is unknown, so both cases take the same time. */
const DUMMY_HASH = '$2y$12$5PRr98jbVy6ZJ1ULkbgmcuMrSPbVrjshf5wHkaagTROQC3Q7KJVwi';
/** Passwords that get a "change your password" warning. */
const WEAK_PASSWORDS = ['password', 'password1', 'password123', '12345678', '123456789', 'admin123', 'admin@123', 'qwerty123', 'zenvix123', 'welcome1'];

/** Checks e-mail + password. Returns the admin row, or a message to show. */
function attempt_login(string $email, string $password): array|string
{
    $email = strtolower(trim($email));
    $ip = client_ip();
    if (hits('login_fail_ip:' . $ip, LOGIN_WINDOW) >= LOGIN_FAILS_PER_IP) {
        return 'Too many failed sign-ins from your network. Try again in 15 minutes.';
    }
    if (hits('login_fail_acct:' . $email, LOGIN_WINDOW) >= LOGIN_FAILS_PER_ACCOUNT) {
        return 'Too many failed sign-ins for this account. Try again in 15 minutes, or reset your password.';
    }

    $admin = filter_var($email, FILTER_VALIDATE_EMAIL) ? find_admin($email) : null;
    $hash = (string)($admin['password_hash'] ?? '');
    $ok = password_verify($password, $hash !== '' ? $hash : DUMMY_HASH) && $admin && $hash !== '';
    if (!$ok) {
        hit('login_fail_ip:' . $ip);
        hit('login_fail_acct:' . $email);
        audit('Failed sign-in', $email);
        return 'E-mail or password is incorrect.';
    }
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE zx_admins SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
    }
    // A starter/common password is allowed (you may keep it), but the panel keeps warning until it is changed.
    $_SESSION['weak_password'] = in_array(strtolower($password), WEAK_PASSWORDS, true) || strlen($password) < PASSWORD_MIN;
    return $admin;
}

/** Null when the new password is acceptable, otherwise the reason. */
function password_problem(string $new, string $confirm): ?string
{
    if ($new !== $confirm) return 'The two passwords don\'t match.';
    if (strlen($new) < PASSWORD_MIN) return 'Use at least ' . PASSWORD_MIN . ' characters.';
    if (strlen($new) > 200) return 'That password is too long.';
    if (in_array(strtolower($new), WEAK_PASSWORDS, true)) return 'That password is too common. Choose something harder to guess.';
    return null;
}

function set_password(int $adminId, string $new): void
{
    db()->prepare('UPDATE zx_admins SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $adminId]);
}

function smtp_ready(): bool
{
    return SmtpMailer::fromSettings()->isConfigured();
}

const OTP_RESEND_SECONDS = 60;
const OTP_MAX_ATTEMPTS = 5;
const OTP_MAX_PER_EMAIL_HOUR = 5;
const OTP_MAX_PER_IP_HOUR = 10;
const FAILS_MAX_PER_IP_HOUR = 20;
const SESSION_IDLE = 1800;
const SESSION_ABSOLUTE = 28800;

function otp_minutes(): int
{
    return max(3, min(30, (int)setting('security.otp_minutes', 10)));
}

// ───────────────────────── session & headers ─────────────────────────

function admin_boot(): void
{
    apply_timezone();
    $nonce = base64_encode(random_bytes(16));
    $GLOBALS['csp_nonce'] = $nonce;
    $siteOrigin = '';
    if (site_url() !== '' && ($u = parse_url(site_url())) && !empty($u['host'])) {
        $siteOrigin = ' ' . $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
    }
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$nonce' https://cdn.tailwindcss.com https://unpkg.com; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; "
        . "img-src 'self' data: blob:" . $siteOrigin . "; connect-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'; object-src 'none'");
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cache-Control: no-store, max-age=0');
    if (is_https()) header('Strict-Transport-Security: max-age=31536000');

    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name(is_https() ? '__Host-zvx_admin' : 'zvx_admin');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Strict']);
        session_start();
    }
}

function nonce(): string
{
    return $GLOBALS['csp_nonce'] ?? '';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Rejects any POST without a valid CSRF token. */
function require_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST'
        && !hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['_csrf'] ?? ''))) {
        http_response_code(400);
        exit('Your session expired. Please go back and reload the page.');
    }
}

function fingerprint(): string
{
    return hash('sha256', ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . app_key());
}

/** The signed-in admin, or null. Enforces idle/absolute timeouts and "sign out everywhere". */
function current_admin(): ?array
{
    $s = $_SESSION['admin'] ?? null;
    if (!$s) return null;
    $now = time();
    if ($now - $s['last'] > SESSION_IDLE || $now - $s['since'] > SESSION_ABSOLUTE
        || !hash_equals($s['fp'], fingerprint()) || $s['gen'] !== (int)setting('security.session_gen', 1)) {
        unset($_SESSION['admin']);
        return null;
    }
    $st = db()->prepare('SELECT * FROM zx_admins WHERE id = ?');
    $st->execute([$s['id']]);
    $admin = $st->fetch() ?: null;
    if (!$admin) {
        unset($_SESSION['admin']);
        return null;
    }
    $_SESSION['admin']['last'] = $now;
    return $admin;
}

function require_admin(): array
{
    $admin = current_admin();
    if (!$admin) {
        header('Location: login.php');
        exit;
    }
    return $admin;
}

function sign_in(array $admin): void
{
    session_regenerate_id(true);
    $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
    $_SESSION['admin'] = ['id' => (int)$admin['id'], 'since' => time(), 'last' => time(),
        'fp' => fingerprint(), 'gen' => (int)setting('security.session_gen', 1)];
    db()->prepare('UPDATE zx_admins SET last_login = ? WHERE id = ?')->execute([time(), $admin['id']]);
    audit('Signed in', $admin['email']);
}

function sign_out(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']);
    }
    session_destroy();
}

function admin_exists(): bool
{
    return (int)db()->query('SELECT COUNT(*) FROM zx_admins')->fetchColumn() > 0;
}

function find_admin(string $email): ?array
{
    $st = db()->prepare('SELECT * FROM zx_admins WHERE email = ?');
    $st->execute([strtolower(trim($email))]);
    return $st->fetch() ?: null;
}

// ───────────────────────── OTP ─────────────────────────

function otp_hash(string $email, string $purpose, string $code): string
{
    return hash_hmac('sha256', strtolower($email) . '|' . $purpose . '|' . $code, app_key());
}

/** Seconds until another code may be sent to this e-mail (0 = now). */
function otp_cooldown(string $email): int
{
    $last = last_hit('otp_email:' . strtolower($email));
    return max(0, $last + OTP_RESEND_SECONDS - time());
}

/**
 * Creates and e-mails a code. Returns null on success, or a message for the user.
 * When $mustBeAdmin is true and the e-mail is not an admin, nothing is sent but success is reported.
 */
function issue_otp(string $email, string $purpose, bool $mustBeAdmin, string $payload = ''): ?string
{
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) return 'Enter a valid e-mail address.';
    $ip = client_ip();

    if (hits('fail_ip:' . $ip, 3600) >= FAILS_MAX_PER_IP_HOUR) return 'Too many failed attempts from your network. Try again in an hour.';
    if (hits('otp_ip:' . $ip, 3600) >= OTP_MAX_PER_IP_HOUR) return 'Too many codes requested from your network. Try again later.';
    if (($wait = otp_cooldown($email)) > 0) return "Please wait {$wait} seconds before requesting another code.";
    if (hits('otp_email:' . $email, 3600) >= OTP_MAX_PER_EMAIL_HOUR) return 'Too many codes requested for this address. Try again in an hour.';

    hit('otp_ip:' . $ip);
    hit('otp_email:' . $email);

    if ($mustBeAdmin && !find_admin($email)) {
        audit('Code requested for unknown e-mail', $email);
        usleep(random_int(300_000, 900_000)); // same timing as a real send
        return null;
    }

    // Only the newest code for an address/purpose is valid.
    db()->prepare('UPDATE zx_otps SET used = 1 WHERE email = ? AND purpose = ? AND used = 0')->execute([$email, $purpose]);
    $code = str_pad((string)random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
    db()->prepare('INSERT INTO zx_otps(email, purpose, code_hash, payload, created_at, expires_at, ip) VALUES(?, ?, ?, ?, ?, ?, ?)')
        ->execute([$email, $purpose, otp_hash($email, $purpose, $code), $payload, time(), time() + otp_minutes() * 60, $ip]);

    try {
        send_otp_email($email, $code, $purpose, otp_minutes());
        audit('Verification code sent (' . $purpose . ')', $email);
        return null;
    } catch (Throwable $ex) {
        error_log('Zenvix OTP mail: ' . $ex->getMessage());
        audit('Sending code failed: ' . $ex->getMessage(), $email);
        // On the public sign-in page a failure must look like success: an error here would reveal
        // that the address is an admin (and leak SMTP details). The reason is in the activity log.
        if ($mustBeAdmin) return null;
        return 'The code could not be e-mailed. Check the SMTP settings. (' . $ex->getMessage() . ')';
    }
}

/**
 * Checks a code. Returns the OTP row on success (and burns it), or a message string.
 */
function verify_otp(string $email, string $purpose, string $code): array|string
{
    $email = strtolower(trim($email));
    $ip = client_ip();
    if (hits('fail_ip:' . $ip, 3600) >= FAILS_MAX_PER_IP_HOUR) return 'Too many failed attempts from your network. Try again in an hour.';

    $code = preg_replace('/\D/', '', $code);
    $st = db()->prepare('SELECT * FROM zx_otps WHERE email = ? AND purpose = ? AND used = 0 ORDER BY id DESC LIMIT 1');
    $st->execute([$email, $purpose]);
    $otp = $st->fetch();

    $fail = function (string $msg) use ($ip, $email, $otp): string {
        hit('fail_ip:' . $ip);
        if ($otp) {
            db()->prepare('UPDATE zx_otps SET attempts = attempts + 1, used = CASE WHEN attempts + 1 >= ? THEN 1 ELSE used END WHERE id = ?')
                ->execute([OTP_MAX_ATTEMPTS, $otp['id']]);
        }
        audit('Wrong or expired code', $email);
        return $msg;
    };

    if (!$otp || strlen($code) !== 6) return $fail('That code is not valid. Check the e-mail or request a new code.');
    if ($otp['expires_at'] < time()) return $fail('That code has expired. Request a new one.');
    if ($otp['attempts'] >= OTP_MAX_ATTEMPTS) return $fail('Too many wrong attempts. Request a new code.');
    if (!hash_equals($otp['code_hash'], otp_hash($email, $purpose, $code))) {
        $left = OTP_MAX_ATTEMPTS - $otp['attempts'] - 1;
        return $fail($left > 0 ? "Wrong code. {$left} attempt(s) left." : 'Wrong code. Request a new one.');
    }

    db()->prepare('UPDATE zx_otps SET used = 1 WHERE id = ?')->execute([$otp['id']]);
    return $otp;
}
