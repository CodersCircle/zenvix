<?php
/**
 * Database: MySQL when includes/config.php says so (recommended), otherwise SQLite in data/.
 * Tables are prefixed with zx_ so they can share an existing database.
 */
declare(strict_types=1);

/** includes/config.php (copy of config.sample.php). Missing file = SQLite in data/. */
function config(?string $key = null, mixed $default = null): mixed
{
    static $cfg = null;
    if ($cfg === null) {
        $file = __DIR__ . '/config.php';
        $cfg = is_file($file) ? (array)require $file : [];
    }
    return $key === null ? $cfg : ($cfg[$key] ?? $default);
}

function db_driver(): string
{
    return config('db_driver', 'sqlite') === 'mysql' ? 'mysql' : 'sqlite';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    try {
        if (db_driver() === 'mysql') {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                (string)config('db_host', '127.0.0.1'), (int)config('db_port', 3306), (string)config('db_name', ''));
            $pdo = new PDO($dsn, (string)config('db_user', ''), (string)config('db_pass', ''), $opts);
            create_schema_mysql($pdo);
        } else {
            if (!is_dir(ZX_DATA)) @mkdir(ZX_DATA, 0750, true);
            protect_data_dir();
            $pdo = new PDO('sqlite:' . ZX_DATA . '/zenvix.sqlite', null, null, $opts);
            $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 4000;');
            create_schema_sqlite($pdo);
        }
    } catch (PDOException $ex) {
        $pdo = null;
        error_log('Zenvix database: ' . $ex->getMessage());
        throw new RuntimeException('Database connection failed. Check includes/config.php (host, database name, user and password).');
    }
    seed_admin($pdo);
    return $pdo;
}

function create_schema_mysql(PDO $pdo): void
{
    $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    foreach ([
        "CREATE TABLE IF NOT EXISTS zx_settings (name VARCHAR(120) NOT NULL PRIMARY KEY, value MEDIUMTEXT NOT NULL) $t",
        "CREATE TABLE IF NOT EXISTS zx_admins (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(190) NOT NULL UNIQUE,
            name VARCHAR(120) NOT NULL DEFAULT '',
            avatar VARCHAR(255) NOT NULL DEFAULT '',
            password_hash VARCHAR(255) NOT NULL DEFAULT '',
            created_at INT UNSIGNED NOT NULL,
            last_login INT UNSIGNED NULL) $t",
        "CREATE TABLE IF NOT EXISTS zx_otps (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(190) NOT NULL,
            purpose VARCHAR(30) NOT NULL,
            code_hash CHAR(64) NOT NULL,
            payload TEXT NULL,
            created_at INT UNSIGNED NOT NULL,
            expires_at INT UNSIGNED NOT NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            used TINYINT(1) NOT NULL DEFAULT 0,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            KEY otps_email (email, purpose)) $t",
        "CREATE TABLE IF NOT EXISTS zx_hits (bucket VARCHAR(190) NOT NULL, ts INT UNSIGNED NOT NULL, KEY hits_bucket (bucket, ts)) $t",
        "CREATE TABLE IF NOT EXISTS zx_audit (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ts INT UNSIGNED NOT NULL,
            ip VARCHAR(45) NOT NULL,
            email VARCHAR(190) NOT NULL DEFAULT '',
            event VARCHAR(500) NOT NULL) $t",
        "CREATE TABLE IF NOT EXISTS zx_demos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(60) NOT NULL UNIQUE,
            install CHAR(32) NOT NULL,
            project VARCHAR(40) NOT NULL,
            url VARCHAR(255) NOT NULL,
            created_at INT UNSIGNED NOT NULL,
            updated_at INT UNSIGNED NOT NULL,
            live TINYINT(1) NOT NULL DEFAULT 1,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            UNIQUE KEY demos_project (install, project)) $t",
    ] as $sql) {
        $pdo->exec($sql);
    }
}

function create_schema_sqlite(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS zx_settings (name TEXT PRIMARY KEY, value TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS zx_admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL UNIQUE COLLATE NOCASE,
            name TEXT NOT NULL DEFAULT '',
            avatar TEXT NOT NULL DEFAULT '',
            password_hash TEXT NOT NULL DEFAULT '',
            created_at INTEGER NOT NULL,
            last_login INTEGER);
        CREATE TABLE IF NOT EXISTS zx_otps (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL COLLATE NOCASE,
            purpose TEXT NOT NULL,
            code_hash TEXT NOT NULL,
            payload TEXT,
            created_at INTEGER NOT NULL,
            expires_at INTEGER NOT NULL,
            attempts INTEGER NOT NULL DEFAULT 0,
            used INTEGER NOT NULL DEFAULT 0,
            ip TEXT NOT NULL DEFAULT '');
        CREATE INDEX IF NOT EXISTS otps_email ON zx_otps(email, purpose);
        CREATE TABLE IF NOT EXISTS zx_hits (bucket TEXT NOT NULL, ts INTEGER NOT NULL);
        CREATE INDEX IF NOT EXISTS hits_bucket ON zx_hits(bucket, ts);
        CREATE TABLE IF NOT EXISTS zx_audit (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ts INTEGER NOT NULL,
            ip TEXT NOT NULL,
            email TEXT NOT NULL DEFAULT '',
            event TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS zx_demos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT NOT NULL UNIQUE,
            install TEXT NOT NULL,
            project TEXT NOT NULL,
            url TEXT NOT NULL,
            created_at INTEGER NOT NULL,
            updated_at INTEGER NOT NULL,
            live INTEGER NOT NULL DEFAULT 1,
            ip TEXT NOT NULL DEFAULT '',
            UNIQUE(install, project));
    ");
}

/**
 * Creates the first admin from config ('admin_email' / 'admin_password') when no admin exists yet.
 * Only a password hash is stored; after that the config values are not used.
 */
function seed_admin(PDO $pdo): void
{
    $email = strtolower(trim((string)config('admin_email', '')));
    $pass = (string)config('admin_password', '');
    if ($pass === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return;
    if ((int)$pdo->query('SELECT COUNT(*) FROM zx_admins')->fetchColumn() > 0) return;
    $pdo->prepare('INSERT INTO zx_admins(email, name, password_hash, created_at) VALUES(?, ?, ?, ?)')
        ->execute([$email, 'Admin', password_hash($pass, PASSWORD_DEFAULT), time()]);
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
    $st = db()->prepare('SELECT value FROM zx_settings WHERE name = ?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $cache[$key] = ($v === false ? $default : json_decode((string)$v, true));
}

function set_setting(string $key, mixed $value): void
{
    $sql = db_driver() === 'mysql'
        ? 'INSERT INTO zx_settings(name, value) VALUES(?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)'
        : 'INSERT INTO zx_settings(name, value) VALUES(?, ?) ON CONFLICT(name) DO UPDATE SET value = excluded.value';
    db()->prepare($sql)->execute([$key, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    $GLOBALS['__zx_settings'][$key] = $value;
}
