<?php
/**
 * Zenvix website – shared core (no external packages).
 * Storage: SQLite in data/ (blocked from the web), settings stored as JSON values.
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

// ───────────────────────── storage ─────────────────────────

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(ZX_DATA)) {
        @mkdir(ZX_DATA, 0750, true);
    }
    protect_data_dir();
    $pdo = new PDO('sqlite:' . ZX_DATA . '/zenvix.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 4000;');
    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL UNIQUE COLLATE NOCASE,
            name TEXT NOT NULL DEFAULT '',
            avatar TEXT NOT NULL DEFAULT '',
            created_at INTEGER NOT NULL,
            last_login INTEGER
        );
        CREATE TABLE IF NOT EXISTS otps (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL COLLATE NOCASE,
            purpose TEXT NOT NULL,
            code_hash TEXT NOT NULL,
            payload TEXT NOT NULL DEFAULT '',
            created_at INTEGER NOT NULL,
            expires_at INTEGER NOT NULL,
            attempts INTEGER NOT NULL DEFAULT 0,
            used INTEGER NOT NULL DEFAULT 0,
            ip TEXT NOT NULL DEFAULT ''
        );
        CREATE INDEX IF NOT EXISTS otps_email ON otps(email, purpose);
        CREATE TABLE IF NOT EXISTS hits (bucket TEXT NOT NULL, ts INTEGER NOT NULL);
        CREATE INDEX IF NOT EXISTS hits_bucket ON hits(bucket, ts);
        CREATE TABLE IF NOT EXISTS audit (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ts INTEGER NOT NULL,
            ip TEXT NOT NULL,
            email TEXT NOT NULL DEFAULT '',
            event TEXT NOT NULL
        );
    SQL);
    return $pdo;
}

/** data/ must never be served: deny files for Apache/LiteSpeed (Nginx: see ADMIN.md). */
function protect_data_dir(): void
{
    $ht = ZX_DATA . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
        @file_put_contents(ZX_DATA . '/index.html', '');
    }
}

function setting(string $key, mixed $default = null): mixed
{
    $cache = &$GLOBALS['__zx_settings'];
    $cache ??= [];
    if (array_key_exists($key, $cache)) return $cache[$key];
    $st = db()->prepare('SELECT value FROM settings WHERE key = ?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $cache[$key] = ($v === false ? $default : json_decode((string)$v, true));
}

function set_setting(string $key, mixed $value): void
{
    db()->prepare('INSERT INTO settings(key, value) VALUES(?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value')
        ->execute([$key, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    $GLOBALS['__zx_settings'][$key] = $value;
}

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

/** 32-byte key in data/secret.key, used for OTP hashing and encrypting the SMTP password. */
function app_key(): string
{
    static $key = null;
    if ($key) return $key;
    db();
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

/** Public base URL of the site (used in e-mails). Configurable in Email settings. */
function base_url(): string
{
    $configured = trim((string)setting('site.base_url', ''));
    if ($configured !== '') return rtrim($configured, '/');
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
        db()->prepare('INSERT INTO audit(ts, ip, email, event) VALUES(?, ?, ?, ?)')->execute([time(), client_ip(), $email, $event]);
        db()->exec('DELETE FROM audit WHERE id NOT IN (SELECT id FROM audit ORDER BY id DESC LIMIT 2000)');
    } catch (Throwable) {
    }
}

// ───────────────────────── rate limiting ─────────────────────────

/** Counts events in a bucket within a window (seconds). */
function hits(string $bucket, int $window): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM hits WHERE bucket = ? AND ts > ?');
    $st->execute([$bucket, time() - $window]);
    return (int)$st->fetchColumn();
}

function hit(string $bucket): void
{
    db()->prepare('INSERT INTO hits(bucket, ts) VALUES(?, ?)')->execute([$bucket, time()]);
    if (random_int(1, 50) === 1) db()->prepare('DELETE FROM hits WHERE ts < ?')->execute([time() - 86400]);
}

function last_hit(string $bucket): int
{
    $st = db()->prepare('SELECT MAX(ts) FROM hits WHERE bucket = ?');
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
