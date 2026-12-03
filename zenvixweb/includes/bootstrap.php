<?php
/**
 * Zenvix website – shared core (no external packages).
 * Storage: see storage.php (MySQL via includes/config.php, or SQLite in data/).
 */
declare(strict_types=1);

if (PHP_VERSION_ID < 80000) {
    http_response_code(500);
    exit('Zenvix website needs PHP 8.0 or newer.');
}

define('ZX_ROOT', dirname(__DIR__));
// Keep data outside the web root when possible: set ZENVIX_DATA_DIR in the server environment.
define('ZX_DATA', rtrim(getenv('ZENVIX_DATA_DIR') ?: ZX_ROOT . '/data', '/\\'));
define('ZX_UPLOADS', ZX_ROOT . '/assets/uploads');

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/storage.php';

/** Times in e-mails and the activity log use the site's timezone (default: India). */
function apply_timezone(): void
{
    try {
        $tz = (string)setting('site.timezone', 'Asia/Kolkata');
        date_default_timezone_set(in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Asia/Kolkata');
    } catch (Throwable) {
        date_default_timezone_set('Asia/Kolkata');
    }
}

// ───────────────────────── secrets ─────────────────────────

/** 32-byte app key: 'app_key' in config.php, else data/secret.key. Used for codes and encrypting the SMTP password. */
function app_key(): string
{
    static $key = null;
    if ($key) return $key;
    $configured = (string)config('app_key', '');
    if (strlen($configured) >= 32) return $key = hash('sha256', $configured, true);
    if (!is_dir(ZX_DATA)) @mkdir(ZX_DATA, 0750, true);
    protect_data_dir();
    $file = ZX_DATA . '/secret.key';
    if (!is_file($file)) {
        file_put_contents($file, base64_encode(random_bytes(32)), LOCK_EX);
        @chmod($file, 0600);
    }
    return $key = base64_decode(trim((string)file_get_contents($file)));
}

function encrypt_secret(string $plain): string
{
    if ($plain === '') return '';
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
}

function decrypt_secret(string $enc): string
{
    if ($enc === '') return '';
    $raw = base64_decode($enc, true);
    if ($raw === false || strlen($raw) < 29) return '';
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? '' : $plain;
}

// ───────────────────────── request helpers ─────────────────────────

function e(mixed $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Escapes text, then allows `code` and **bold** – enough formatting for site copy, no raw HTML. */
function fmt(string $text): string
{
    $s = e($text);
    $s = preg_replace('/`([^`]+)`/', '<code>$1</code>', $s);
    $s = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $s);
    return nl2br($s, false);
}

/** Live demo limits for the Zenvix app, edited in Admin -> Live demos. */
function demo_limits(): array
{
    $d = (array)setting('demo', []) + ['enabled' => true, 'days' => 10, 'max_live' => 2];
    return ['enabled' => (bool)$d['enabled'], 'days' => max(1, (int)$d['days']), 'max_live' => max(1, (int)$d['max_live'])];
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/** Client IP. Proxy headers are only trusted when enabled in settings (e.g. behind Cloudflare). */
function client_ip(): string
{
    if (setting('security.trust_proxy', false)) {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR'] as $h) {
            if (!empty($_SERVER[$h])) {
                $ip = trim(explode(',', $_SERVER[$h])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
            }
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/**
 * Public address of the WEBSITE, e.g. https://zenvix.in. Set 'site_url' in includes/config.php (best when the
 * admin panel runs on its own domain) or "Website address" in Admin -> Email & SMTP. Empty = auto-detect
 * (admin inside the website's /admin folder).
 */
function site_url(): string
{
    $v = trim((string)config('site_url', ''));
    if ($v === '') $v = trim((string)setting('site.base_url', ''));
    return preg_match('#^https?://[^\s]+$#i', $v) ? rtrim($v, '/') : '';
}

/** True when the admin panel is configured to live on a different address than the website folder. */
function admin_is_separate(): bool
{
    return site_url() !== '';
}

/** Public base URL of the site (used in e-mails). */
function base_url(): string
{
    $configured = site_url();
    if ($configured !== '') return $configured;
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (str_ends_with($dir, '/admin')) $dir = substr($dir, 0, -6);
    return (is_https() ? 'https' : 'http') . '://' . $host . $dir;
}

function asset_url(string $path): string
{
    return preg_match('#^https?://#', $path) ? $path : base_url() . '/' . ltrim($path, '/');
}

function audit(string $event, string $email = ''): void
{
    try {
        db()->prepare('INSERT INTO zx_audit(ts, ip, email, event) VALUES(?, ?, ?, ?)')->execute([time(), client_ip(), $email, $event]);
        if (random_int(1, 20) === 1) {
            $cut = db()->query('SELECT id FROM zx_audit ORDER BY id DESC LIMIT 1 OFFSET 2000')->fetchColumn();
            if ($cut) db()->prepare('DELETE FROM zx_audit WHERE id <= ?')->execute([$cut]);
        }
    } catch (Throwable) {
    }
}

// ───────────────────────── rate limiting ─────────────────────────

/** Counts events in a bucket within a window (seconds). */
function hits(string $bucket, int $window): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM zx_hits WHERE bucket = ? AND ts > ?');
    $st->execute([$bucket, time() - $window]);
    return (int)$st->fetchColumn();
}

function hit(string $bucket): void
{
    db()->prepare('INSERT INTO zx_hits(bucket, ts) VALUES(?, ?)')->execute([$bucket, time()]);
    if (random_int(1, 50) === 1) db()->prepare('DELETE FROM zx_hits WHERE ts < ?')->execute([time() - 86400]);
}

function last_hit(string $bucket): int
{
    $st = db()->prepare('SELECT MAX(ts) FROM zx_hits WHERE bucket = ?');
    $st->execute([$bucket]);
    return (int)$st->fetchColumn();
}

// ───────────────────────── uploads ─────────────────────────

/**
 * Stores an uploaded image (PNG, JPG, WebP, GIF, ICO; no SVG – it can carry scripts) under
 * assets/uploads with a random name. Returns the relative path or throws with a readable message.
 */
function store_upload(array $file, int $maxBytes = 2_000_000, bool $allowIco = false): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed.');
    if ($file['size'] > $maxBytes) throw new RuntimeException('File is larger than ' . round($maxBytes / 1e6, 1) . ' MB.');
    if (!is_uploaded_file($file['tmp_name'])) throw new RuntimeException('Invalid upload.');

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
    $types = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if ($allowIco) $types += ['image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico'];
    if (!isset($types[$mime])) throw new RuntimeException('Only PNG, JPG, WebP or GIF images' . ($allowIco ? ' (or ICO)' : '') . ' are allowed.');
    if ($types[$mime] !== 'ico' && @getimagesize($file['tmp_name']) === false) throw new RuntimeException('That file is not a valid image.');

    if (!is_dir(ZX_UPLOADS)) @mkdir(ZX_UPLOADS, 0755, true);
    $name = bin2hex(random_bytes(12)) . '.' . $types[$mime];
    if (!move_uploaded_file($file['tmp_name'], ZX_UPLOADS . '/' . $name)) throw new RuntimeException('Could not save the file.');
    @chmod(ZX_UPLOADS . '/' . $name, 0644);
    return 'assets/uploads/' . $name;
}

/** Deletes a previous upload (only files inside assets/uploads). */
function delete_upload(?string $path): void
{
    if (!$path || !str_starts_with($path, 'assets/uploads/')) return;
    $full = ZX_ROOT . '/' . $path;
    if (is_file($full) && str_starts_with(realpath($full) ?: '', realpath(ZX_UPLOADS) ?: '#')) @unlink($full);
}

/**
 * Stores an uploaded Windows installer (.exe) under assets/uploads/.
 * Allows files up to 250 MB.
 */
function store_installer_upload(array $file, int $maxBytes = 250_000_000): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $errs = [
            UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize in php.ini.',
            UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE directive.',
            UPLOAD_ERR_PARTIAL => 'File upload was only partially completed.',
            UPLOAD_ERR_NO_FILE => 'No installer file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing server temporary directory.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
        ];
        throw new RuntimeException($errs[$file['error']] ?? 'Installer upload failed.');
    }
    if ($file['size'] > $maxBytes) {
        throw new RuntimeException('Installer file is larger than ' . round($maxBytes / 1e6) . ' MB.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Invalid uploaded file.');
    }

    $origName = basename($file['name']);
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if ($ext !== 'exe') {
        throw new RuntimeException('Only Windows installer .exe files are allowed.');
    }

    if (!is_dir(ZX_UPLOADS)) @mkdir(ZX_UPLOADS, 0755, true);
    $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '', $origName);
    if ($safeName === '' || !str_ends_with(strtolower($safeName), '.exe')) {
        $safeName = 'Zenvix-Setup-' . bin2hex(random_bytes(4)) . '.exe';
    }
    $targetPath = ZX_UPLOADS . '/' . $safeName;
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        throw new RuntimeException('Could not save installer to assets/uploads directory.');
    }
    @chmod($targetPath, 0644);
    return 'assets/uploads/' . $safeName;
}

