<?php
declare(strict_types=1);

require __DIR__ . '/_layout.php';
admin_boot();

$admin = require_admin();
require_csrf();

$tabs = ['overview', 'content', 'branding', 'donation', 'demos', 'legal', 'email', 'security', 'profile'];
$tab = in_array($_GET['tab'] ?? '', $tabs, true) ? $_GET['tab'] : 'overview';

// ───────────────────────── input helpers ─────────────────────────

function in_text(string $key, int $max = 300): string
{
    $v = trim(str_replace("\r", '', (string)($_POST[$key] ?? '')));
    return mb_substr($v, 0, $max);
}

function clean_text(mixed $v, int $max = 600): string
{
    return mb_substr(trim(str_replace("\r", '', (string)$v)), 0, $max);
}

/** Only http(s) links (no javascript: or data: URLs). */
function clean_url(mixed $v): string
{
    $v = trim((string)$v);
    return preg_match('#^https?://[^\s<>"]+$#i', $v) && filter_var($v, FILTER_VALIDATE_URL) ? mb_substr($v, 0, 500) : '';
}

/** Rows posted as name[idx][field]; keeps order, drops empty rows, caps the count. */
function in_rows(string $key, array $fields, int $maxRows = 24): array
{
    $rows = [];
    foreach ((array)($_POST[$key] ?? []) as $row) {
        if (!is_array($row)) continue;
        $clean = [];
        foreach ($fields as $f => $kind) {
            $clean[$f] = $kind === 'url' ? clean_url($row[$f] ?? '') : clean_text($row[$f] ?? '', $kind === 'long' ? 600 : 160);
        }
        if (implode('', $clean) !== '') $rows[] = $clean;
        if (count($rows) >= $maxRows) break;
    }
    return $rows;
}

function save_section(string $section, array $values): void
{
    set_setting('content.' . $section, $values);
}

