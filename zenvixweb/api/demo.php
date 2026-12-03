<?php
/**
 * Live demos for the Zenvix app.
 *   GET  ?action=limits      limits set in Admin -> Live demos
 *   POST {action: publish}   registers a tunnel under the project's name and applies the limits
 *   POST {action: release}   marks a demo as stopped
 *   GET  ?d=<name>           (also /demo/<name>) sends a visitor to the running demo
 */
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

function reply(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

function offline(string $message): never
{
    http_response_code(404);
    header('Cache-Control: no-store');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="robots" content="noindex">'
        . '<title>Zenvix live demo</title><body style="font-family:Segoe UI,sans-serif;max-width:520px;margin:80px auto;padding:0 20px;text-align:center">'
        . '<h2>Demo not available</h2><p>' . e($message) . '</p>';
    exit;
}

$limits = demo_limits();
$period = $limits['days'] * 86400;

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (($_GET['action'] ?? '') === 'limits') {
        reply(['enabled' => $limits['enabled'], 'days' => $limits['days'], 'maxLive' => $limits['max_live']]);
    }
    $slug = (string)($_GET['d'] ?? '');
    if (!preg_match('/^[a-z0-9-]{1,60}$/', $slug)) offline('This link is not valid.');
    $st = db()->prepare('SELECT * FROM zx_demos WHERE slug = ?');
    $st->execute([$slug]);
    $demo = $st->fetch();
    if (!$limits['enabled'] || !$demo) offline('This demo does not exist.');
    if ((int)$demo['created_at'] + $period <= time()) offline('This demo period has ended.');
    if (!(int)$demo['live']) offline('The developer has stopped this demo.');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    header('Location: ' . $demo['url'], true, 302);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(['ok' => false, 'message' => 'Method not allowed'], 405);

$in = json_decode((string)file_get_contents('php://input', false, null, 0, 4096), true);
$install = (string)($in['install'] ?? '');
$project = (string)($in['project'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $install) || !preg_match('/^[A-Za-z0-9-]{1,40}$/', $project)) {
    reply(['ok' => false, 'message' => 'Bad request'], 400);
}

$bucket = 'demo:' . client_ip();
if (hits($bucket, 3600) >= 120) reply(['ok' => false, 'message' => 'Too many requests. Try again later.'], 429);
hit($bucket);

$find = db()->prepare('SELECT * FROM zx_demos WHERE install = ? AND project = ?');
$find->execute([$install, $project]);
$demo = $find->fetch();

if (($in['action'] ?? '') === 'release') {
    if ($demo) db()->prepare('UPDATE zx_demos SET live = 0, updated_at = ? WHERE id = ?')->execute([time(), $demo['id']]);
    reply(['ok' => true]);
}
if (($in['action'] ?? '') !== 'publish') reply(['ok' => false, 'message' => 'Unknown action'], 400);

// Only Cloudflare quick tunnels: this must never become a redirect to arbitrary sites.
$url = (string)($in['url'] ?? '');
if (!preg_match('#^https://[a-z0-9-]+\.trycloudflare\.com$#', $url)) reply(['ok' => false, 'message' => 'Unsupported demo address.'], 400);
if (!$limits['enabled']) reply(['ok' => false, 'message' => 'Live demos are switched off at the moment.']);
if ($demo && (int)$demo['created_at'] + $period <= time()) {
    reply(['ok' => false, 'message' => 'The ' . $limits['days'] . '-day live demo for this project has ended.']);
}

// A PC that was switched off cannot say "stopped", so only recent demos count as live.
$count = db()->prepare('SELECT COUNT(*) FROM zx_demos WHERE install = ? AND project <> ? AND live = 1 AND updated_at > ?');
$count->execute([$install, $project, time() - 43200]);
if ((int)$count->fetchColumn() >= $limits['max_live']) {
    reply(['ok' => false, 'message' => 'You can have ' . $limits['max_live'] . ' live demo(s) at a time. Stop one first.']);
}

if ($demo) {
    $slug = $demo['slug'];
    $created = (int)$demo['created_at'];
    db()->prepare('UPDATE zx_demos SET url = ?, live = 1, updated_at = ?, ip = ? WHERE id = ?')->execute([$url, time(), client_ip(), $demo['id']]);
} else {
    $name = (string)($in['name'] ?? '');
    if (!preg_match('/^[a-z0-9-]{1,40}$/', $name)) $name = 'project';
    $taken = db()->prepare('SELECT 1 FROM zx_demos WHERE slug = ?');
    $slug = $name;
    for ($n = 2; ; $n++) {
        $taken->execute([$slug]);
        if (!$taken->fetchColumn()) break;
        $slug = $n < 50 ? "$name-$n" : $name . '-' . bin2hex(random_bytes(3));
    }
    $created = time();
    db()->prepare('INSERT INTO zx_demos(slug, install, project, url, created_at, updated_at, live, ip) VALUES(?, ?, ?, ?, ?, ?, 1, ?)')
        ->execute([$slug, $install, $project, $url, $created, $created, client_ip()]);
}

reply(['ok' => true, 'link' => base_url_of_api() . '/demo/' . $slug, 'expiresAt' => $created + $period]);

/** The website's address, also when this script is reached through /api/. */
function base_url_of_api(): string
{
    if (site_url() !== '') return site_url();
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/demo.php', 2)), '/');
    return (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}