// ───────────────────────── actions ─────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    try {
        switch ($action) {
            case 'content':
                $section = (string)($_POST['section'] ?? '');
                switch ($section) {
                    case 'seo':
                        save_section('seo', ['title' => in_text('title', 120), 'description' => in_text('description', 300)]);
                        break;
                    case 'download':
                        $url = trim((string)($_POST['url'] ?? ''));
                        $size = in_text('size', 20);
                        if (!empty($_FILES['installer_file']['name']) && ($_FILES['installer_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                            $uploaded = store_installer_upload($_FILES['installer_file']);
                            $url = $uploaded;
                            if ($size === '' || $size === '73 MB') {
                                $bytes = (int)$_FILES['installer_file']['size'];
                                $size = max(1, round($bytes / 1048576)) . ' MB';
                            }
                        }
                        if ($url === '') throw new RuntimeException('Provide a download link or upload an installer .exe file.');
                        save_section('download', [
                            'url' => $url,
                            'version' => in_text('version', 20),
                            'size' => $size,
                            'nav_label' => in_text('nav_label', 40),
                            'hero_label' => in_text('hero_label', 60),
                            'cta_label' => in_text('cta_label', 80),
                            'counter_base' => max(0, (int)($_POST['counter_base'] ?? 0)),
                        ]);
                        break;
                    case 'hero':
                        save_section('hero', ['badge' => in_text('badge', 120), 'title_start' => in_text('title_start', 80),
                            'title_highlight' => in_text('title_highlight', 80), 'title_end' => in_text('title_end', 80),
                            'notice' => in_text('notice', 400), 'subtitle' => in_text('subtitle', 500), 'explore_label' => in_text('explore_label', 40)]);
                        break;
                    case 'features':
                        $items = in_rows('items', ['icon' => 'short', 'title' => 'short', 'text' => 'long']);
                        foreach ($items as &$it) if (!in_array($it['icon'], feature_icons(), true)) $it['icon'] = 'sparkles';
                        save_section('features', ['title' => in_text('title', 120), 'subtitle' => in_text('subtitle', 300), 'items' => $items]);
                        break;
                    case 'guide':
                        save_section('guide', ['title' => in_text('title', 120), 'subtitle' => in_text('subtitle', 300),
                            'steps' => in_rows('steps', ['title' => 'short', 'text' => 'long'], 8), 'smartscreen_note' => in_text('smartscreen_note', 400)]);
                        break;
                    case 'requirements':
                        save_section('requirements', ['title' => in_text('title', 120), 'text' => in_text('text', 500),
                            'items' => in_rows('items', ['label' => 'short', 'value' => 'long'], 12)]);
                        break;
                    case 'cta':
                        save_section('cta', ['title' => in_text('title', 120), 'text' => in_text('text', 400)]);
                        break;
                    case 'footer':
                        save_section('footer', ['description' => in_text('description', 400), 'copyright' => in_text('copyright', 200),
                            'github_url' => clean_url($_POST['github_url'] ?? ''), 'releases_url' => clean_url($_POST['releases_url'] ?? ''),
                            'issues_url' => clean_url($_POST['issues_url'] ?? '')]);
                        break;
                    case 'reset':
                        $target = (string)($_POST['target'] ?? '');
                        if (array_key_exists($target, content_defaults()) && !in_array($target, ['branding', 'donation'], true)) {
                            db()->prepare('DELETE FROM zx_settings WHERE name = ?')->execute(['content.' . $target]);
                        }
                        break;
                    default:
                        throw new RuntimeException('Unknown section.');
                }
                audit("Updated website content ($section)", $admin['email']);
                flash('ok', 'Saved. The website shows the new content now.');
                redirect('index.php?tab=content#' . $section);

            case 'branding':
                $b = c('branding');
                foreach (['site_logo' => false, 'admin_logo' => false, 'favicon' => true] as $field => $ico) {
                    if (!empty($_POST['reset_' . $field])) {
                        delete_upload($b[$field]);
                        $b[$field] = content_defaults()['branding'][$field];
                    } elseif (($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        $new = store_upload($_FILES[$field], $field === 'favicon' ? 500_000 : 2_000_000, $ico);
                        delete_upload($b[$field]);
                        $b[$field] = $new;
                    }
                }
                save_section('branding', $b);
                audit('Updated logos / favicon', $admin['email']);
                flash('ok', 'Branding saved.');
                redirect('index.php?tab=branding');

            case 'donation':
                $d = c('donation');
                $upi = in_text('upi_id', 80);
                if ($upi !== '' && !preg_match('/^[a-zA-Z0-9._-]{2,256}@[a-zA-Z][a-zA-Z0-9.-]{1,63}$/', $upi)) {
                    throw new RuntimeException('That UPI ID doesn\'t look right (example: name@okhdfcbank).');
                }
                if (!empty($_POST['remove_qr'])) {
                    delete_upload($d['upi_qr']);
                    $d['upi_qr'] = '';
                } elseif (($_FILES['upi_qr']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $new = store_upload($_FILES['upi_qr']);
                    delete_upload($d['upi_qr']);
                    $d['upi_qr'] = $new;
                }
                $d = array_replace($d, [
                    'enabled' => !empty($_POST['enabled']),
                    'title' => in_text('title', 80), 'subtitle' => in_text('subtitle', 300),
                    'upi_id' => $upi, 'upi_name' => in_text('upi_name', 60), 'upi_note' => in_text('upi_note', 200),
                    'methods' => in_rows('methods', ['name' => 'short', 'url' => 'url', 'text' => 'short'], 10),
                    'disclaimer' => in_text('disclaimer', 400),
                ]);
                save_section('donation', $d);
                audit('Updated donation section', $admin['email']);
                flash('ok', 'Donation section saved.');
                redirect('index.php?tab=donation');

            case 'demos':
                set_setting('demo', [
                    'enabled' => !empty($_POST['enabled']),
                    'days' => max(1, min(365, (int)($_POST['days'] ?? 10))),
                    'max_live' => max(1, min(20, (int)($_POST['max_live'] ?? 2))),
                ]);
                audit('Updated live demo limits', $admin['email']);
                flash('ok', 'Live demo limits saved.');
                redirect('index.php?tab=demos');

            case 'demo_reset':
                db()->prepare('DELETE FROM zx_demos WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
                audit('Reset a live demo', $admin['email']);
                flash('ok', 'Demo removed. The project can be shared again with a fresh period.');
                redirect('index.php?tab=demos');

            case 'legal':
                $doc = (string)($_POST['doc'] ?? '');
                $body = trim((string)($_POST['content'] ?? ''));
                if (!in_array($doc, ['privacy', 'terms', 'agreement'], true)) {
                    throw new RuntimeException('Unknown document type.');
                }
                set_setting('legal.' . $doc, $body);
                $targetFile = ZX_ROOT . '/legal/' . $doc . '.html';
                @file_put_contents($targetFile, $body);
                audit("Updated legal document ($doc)", $admin['email']);
                flash('ok', ucfirst($doc) . ' policy saved successfully.');
                redirect('index.php?tab=legal#' . $doc);

            case 'smtp':
                $old = setting('smtp', []);
                $from = in_text('from_email', 190);
                if (!filter_var($from, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid "From" e-mail.');
                $pass = (string)($_POST['password'] ?? '');
                set_setting('smtp', [
                    'host' => in_text('host', 190), 'port' => max(1, min(65535, (int)($_POST['port'] ?? 587))),
                    'encryption' => in_array($_POST['encryption'] ?? '', ['ssl', 'tls', 'none'], true) ? $_POST['encryption'] : 'tls',
                    'username' => in_text('username', 190),
                    'password' => $pass !== '' ? encrypt_secret($pass) : (string)($old['password'] ?? ''), // blank = keep
                    'from_email' => $from, 'from_name' => in_text('from_name', 80) ?: 'Zenvix',
                ]);
                $base = trim((string)($_POST['base_url'] ?? ''));
                set_setting('site.base_url', $base === '' ? '' : clean_url($base));
                $tz = in_text('timezone', 64);
                if (in_array($tz, timezone_identifiers_list(), true)) set_setting('site.timezone', $tz);
                audit('Updated SMTP settings', $admin['email']);
                flash('ok', 'E-mail settings saved. Send a test e-mail to check them.');
                redirect('index.php?tab=email');

            case 'test_email':
                $to = in_text('test_to', 190);
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) $to = $admin['email'];
                if (hits('test_mail:' . $admin['id'], 600) >= 15) throw new RuntimeException('Too many test e-mails. Wait a few minutes.');
                hit('test_mail:' . $admin['id']);

                $type = in_text('test_type', 30);
                $mailer = SmtpMailer::fromSettings();

                if ($type === 'donation_thanks') {
                    $subject = 'Thank you for supporting Zenvix! ❤️';
                    $html = branded_email(
                        'Thank you for your generous contribution! 💖',
                        'We received your voluntary support for Zenvix Open Source Workstation.',
                        '<div style="background:#0b1020;border:1px solid #232b55;border-radius:12px;padding:20px;margin-bottom:16px;">'
                        . '<p style="margin:0 0 8px;font-size:16px;color:#34D399;font-weight:700;">✓ Contribution Confirmed</p>'
                        . '<p style="margin:0;font-size:13px;color:#CBD5E1;line-height:1.6;">Your contribution directly supports server maintenance, native Windows performance tuning, and free developer tools for students and engineers worldwide.</p>'
                        . '</div>'
                        . '<p style="margin:0;font-size:13px;color:#A5B4FC;">With gratitude,<br><strong style="color:#FFF;">Team Zenvix (Coders Circle)</strong></p>',
                        'Sent to ' . e($to) . ' · Voluntary donation receipt'
                    );
                    $text = "Thank you for supporting Zenvix!\n\nWe received your voluntary contribution. It directly powers free open-source tools for developers.\n\nWith gratitude,\nTeam Zenvix";
                } elseif ($type === 'otp') {
                    $code = (string)random_int(100000, 999999);
                    $subject = "$code is your Zenvix verification code";
                    $digits = '';
                    foreach (str_split($code) as $d) {
                        $digits .= '<td style="width:44px;height:54px;background:#0b1020;border:1px solid #2e3770;border-radius:10px;'
                            . 'font-size:26px;font-weight:700;color:#F8FAFC;text-align:center;font-family:Consolas,monospace;">' . $d . '</td><td style="width:8px"></td>';
                    }
                    $inner = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto 18px;"><tr>' . $digits . '</tr></table>'
                        . '<p style="margin:0;text-align:center;font-size:13px;color:#C7D2FE;">This sample OTP code expires in <strong>10 minutes</strong> and works only once.</p>';
                    $html = branded_email('Sample Verification Code', 'Use this code to sign in or reset your password.', $inner, 'Sent to ' . e($to) . ' (Test verification)');
                    $text = "Your Zenvix verification code is: $code\nExpires in 10 minutes.";
                } elseif ($type === 'custom') {
                    $subj = in_text('custom_subject', 120) ?: 'Zenvix Notification';
                    $msg = in_text('custom_message', 1000) ?: 'This is a message from the Zenvix administrator.';
                    $subject = $subj;
                    $html = branded_email(
                        e($subj),
                        'Official notification from Zenvix Administration.',
                        '<div style="background:#0b1020;border:1px solid #232b55;border-radius:12px;padding:20px;color:#E2E8F0;font-size:14px;line-height:1.6;">' . nl2br(e($msg)) . '</div>',
                        'Delivered to ' . e($to)
                    );
                    $text = "$subj\n\n$msg\n\nTeam Zenvix";
                } else {
                    $subject = 'Zenvix SMTP test e-mail';
                    $html = branded_email('SMTP is working 🎉', 'This test was sent from your Zenvix admin panel.',
                        '<p style="margin:0;font-size:14px;color:#C7D2FE;">Your mail server is configured properly. Passwords, OTP codes and notifications will be delivered reliably.</p>', 'Sent to ' . e($to) . '.');
                    $text = "SMTP is working! Test email delivered to $to.";
                }

                $mailer->send($to, $subject, $html, $text);
                flash('ok', "Test e-mail ($type) successfully sent to $to!");
                redirect('index.php?tab=email');

            case 'add_admin':
                $new = strtolower(in_text('email', 190));
                if (!filter_var($new, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid e-mail address.');
                if (find_admin($new)) throw new RuntimeException('That e-mail is already an admin.');
                $pw = (string)($_POST['password'] ?? '');
                if ($problem = password_problem($pw, (string)($_POST['password_confirm'] ?? ''))) throw new RuntimeException($problem);
                db()->prepare('INSERT INTO zx_admins(email, name, password_hash, created_at) VALUES(?, ?, ?, ?)')
                    ->execute([$new, in_text('name', 80), password_hash($pw, PASSWORD_DEFAULT), time()]);
                audit("Added admin $new", $admin['email']);
                flash('ok', "$new can now sign in with the password you set.");
                redirect('index.php?tab=security');

            case 'change_email':
                $new = strtolower(in_text('email', 190));
                if (!password_verify((string)($_POST['current_password'] ?? ''), (string)$admin['password_hash'])) {
                    throw new RuntimeException('Your current password is not correct.');
                }
                if (!filter_var($new, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid e-mail address.');
                if (find_admin($new)) throw new RuntimeException('That e-mail is already an admin.');
                db()->prepare('UPDATE zx_admins SET email = ? WHERE id = ?')->execute([$new, $admin['id']]);
                audit("Changed sign-in e-mail from {$admin['email']} to $new", $new);
                flash('ok', "Your sign-in e-mail is now $new.");
                redirect('index.php?tab=profile');

            case 'change_password':
                if (!password_verify((string)($_POST['current_password'] ?? ''), (string)$admin['password_hash'])) {
                    hit('login_fail_acct:' . $admin['email']);
                    throw new RuntimeException('Your current password is not correct.');
                }
                $pw = (string)($_POST['password'] ?? '');
                if ($problem = password_problem($pw, (string)($_POST['password_confirm'] ?? ''))) throw new RuntimeException($problem);
                set_password((int)$admin['id'], $pw);
                set_setting('security.session_gen', (int)setting('security.session_gen', 1) + 1); // sign out other sessions
                $_SESSION['admin']['gen'] = (int)setting('security.session_gen');
                $_SESSION['weak_password'] = false;
                audit('Changed password', $admin['email']);
                flash('ok', 'Password changed. Other sessions were signed out.');
                redirect('index.php?tab=profile');

            case 'remove_email':
                $id = (int)($_POST['id'] ?? 0);
                if ($id === (int)$admin['id']) throw new RuntimeException('You can\'t remove yourself. Add another e-mail first, sign in with it, then remove this one.');
                $st = db()->prepare('SELECT email FROM zx_admins WHERE id = ?');
                $st->execute([$id]);
                $gone = $st->fetchColumn();
                if ($gone) {
                    db()->prepare('DELETE FROM zx_admins WHERE id = ?')->execute([$id]);
                    set_setting('security.session_gen', (int)setting('security.session_gen', 1) + 1); // sign that admin out
                    $_SESSION['admin']['gen'] = (int)setting('security.session_gen');
                    audit("Removed admin e-mail $gone", $admin['email']);
                    flash('ok', "$gone can no longer sign in.");
                }
                redirect('index.php?tab=security');

            case 'security':
                set_setting('security.otp_minutes', max(3, min(30, (int)($_POST['otp_minutes'] ?? 10))));
                set_setting('security.trust_proxy', !empty($_POST['trust_proxy']));
                audit('Updated security settings', $admin['email']);
                flash('ok', 'Security settings saved.');
                redirect('index.php?tab=security');

            case 'signout_all':
                set_setting('security.session_gen', (int)setting('security.session_gen', 1) + 1);
                $_SESSION['admin']['gen'] = (int)setting('security.session_gen'); // keep this browser signed in
                audit('Signed out all other sessions', $admin['email']);
                flash('ok', 'All other sessions were signed out.');
                redirect('index.php?tab=security');

            case 'profile':
                $avatar = $admin['avatar'];
                if (!empty($_POST['remove_avatar'])) {
                    delete_upload($avatar);
                    $avatar = '';
                } elseif (($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $new = store_upload($_FILES['avatar'], 1_000_000);
                    delete_upload($avatar);
                    $avatar = $new;
                }
                db()->prepare('UPDATE zx_admins SET name = ?, avatar = ? WHERE id = ?')->execute([in_text('name', 80), $avatar, $admin['id']]);
                flash('ok', 'Profile saved.');
                redirect('index.php?tab=profile');
        }
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
        redirect('index.php?tab=' . $tab);
    }
}

// ───────────────────────── view helpers ─────────────────────────

function field(string $name, string $label, mixed $value, string $type = 'text', string $hint = '', array $attrs = []): void
{
    $a = '';
    foreach ($attrs as $k => $v) $a .= ' ' . $k . '="' . e($v) . '"';
    echo '<div><label class="zx-label">' . e($label) . '</label>';
    if ($type === 'textarea') echo '<textarea class="zx-input min-h-[88px]" name="' . e($name) . '"' . $a . '>' . e($value) . '</textarea>';
    else echo '<input class="zx-input" type="' . e($type) . '" name="' . e($name) . '" value="' . e($value) . '"' . $a . '>';
    if ($hint) echo '<p class="mt-1 text-xs text-slate-500">' . $hint . '</p>';
    echo '</div>';
}

function card_open(string $title, string $sub = '', string $id = ''): void
{
    echo '<section class="zx-card p-5 sm:p-6 mb-6"' . ($id ? ' id="' . e($id) . '"' : '') . '>'
        . '<h2 class="font-display text-lg font-semibold text-white">' . e($title) . '</h2>'
        . ($sub ? '<p class="text-sm text-slate-400 mt-0.5 mb-5">' . $sub . '</p>' : '<div class="mb-5"></div>');
}

function save_bar(string $label = 'Save changes', string $resetTarget = ''): void
{
    echo '<div class="flex flex-wrap items-center gap-3 pt-5 mt-5 border-t border-ink-700">'
        . '<button class="zx-btn zx-btn-primary"><i data-lucide="save" class="w-4 h-4"></i>' . e($label) . '</button>';
    if ($resetTarget) {
        echo '<button form="reset-' . e($resetTarget) . '" class="zx-btn zx-btn-ghost" data-confirm="Restore the original text for this section?">Restore default</button>';
    }
    echo '</div>';
}

function reset_form(string $target): void
{
    echo '<form id="reset-' . e($target) . '" method="post" class="hidden">' . csrf_field()
        . '<input type="hidden" name="action" value="content"><input type="hidden" name="section" value="reset"><input type="hidden" name="target" value="' . e($target) . '"></form>';
}

function image_field(string $name, string $label, string $current, string $hint, bool $canReset = true): void
{
    $id = 'prev-' . $name;
    echo '<div class="rounded-xl border border-ink-700 bg-ink-900/60 p-4">'
        . '<p class="zx-label">' . e($label) . '</p>'
        . '<div class="h-24 rounded-lg bg-[repeating-conic-gradient(#141b31_0%_25%,#0d1222_0%_50%)] [background-size:16px_16px] grid place-items-center mb-3 overflow-hidden">'
        . ($current ? '<img id="' . $id . '" src="' . e(admin_asset($current)) . '" class="max-h-20 max-w-[90%] object-contain" alt="">' : '<img id="' . $id . '" class="max-h-20" alt="">')
        . '</div><input type="file" name="' . e($name) . '" accept="image/png,image/jpeg,image/webp,image/gif' . ($name === 'favicon' ? ',.ico' : '') . '" data-preview="' . $id . '"'
        . ' class="block w-full text-xs text-slate-400 file:mr-3 file:rounded-lg file:border-0 file:bg-violet-500/20 file:px-3 file:py-2 file:text-violet-200 hover:file:bg-violet-500/30">'
        . '<p class="mt-2 text-xs text-slate-500">' . $hint . '</p>'
        . ($canReset ? '<label class="mt-2 flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="reset_' . e($name) . '" value="1" class="accent-violet-500"> Restore original</label>' : '')
        . '</div>';
}

function rows_editor(string $listId, string $key, array $items, array $cols): void
{
        $row = function (string $i, array $it) use ($key, $cols): string {
            $html = '<div data-row class="grid sm:grid-cols-12 gap-3 rounded-xl border border-ink-700 bg-ink-900/50 p-3">';
            foreach ($cols as $f => [$ph, $span, $kind]) {
                $name = $key . '[' . $i . '][' . $f . ']';
                $html .= $kind === 'long'
                    ? '<textarea class="zx-input sm:col-span-' . $span . ' min-h-[44px]" name="' . $name . '" placeholder="' . e($ph) . '">' . e($it[$f] ?? '') . '</textarea>'
                    : '<input class="zx-input sm:col-span-' . $span . '" ' . ($kind === 'url' ? 'type="url" ' : '') . 'name="' . $name . '" placeholder="' . e($ph) . '" value="' . e($it[$f] ?? '') . '">';
            }
            return $html . '<div class="sm:col-span-1 flex sm:flex-col gap-2 justify-end"><button type="button" data-move-up class="zx-btn zx-btn-ghost !p-2"><i data-lucide="arrow-up" class="w-4 h-4"></i></button>'
                . '<button type="button" data-remove-row class="zx-btn zx-btn-danger !p-2"><i data-lucide="trash-2" class="w-4 h-4"></i></button></div></div>';
        };
        echo '<div id="' . $listId . '" class="space-y-3">';
        foreach ($items as $i => $it) echo $row((string)$i, $it);
        echo '</div><template id="' . $listId . '-tpl">' . $row('__i__', []) . '</template>'
            . '<button type="button" data-add-row="' . $listId . '" class="zx-btn zx-btn-ghost mt-3"><i data-lucide="plus" class="w-4 h-4"></i>Add row</button>';
    }

$titles = ['overview' => 'Overview', 'content' => 'Website content', 'branding' => 'Logos & favicon', 'donation' => 'Donations', 'demos' => 'Live demos',
    'email' => 'Email & SMTP', 'security' => 'Security', 'profile' => 'My profile'];
layout_head($titles[$tab], $admin, $tab);
$smtp = setting('smtp', []) + ['host' => '', 'port' => 587, 'encryption' => 'tls', 'username' => '', 'password' => '', 'from_email' => '', 'from_name' => 'Zenvix'];

// ───────────────────────── pages ─────────────────────────

if ($tab === 'overview'):
    $admins = (int)db()->query('SELECT COUNT(*) FROM zx_admins')->fetchColumn();
    $fails = (int)db()->query("SELECT COUNT(*) FROM zx_audit WHERE event LIKE 'Wrong%' AND ts > " . (time() - 86400))->fetchColumn();
    $cards = [
        ['Website', 'Live', 'globe', 'text-emerald-300', admin_is_separate() ? site_url() . '/' : '../'],
        ['Latest version', 'v' . c('download.version'), 'download', 'text-violet-300', 'index.php?tab=content#download'],
        ['Admin e-mails', (string)$admins, 'users', 'text-cyan-300', 'index.php?tab=security'],
        ['Donations', !c('donation.enabled') ? 'Hidden' : ((c('donation.upi_id') !== '' || c('donation.upi_qr') !== '' || array_filter(array_column(c('donation.methods', []), 'url'))) ? 'Shown' : 'Needs a UPI ID or link'), 'heart-handshake', 'text-pink-300', 'index.php?tab=donation'],
    ];
    ?>
    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
        <?php foreach ($cards as [$label, $value, $icon, $color, $href]): ?>
            <a href="<?= e($href) ?>" class="zx-card p-5 hover:border-violet-500/40 transition">
                <div class="flex items-center justify-between"><span class="text-xs font-semibold text-slate-400 uppercase tracking-wide"><?= e($label) ?></span><i data-lucide="<?= $icon ?>" class="w-4 h-4 <?= $color ?>"></i></div>
                <p class="mt-3 font-display text-2xl font-bold text-white"><?= e($value) ?></p>
            </a>
        <?php endforeach; ?>
    </div>
    <div class="grid lg:grid-cols-2 gap-6">
        <section class="zx-card p-6">
            <h2 class="font-display text-lg font-semibold text-white mb-4">Checklist</h2>
            <?php
            $checks = [
                ['SMTP configured', $smtp['host'] !== '', 'email'],
                ['Site URL set for e-mails', (string)setting('site.base_url', '') !== '', 'email'],
                ['Donation UPI ID or link added', c('donation.upi_id') !== '' || array_filter(array_column(c('donation.methods', []), 'url')), 'donation'],
                ['Default / common password changed', empty($_SESSION['weak_password']), 'profile'],
                ['A second admin account (backup access)', $admins > 1, 'security'],
                ['Site served over HTTPS', is_https(), 'security'],
            ];
            foreach ($checks as [$label, $ok, $go]): ?>
                <a href="index.php?tab=<?= $go ?>" class="flex items-center gap-3 py-2.5 border-b border-ink-700/60 last:border-0 text-sm">
                    <i data-lucide="<?= $ok ? 'check-circle-2' : 'circle-dashed' ?>" class="w-4 h-4 <?= $ok ? 'text-emerald-400' : 'text-amber-400' ?>"></i>
                    <span class="<?= $ok ? 'text-slate-300' : 'text-white' ?>"><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        </section>
        <section class="zx-card p-6">
            <h2 class="font-display text-lg font-semibold text-white mb-1">Security</h2>
            <p class="text-sm text-slate-400 mb-4">Failed sign-in codes in the last 24 hours: <strong class="<?= $fails ? 'text-amber-300' : 'text-emerald-300' ?>"><?= $fails ?></strong></p>
            <?php foreach (db()->query('SELECT * FROM zx_audit ORDER BY id DESC LIMIT 6') as $row): ?>
                <div class="flex justify-between gap-4 py-2 border-b border-ink-700/60 last:border-0 text-xs">
                    <span class="text-slate-300 truncate"><?= e($row['event']) ?></span>
                    <span class="text-slate-500 shrink-0"><?= e(date('d M H:i', (int)$row['ts'])) ?></span>
                </div>
            <?php endforeach; ?>
            <a href="index.php?tab=security" class="inline-block mt-4 text-sm text-violet-300 hover:text-violet-200">Full activity log →</a>
        </section>
    </div>

<?php elseif ($tab === 'content'):
    $sections = ['download' => 'Download', 'hero' => 'Hero', 'features' => 'Features', 'guide' => 'Setup guide', 'requirements' => 'Requirements', 'cta' => 'Call to action', 'footer' => 'Footer & links', 'seo' => 'SEO'];
    ?>
    <p class="text-sm text-slate-400 mb-5">Text supports <code class="text-violet-300">`code`</code> and <code class="text-violet-300">**bold**</code>. HTML is shown as plain text.</p>
    <div class="flex flex-wrap gap-2 mb-6">
        <?php foreach ($sections as $k => $l): ?><a href="#<?= $k ?>" class="rounded-full border border-ink-600 px-3 py-1 text-xs text-slate-300 hover:border-violet-500/60 hover:text-white"><?= e($l) ?></a><?php endforeach; ?>
    </div>

    <?php $d = c('download'); card_open('Download', 'Shown on every download button and the version label.', 'download'); ?>
    <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="content"><input type="hidden" name="section" value="download">
        <div class="grid sm:grid-cols-6 gap-4">
            <div class="sm:col-span-4">
                <?php field('url', 'Installer link or path', $d['url'], 'text', 'Enter external URL (e.g. GitHub raw/release) or upload an .exe below.'); ?>
            </div>
            <div><?php field('version', 'Version', $d['version']); ?></div>
            <div><?php field('size', 'Size', $d['size']); ?></div>

            <div class="sm:col-span-6 rounded-xl border border-dashed border-violet-500/40 bg-violet-500/5 p-4">
                <label class="zx-label font-semibold text-violet-200">Upload .exe Installer directly (Recommended if GitHub links 404)</label>
                <input class="zx-input !p-2" type="file" name="installer_file" accept=".exe">
                <p class="text-xs text-slate-400 mt-1">Uploads directly to your server (assets/uploads/). Maximum 250 MB. Automatically updates installer link and file size.</p>
                <?php if (!empty($d['url'])): ?>
                    <div class="mt-2 text-xs flex items-center gap-2 text-emerald-300">
                        <i data-lucide="check-circle" class="w-3.5 h-3.5"></i>
                        <span>Active file/URL: <a href="<?= e(admin_asset((string)$d['url'])) ?>" target="_blank" class="underline font-mono"><?= e($d['url']) ?></a></span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="sm:col-span-2"><?php field('nav_label', 'Header button', $d['nav_label']); ?></div>
            <div class="sm:col-span-2"><?php field('hero_label', 'Hero button', $d['hero_label']); ?></div>
            <div class="sm:col-span-2"><?php field('cta_label', 'Bottom button', $d['cta_label']); ?></div>
            <div class="sm:col-span-2"><?php field('counter_base', 'Downloads before GitHub Releases', $d['counter_base'], 'number', 'Added to the GitHub Release download count.', ['min' => 0]); ?></div>
        </div>
        <?php save_bar('Save', 'download'); ?>
    </form><?php reset_form('download'); ?></section>

    <?php $h = c('hero'); card_open('Hero', 'The first screen of the website.', 'hero'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="content"><input type="hidden" name="section" value="hero">
        <div class="grid sm:grid-cols-3 gap-4">
            <div class="sm:col-span-3"><?php field('badge', 'Top badge', $h['badge']); ?></div>
            <?php field('title_start', 'Headline – start', $h['title_start']); field('title_highlight', 'Headline – gradient part', $h['title_highlight']); field('title_end', 'Headline – end', $h['title_end']); ?>
            <div class="sm:col-span-3"><?php field('notice', 'Green notice pill', $h['notice'], 'textarea'); ?></div>
            <div class="sm:col-span-3"><?php field('subtitle', 'Subtitle', $h['subtitle'], 'textarea'); ?></div>
            <?php field('explore_label', 'Second button', $h['explore_label']); ?>
        </div>
        <?php save_bar('Save', 'hero'); ?>
    </form><?php reset_form('hero'); ?></section>

    <?php $f = c('features'); card_open('Features', 'Cards under "Engineered for pure performance".', 'features'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="content"><input type="hidden" name="section" value="features">
        <div class="grid sm:grid-cols-2 gap-4 mb-5"><?php field('title', 'Section title', $f['title']); field('subtitle', 'Section subtitle', $f['subtitle']); ?></div>
        <div id="feature-rows" class="space-y-3">
            <?php
            $featureRow = function (string $i, array $it): string {
                $opts = '';
                foreach (feature_icons() as $ic) $opts .= '<option' . ($ic === ($it['icon'] ?? '') ? ' selected' : '') . '>' . e($ic) . '</option>';
                return '<div data-row class="grid sm:grid-cols-12 gap-3 rounded-xl border border-ink-700 bg-ink-900/50 p-3">'
                    . '<select class="zx-input sm:col-span-2" name="items[' . $i . '][icon]">' . $opts . '</select>'
                    . '<input class="zx-input sm:col-span-3" name="items[' . $i . '][title]" placeholder="Title" value="' . e($it['title'] ?? '') . '">'
                    . '<textarea class="zx-input sm:col-span-6 min-h-[44px]" name="items[' . $i . '][text]" placeholder="Text">' . e($it['text'] ?? '') . '</textarea>'
                    . '<div class="sm:col-span-1 flex sm:flex-col gap-2 justify-end"><button type="button" data-move-up class="zx-btn zx-btn-ghost !p-2" title="Move up"><i data-lucide="arrow-up" class="w-4 h-4"></i></button>'
                    . '<button type="button" data-remove-row class="zx-btn zx-btn-danger !p-2" title="Remove"><i data-lucide="trash-2" class="w-4 h-4"></i></button></div></div>';
            };
            foreach ($f['items'] as $i => $it) echo $featureRow((string)$i, $it);
            ?>
        </div>
        <template id="feature-rows-tpl"><?= $featureRow('__i__', ['icon' => 'sparkles']) ?></template>
        <button type="button" data-add-row="feature-rows" class="zx-btn zx-btn-ghost mt-3"><i data-lucide="plus" class="w-4 h-4"></i>Add feature</button>
        <?php save_bar('Save', 'features'); ?>
    </form><?php reset_form('features'); ?></section>

    <?php
    $g = c('guide'); card_open('Setup guide', 'The numbered steps.', 'guide'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="content"><input type="hidden" name="section" value="guide">
        <div class="grid sm:grid-cols-2 gap-4 mb-5"><?php field('title', 'Section title', $g['title']); field('subtitle', 'Section subtitle', $g['subtitle']); ?></div>
        <?php rows_editor('step-rows', 'steps', $g['steps'], ['title' => ['Step title', 4, 'short'], 'text' => ['Step text', 7, 'long']]); ?>
        <div class="mt-5"><?php field('smartscreen_note', 'SmartScreen note (under step 1)', $g['smartscreen_note'], 'textarea'); ?></div>
        <?php save_bar('Save', 'guide'); ?>
    </form><?php reset_form('guide'); ?></section>

    <?php $r = c('requirements'); card_open('Requirements', 'System requirements card.', 'requirements'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="content"><input type="hidden" name="section" value="requirements">
        <div class="space-y-4 mb-5"><?php field('title', 'Title', $r['title']); field('text', 'Intro', $r['text'], 'textarea'); ?></div>
        <?php rows_editor('req-rows', 'items', $r['items'], ['label' => ['Label', 3, 'short'], 'value' => ['Value', 8, 'long']]); ?>
        <?php save_bar('Save', 'requirements'); ?>
    </form><?php reset_form('requirements'); ?></section>

    <?php $ct = c('cta'); card_open('Call to action', 'The banner above the footer.', 'cta'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="content"><input type="hidden" name="section" value="cta">
        <div class="space-y-4"><?php field('title', 'Title', $ct['title']); field('text', 'Text', $ct['text'], 'textarea'); ?></div>
        <?php save_bar('Save', 'cta'); ?>
    </form><?php reset_form('cta'); ?></section>

    <?php $ft = c('footer'); card_open('Footer & links', '', 'footer'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="content"><input type="hidden" name="section" value="footer">
        <div class="grid sm:grid-cols-3 gap-4">
            <div class="sm:col-span-3"><?php field('description', 'Footer description', $ft['description'], 'textarea'); ?></div>
            <div class="sm:col-span-3"><?php field('copyright', 'Copyright line', $ft['copyright'], 'text', 'The version badge (V: v' . e(c('download.version')) . ') is added after this line automatically and follows the Download version above / the newest release.'); ?></div>
            <?php field('github_url', 'GitHub repository', $ft['github_url'], 'url'); field('releases_url', 'Releases page', $ft['releases_url'], 'url'); field('issues_url', 'Issue tracker', $ft['issues_url'], 'url'); ?>
        </div>
        <?php save_bar('Save', 'footer'); ?>
    </form><?php reset_form('footer'); ?></section>

    <?php $s = c('seo'); card_open('SEO', 'Browser tab title and search-engine description.', 'seo'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="content"><input type="hidden" name="section" value="seo">
        <div class="space-y-4"><?php field('title', 'Page title', $s['title']); field('description', 'Meta description', $s['description'], 'textarea'); ?></div>
        <?php save_bar('Save', 'seo'); ?>
    </form><?php reset_form('seo'); ?></section>

<?php elseif ($tab === 'branding'):
    $b = c('branding'); ?>
    <form method="post" enctype="multipart/form-data" class="zx-card p-5 sm:p-6"><?= csrf_field() ?><input type="hidden" name="action" value="branding">
        <p class="text-sm text-slate-400 mb-5">PNG, JPG, WebP or GIF up to 2 MB (favicon: also ICO, up to 500 KB). SVG is not accepted because it can contain scripts.</p>
        <div class="grid md:grid-cols-3 gap-5">
            <?php image_field('site_logo', 'Website logo', $b['site_logo'], 'Header, footer and e-mails. Transparent PNG, ~300×80.');
            image_field('admin_logo', 'Admin panel logo', $b['admin_logo'], 'Shown in this panel and on the sign-in page.');
            image_field('favicon', 'Favicon', $b['favicon'], 'Browser tab icon. 32×32 or 64×64 PNG/ICO.'); ?>
        </div>
        <?php save_bar(); ?>
    </form>

<?php elseif ($tab === 'demos'):
    $demo = demo_limits();
    $rows = db()->query('SELECT * FROM zx_demos ORDER BY updated_at DESC LIMIT 200')->fetchAll(); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="demos">
        <?php card_open('Limits', 'Apply to every Zenvix user who shares a project.'); ?>
            <label class="flex items-center gap-3 mb-5 text-sm text-white"><input type="checkbox" name="enabled" value="1" class="w-4 h-4 accent-violet-500" <?= $demo['enabled'] ? 'checked' : '' ?>> Allow live demos</label>
            <div class="grid sm:grid-cols-2 gap-4">
                <?php field('days', 'Days a project can stay live', (string)$demo['days'], 'number', 'Counted from the first time the project is shared.', ['min' => '1', 'max' => '365']);
                field('max_live', 'Projects live at the same time, per user', (string)$demo['max_live'], 'number', '', ['min' => '1', 'max' => '20']); ?>
            </div>
            <button class="zx-btn zx-btn-primary mt-5">Save limits</button>
        </section>
    </form>
    <?php card_open('Shared projects', 'Link, state and end date. Reset gives a project a new period.'); ?>
        <?php if (!$rows): ?><p class="text-sm text-slate-400">Nothing has been shared yet.</p><?php endif; ?>
        <?php foreach ($rows as $row):
            $ends = (int)$row['created_at'] + $demo['days'] * 86400;
            $state = $ends <= time() ? 'Ended' : ((int)$row['live'] ? 'Live' : 'Stopped'); ?>
            <div class="flex flex-wrap items-center gap-3 py-2.5 border-b border-ink-700/60 last:border-0 text-sm">
                <a class="text-violet-300 font-semibold" target="_blank" rel="noopener" href="<?= e(base_url() . '/demo/' . $row['slug']) ?>">/demo/<?= e($row['slug']) ?></a>
                <span class="text-xs text-slate-400"><?= e($state) ?> &middot; ends <?= e(date('d M Y', $ends)) ?> &middot; user <?= e(substr($row['install'], 0, 8)) ?></span>
                <form method="post" class="ml-auto"><?= csrf_field() ?><input type="hidden" name="action" value="demo_reset"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                    <button class="zx-btn zx-btn-ghost">Reset</button></form>
            </div>
        <?php endforeach; ?>
    </section>

<?php elseif ($tab === 'donation'):
    $d = c('donation'); ?>
    <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="donation">
        <?php card_open('Section', 'A "Support Zenvix" section on the website and a link in the header.'); ?>
            <label class="flex items-center gap-3 mb-5 text-sm text-white"><input type="checkbox" name="enabled" value="1" class="w-4 h-4 accent-violet-500" <?= $d['enabled'] ? 'checked' : '' ?>> Show the donation section on the website</label>
            <div class="grid sm:grid-cols-2 gap-4"><?php field('title', 'Title', $d['title']); field('subtitle', 'Subtitle', $d['subtitle']); ?></div>
        </section>
        <?php card_open('India – UPI', 'Works with every UPI app. Payments go straight to your bank account; Zenvix never handles money.'); ?>
            <div class="grid md:grid-cols-3 gap-5">
                <div class="md:col-span-2 grid sm:grid-cols-2 gap-4 content-start">
                    <?php field('upi_id', 'UPI ID (VPA)', $d['upi_id'], 'text', 'e.g. yourname@okhdfcbank. Used for the "Pay with UPI app" button.', ['autocomplete' => 'off']);
                    field('upi_name', 'Payee name', $d['upi_name'], 'text', 'Shown in the UPI app; should match your bank account name.'); ?>
                    <div class="sm:col-span-2"><?php field('upi_note', 'Note under the QR code', $d['upi_note']); ?></div>
                </div>
                <div>
                    <?php image_field('upi_qr', 'UPI QR code', $d['upi_qr'], 'Download it from your UPI / bank app (merchant QR is best).', false); ?>
                    <?php if ($d['upi_qr']): ?><label class="mt-2 flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="remove_qr" value="1" class="accent-violet-500"> Remove QR image</label><?php endif; ?>
                </div>
            </div>
        </section>
        <?php card_open('International & cards', 'Links to payment pages. Leave a link empty to hide that method.'); ?>
            <?php rows_editor('method-rows', 'methods', $d['methods'], ['name' => ['Name (e.g. PayPal)', 3, 'short'], 'url' => ['https:// payment link', 5, 'url'], 'text' => ['Short note', 3, 'short']]); ?>
            <div class="mt-5 rounded-xl border border-amber-500/20 bg-amber-500/5 p-4 text-xs leading-relaxed text-amber-800 dark:text-amber-100/90">
                <p class="font-semibold text-amber-200 mb-1">Legal options for receiving money from India and abroad</p>
                <ul class="list-disc pl-4 space-y-1">
                    <li><strong>UPI</strong> (India only) – personal or merchant VPA.</li>
                    <li><strong>PayPal</strong> (paypal.me link) – international cards and PayPal; funds are settled to your Indian bank with a purpose code (export of services / gifts) as required by RBI.</li>
                    <li><strong>Razorpay Payment Page / Link</strong> – Indian cards, UPI, netbanking, and international cards once "International payments" is enabled (needs KYC).</li>
                    <li><strong>GitHub Sponsors</strong>, <strong>Buy Me a Coffee</strong>, <strong>Ko-fi</strong> – global platforms that pay out to Indian accounts.</li>
                </ul>
                <p class="mt-2">Avoid crypto. Report the income in your tax return; above ₹20 lakh/year GST registration may apply. This is general information, not legal advice.</p>
            </div>
        </section>
        <?php card_open('Disclaimer'); field('disclaimer', 'Shown under the donation options', $d['disclaimer'], 'textarea'); ?></section>
        <div class="flex gap-3"><button class="zx-btn zx-btn-primary"><i data-lucide="save" class="w-4 h-4"></i>Save donation settings</button>
            <a href="<?= e((admin_is_separate() ? site_url() . '/' : '../') . '#support') ?>" target="_blank" class="zx-btn zx-btn-ghost"><i data-lucide="eye" class="w-4 h-4"></i>Preview</a></div>
    </form>

<?php elseif ($tab === 'legal'): ?>
    <?php card_open('Terms of Service', 'Shown in the Terms of Service modal on the website.', 'terms'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="legal"><input type="hidden" name="doc" value="terms">
        <label class="zx-label">HTML Content</label>
        <textarea class="zx-input font-mono text-xs min-h-[220px]" name="content"><?= e(legal_doc('terms')) ?></textarea>
        <?php save_bar('Save Terms of Service'); ?>
    </form></section>

    <?php card_open('Privacy Policy', 'Shown in the Privacy Policy modal on the website.', 'privacy'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="legal"><input type="hidden" name="doc" value="privacy">
        <label class="zx-label">HTML Content</label>
        <textarea class="zx-input font-mono text-xs min-h-[220px]" name="content"><?= e(legal_doc('privacy')) ?></textarea>
        <?php save_bar('Save Privacy Policy'); ?>
    </form></section>

    <?php card_open('User Agreement', 'Shown in the User Agreement modal on the website.', 'agreement'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="legal"><input type="hidden" name="doc" value="agreement">
        <label class="zx-label">HTML Content</label>
        <textarea class="zx-input font-mono text-xs min-h-[220px]" name="content"><?= e(legal_doc('agreement')) ?></textarea>
        <?php save_bar('Save User Agreement'); ?>
    </form></section>

<?php elseif ($tab === 'email'): ?>
    <?php card_open('SMTP server', 'Sign-in codes and test e-mails are sent through this server. The password is stored encrypted.'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="smtp">
        <div class="grid sm:grid-cols-6 gap-4">
            <div class="sm:col-span-3"><?php field('host', 'SMTP host', $smtp['host'], 'text', '', ['placeholder' => 'smtp.gmail.com', 'required' => 'required']); ?></div>
            <div class="sm:col-span-1"><?php field('port', 'Port', $smtp['port'], 'number'); ?></div>
            <div class="sm:col-span-2"><label class="zx-label">Encryption</label>
                <select class="zx-input" name="encryption"><?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'None (local testing only)'] as $v => $l): ?>
                    <option value="<?= $v ?>" <?= $smtp['encryption'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
            <div class="sm:col-span-3"><?php field('username', 'Username', $smtp['username'], 'text', '', ['autocomplete' => 'off']); ?></div>
            <div class="sm:col-span-3"><?php field('password', 'Password / App password', '', 'password', $smtp['password'] ? 'Saved. Leave empty to keep it.' : 'Gmail / Google Workspace: create an App Password.', ['autocomplete' => 'new-password']); ?></div>
            <div class="sm:col-span-3"><?php field('from_email', 'From e-mail', $smtp['from_email'], 'email'); ?></div>
            <div class="sm:col-span-3"><?php field('from_name', 'From name', $smtp['from_name']); ?></div>
            <div class="sm:col-span-6"><label class="zx-label">Timezone (e-mails &amp; activity log)</label>
                <select class="zx-input" name="timezone"><?php $curTz = date_default_timezone_get(); foreach (timezone_identifiers_list() as $z): ?><option <?= $z === $curTz ? 'selected' : '' ?>><?= e($z) ?></option><?php endforeach; ?></select></div>
            <div class="sm:col-span-6"><?php field('base_url', 'Website address (for logos in e-mails)', (string)setting('site.base_url', ''), 'url', 'e.g. https://zenvix.in – detected automatically if empty (currently ' . e(base_url()) . ').'); ?></div>
        </div>
        <?php save_bar('Save settings'); ?>
    </form></section>
    <?php card_open('Send test e-mail', 'Choose recipient e-mail address and email template to test your configuration.'); ?>
    <form method="post" class="space-y-4"><?= csrf_field() ?><input type="hidden" name="action" value="test_email">
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="zx-label" for="test_to">Send to E-mail</label>
                <input class="zx-input" id="test_to" name="test_to" type="email" required value="<?= e($admin['email']) ?>" placeholder="name@example.com">
            </div>
            <div>
                <label class="zx-label" for="test_type">Email Template</label>
                <select class="zx-input" id="test_type" name="test_type">
                    <option value="smtp">Standard SMTP Verification Test</option>
                    <option value="donation_thanks">Thank You / Donation Receipt Mail</option>
                    <option value="otp">Security OTP Code Verification Mail</option>
                    <option value="custom">Custom / Normal Admin Message</option>
                </select>
            </div>
            <div class="sm:col-span-2 hidden" id="custom-fields">
                <label class="zx-label">Subject</label>
                <input class="zx-input mb-3" name="custom_subject" placeholder="Enter email subject...">
                <label class="zx-label">Message</label>
                <textarea class="zx-input min-h-[80px]" name="custom_message" placeholder="Type your custom email message..."></textarea>
            </div>
        </div>
        <button class="zx-btn zx-btn-primary"><i data-lucide="send" class="w-4 h-4"></i>Send test e-mail</button>
    </form>
    <script nonce="<?= e(nonce()) ?>">
        document.getElementById('test_type')?.addEventListener('change', function() {
            document.getElementById('custom-fields')?.classList.toggle('hidden', this.value !== 'custom');
        });
    </script>
    </section>

<?php elseif ($tab === 'security'):
    $list = db()->query('SELECT * FROM zx_admins ORDER BY id')->fetchAll(); ?>
    <?php card_open('Admins', 'These accounts can sign in to this panel.'); ?>
        <div class="divide-y divide-ink-700/70 mb-5">
            <?php foreach ($list as $a): ?>
                <div class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div>
                        <p class="text-sm font-semibold text-white"><?= e($a['email']) ?> <?= (int)$a['id'] === (int)$admin['id'] ? '<span class="ml-2 text-[10px] font-bold text-violet-300 bg-violet-500/10 rounded-full px-2 py-0.5">YOU</span>' : '' ?></p>
                        <p class="text-xs text-slate-500">Last sign-in: <?= $a['last_login'] ? e(date('d M Y, H:i', (int)$a['last_login'])) : 'never' ?></p>
                    </div>
                    <?php if ((int)$a['id'] !== (int)$admin['id']): ?>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="remove_email"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                            <button class="zx-btn zx-btn-danger !py-1.5 !px-3 text-xs" data-confirm="Remove <?= e($a['email']) ?>? They will be signed out.">Remove</button></form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <form method="post" class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end"><?= csrf_field() ?><input type="hidden" name="action" value="add_admin">
            <div><label class="zx-label">Name</label><input class="zx-input" name="name" maxlength="80"></div>
            <div><label class="zx-label">E-mail</label><input class="zx-input" type="email" name="email" required placeholder="another-admin@example.com"></div>
            <div><label class="zx-label">Password</label><input class="zx-input" type="password" name="password" required minlength="<?= PASSWORD_MIN ?>" autocomplete="new-password"></div>
            <div><label class="zx-label">Repeat password</label><input class="zx-input" type="password" name="password_confirm" required autocomplete="new-password"></div>
            <button class="zx-btn zx-btn-primary"><i data-lucide="user-plus" class="w-4 h-4"></i>Add admin</button>
        </form>
    </section>
    <?php card_open('Sign-in protection'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="security">
        <div class="grid sm:grid-cols-2 gap-5">
            <?php field('otp_minutes', 'Password-reset code expiry (minutes)', otp_minutes(), 'number', '3–30 minutes. Reset codes are e-mailed through your SMTP settings.', ['min' => 3, 'max' => 30]); ?>
            <div><label class="zx-label">Behind Cloudflare or a proxy?</label>
                <label class="flex items-center gap-2 text-sm text-slate-300 mt-2"><input type="checkbox" name="trust_proxy" value="1" class="accent-violet-500" <?= setting('security.trust_proxy', false) ? 'checked' : '' ?>> Use the visitor IP from proxy headers</label>
                <p class="mt-1 text-xs text-slate-500">Only enable if your site is really behind one, otherwise IP limits can be bypassed.</p></div>
        </div>
        <ul class="mt-5 text-xs text-slate-400 space-y-1 list-disc pl-4">
            <li>Sign-in: an account is locked for 15 minutes after <?= LOGIN_FAILS_PER_ACCOUNT ?> wrong passwords, an IP after <?= LOGIN_FAILS_PER_IP ?>.</li>
            <li>Password reset codes: 6 digits, single use, <?= OTP_MAX_ATTEMPTS ?> wrong tries, resend after <?= OTP_RESEND_SECONDS ?> s.</li>
            <li>Passwords are stored as secure hashes only. Sessions end after 30 min idle or 8 h.</li>
        </ul>
        <?php save_bar(); ?>
    </form></section>
    <?php card_open('Sessions'); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="signout_all">
        <button class="zx-btn zx-btn-danger" data-confirm="Sign out every other browser?"><i data-lucide="log-out" class="w-4 h-4"></i>Sign out all other sessions</button>
    </form></section>
    <?php card_open('Activity log', 'Last 50 events.'); ?>
        <div class="overflow-x-auto"><table class="w-full text-xs">
            <thead><tr class="text-left text-slate-500"><th class="py-2 pr-4 font-semibold">Time</th><th class="py-2 pr-4 font-semibold">Event</th><th class="py-2 pr-4 font-semibold">E-mail</th><th class="py-2 font-semibold">IP</th></tr></thead>
            <tbody class="divide-y divide-ink-700/60">
            <?php foreach (db()->query('SELECT * FROM zx_audit ORDER BY id DESC LIMIT 50') as $row): ?>
                <tr><td class="py-2 pr-4 text-slate-400 whitespace-nowrap"><?= e(date('d M H:i:s', (int)$row['ts'])) ?></td>
                    <td class="py-2 pr-4 text-slate-200"><?= e($row['event']) ?></td>
                    <td class="py-2 pr-4 text-slate-400"><?= e($row['email']) ?></td>
                    <td class="py-2 text-slate-500 font-mono"><?= e($row['ip']) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
    </section>

<?php elseif ($tab === 'profile'): ?>
    <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
        <?php card_open('Profile'); ?>
            <div class="grid md:grid-cols-3 gap-5">
                <div class="md:col-span-2 space-y-4"><?php field('name', 'Display name', $admin['name']); ?>
                    <div><label class="zx-label">Sign-in e-mail</label><p class="text-sm text-white"><?= e($admin['email']) ?></p></div></div>
                <div><?php image_field('avatar', 'Profile picture', $admin['avatar'], 'Square image, up to 1 MB.', false); ?>
                    <?php if ($admin['avatar']): ?><label class="mt-2 flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="remove_avatar" value="1" class="accent-violet-500"> Remove picture</label><?php endif; ?></div>
            </div>
            <?php save_bar('Save profile'); ?>
        </section>
    </form>
    <?php card_open('Change password', 'At least ' . PASSWORD_MIN . ' characters. Other signed-in browsers are signed out.', 'password'); ?>
    <form method="post" class="grid sm:grid-cols-3 gap-4 items-end"><?= csrf_field() ?><input type="hidden" name="action" value="change_password">
        <div><label class="zx-label">Current password</label><input class="zx-input" type="password" name="current_password" required autocomplete="current-password"></div>
        <div><label class="zx-label">New password</label><input class="zx-input" type="password" name="password" required minlength="<?= PASSWORD_MIN ?>" autocomplete="new-password"></div>
        <div><label class="zx-label">Repeat new password</label><input class="zx-input" type="password" name="password_confirm" required autocomplete="new-password"></div>
        <div class="sm:col-span-3"><button class="zx-btn zx-btn-primary"><i data-lucide="key-round" class="w-4 h-4"></i>Change password</button></div>
    </form></section>
    <?php card_open('Change sign-in e-mail'); ?>
    <form method="post" class="grid sm:grid-cols-3 gap-4 items-end"><?= csrf_field() ?><input type="hidden" name="action" value="change_email">
        <div><label class="zx-label">New e-mail</label><input class="zx-input" type="email" name="email" required placeholder="new@example.com"></div>
        <div><label class="zx-label">Current password</label><input class="zx-input" type="password" name="current_password" required autocomplete="current-password"></div>
        <div><button class="zx-btn zx-btn-primary"><i data-lucide="mail-check" class="w-4 h-4"></i>Change e-mail</button></div>
    </form></section>
<?php endif;

layout_foot($admin);
