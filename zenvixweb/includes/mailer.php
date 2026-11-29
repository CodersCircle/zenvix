<?php
/**
 * Minimal SMTP client (no packages): SSL or STARTTLS, AUTH LOGIN, HTML + text e-mails,
 * plus the branded Zenvix OTP e-mail.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/content.php';

final class SmtpMailer
{
    /** @var resource|null */
    private $sock = null;
    private array $log = [];

    public function __construct(
        private string $host,
        private int $port,
        private string $encryption,   // 'ssl' | 'tls' (STARTTLS) | 'none'
        private string $user,
        private string $pass,
        private string $fromEmail,
        private string $fromName,
        private int $timeout = 15,
    ) {
    }

    public static function fromSettings(): self
    {
        $s = setting('smtp', []);
        return new self(
            (string)($s['host'] ?? ''),
            (int)($s['port'] ?? 587),
            (string)($s['encryption'] ?? 'tls'),
            (string)($s['username'] ?? ''),
            decrypt_secret((string)($s['password'] ?? '')),
            (string)($s['from_email'] ?? ''),
            (string)($s['from_name'] ?? 'Zenvix'),
        );
    }

    public function isConfigured(): bool
    {
        return $this->host !== '' && filter_var($this->fromEmail, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** Sends one e-mail. Throws RuntimeException with the server's reply on failure. */
    public function send(string $to, string $subject, string $html, string $text): void
    {
        if (!$this->isConfigured()) throw new RuntimeException('SMTP is not configured yet (Email & SMTP settings).');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Invalid recipient address.');
        foreach ([$to, $subject, $this->fromEmail, $this->fromName] as $h) {
            if (preg_match('/[\r\n]/', $h)) throw new RuntimeException('Invalid header value.'); // header injection
        }

        $remote = ($this->encryption === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $this->sock = @stream_socket_client($remote, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->sock) throw new RuntimeException("Could not connect to {$this->host}:{$this->port} ($errstr).");
        stream_set_timeout($this->sock, $this->timeout);

        try {
            $this->expect(220);
            $ehloHost = preg_replace('/[^a-z0-9.-]/i', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';
            $ehlo = $this->cmd("EHLO $ehloHost", 250);
            if ($this->encryption === 'tls') {
                $this->cmd('STARTTLS', 220);
                if (!stream_socket_enable_crypto($this->sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new RuntimeException('STARTTLS failed.');
                }
                $ehlo = $this->cmd("EHLO $ehloHost", 250);
            }
            // Log in only when the server offers it (local relays such as Mailpit don't).
            // Log in only when the server offers it (local relays such as Mailpit don't; they answer 502).
            if ($this->user !== '' && preg_match('/^250[ -]AUTH/mi', $ehlo)) {
                $this->cmd('AUTH LOGIN', 334);
                $this->cmd(base64_encode($this->user), 334);
                $this->cmd(base64_encode($this->pass), 235, hide: true);
            }
            $this->cmd('MAIL FROM:<' . $this->fromEmail . '>', 250);
            $this->cmd('RCPT TO:<' . $to . '>', [250, 251]);
            $this->cmd('DATA', 354);
            fwrite($this->sock, $this->message($to, $subject, $html, $text) . "\r\n.\r\n");
            $this->expect(250);
            $this->cmd('QUIT', 221);
        } finally {
            if (is_resource($this->sock)) fclose($this->sock);
            $this->sock = null;
        }
    }

    private function message(string $to, string $subject, string $html, string $text): string
    {
        $boundary = 'zx_' . bin2hex(random_bytes(12));
        $domain = substr(strrchr($this->fromEmail, '@') ?: '@zenvix.local', 1);
        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . $this->encodeHeader($this->fromName) . ' <' . $this->fromEmail . '>',
            'To: <' . $to . '>',
            'Subject: ' . $this->encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($text))
            . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html))
            . "--$boundary--";
        return implode("\r\n", $headers) . "\r\n\r\n" . $body;
    }

    private function encodeHeader(string $v): string
    {
        return preg_match('/[^\x20-\x7E]/', $v) ? '=?UTF-8?B?' . base64_encode($v) . '?=' : $v;
    }

    private function cmd(string $line, int|array $expect, bool $hide = false): string
    {
        fwrite($this->sock, $line . "\r\n");
        $this->log[] = '> ' . ($hide ? '********' : $line);
        return $this->expect($expect);
    }

    private function expect(int|array $codes): string
    {
        $reply = '';
        while (($line = fgets($this->sock, 1024)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break; // last line of a multi-line reply
        }
        $this->log[] = '< ' . trim($reply);
        $code = (int)substr($reply, 0, 3);
        if (!in_array($code, (array)$codes, true)) {
            throw new RuntimeException('SMTP server said: ' . (trim($reply) ?: 'no reply (timeout)'));
        }
        return $reply;
    }
}

// ───────────────────────── branded e-mails ─────────────────────────

/** Zenvix-branded e-mail layout (table-based, inline styles – works in Gmail, Outlook, Apple Mail). */
function branded_email(string $title, string $intro, string $innerHtml, string $footerNote): string
{
    $logo = asset_url((string)c('branding.site_logo', 'assets/logo/zen-logo.png'));
    $site = base_url();
    $year = date('Y');
    return <<<HTML
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light dark"><title>{$title}</title></head>
<body style="margin:0;padding:0;background:#0b1020;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#0b1020;padding:32px 12px;">
<tr><td align="center">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#111735;border:1px solid #232b55;border-radius:18px;overflow:hidden;">
    <tr><td style="background:linear-gradient(135deg,#6366F1 0%,#8B5CF6 55%,#06B6D4 100%);background-color:#6366F1;padding:28px 32px;" align="left">
      <img src="{$logo}" alt="Zenvix" height="34" style="display:block;height:34px;border:0;">
    </td></tr>
    <tr><td style="padding:32px;">
      <h1 style="margin:0 0 10px;font-size:22px;line-height:1.3;color:#F8FAFC;font-weight:700;">{$title}</h1>
      <p style="margin:0 0 24px;font-size:14px;line-height:1.6;color:#94A3B8;">{$intro}</p>
      {$innerHtml}
      <p style="margin:24px 0 0;font-size:12px;line-height:1.6;color:#64748B;">{$footerNote}</p>
    </td></tr>
    <tr><td style="padding:18px 32px;border-top:1px solid #232b55;font-size:11px;color:#64748B;">
      © {$year} Zenvix · <a href="{$site}" style="color:#818CF8;text-decoration:none;">{$site}</a><br>
      This is an automated security e-mail. Please don't reply.
    </td></tr>
  </table>
</td></tr></table>
</body></html>
HTML;
}

function send_otp_email(string $to, string $code, string $purpose, int $minutes): void
{
    $ip = e(client_ip());
    $when = e(date('d M Y, H:i T'));
    $what = match ($purpose) {
        'reset' => 'reset your Zenvix admin password',
        'change_email' => 'confirm this e-mail address for the Zenvix admin panel',
        default => 'sign in to Zenvix',
    };
    $digits = '';
    foreach (str_split($code) as $d) {
        $digits .= '<td style="width:44px;height:54px;background:#0b1020;border:1px solid #2e3770;border-radius:10px;'
            . 'font-size:26px;font-weight:700;color:#F8FAFC;text-align:center;font-family:Consolas,monospace;">' . $d . '</td><td style="width:8px"></td>';
    }
    $inner = <<<HTML
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto 18px;"><tr>{$digits}</tr></table>
<p style="margin:0;text-align:center;font-size:13px;color:#C7D2FE;">This code expires in <strong>{$minutes} minutes</strong> and works only once.</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:24px;background:#0b1020;border-radius:12px;">
  <tr><td style="padding:14px 16px;font-size:12px;line-height:1.7;color:#94A3B8;">
    Requested from IP <strong style="color:#E2E8F0;">{$ip}</strong><br>on {$when}
  </td></tr>
</table>
HTML;
    $html = branded_email('Your verification code', "Use this code to {$what}.", $inner,
        'If you didn\'t request this, you can ignore this e-mail – nothing changes without the code. Never share it with anyone, Zenvix will never ask for it.');
    $text = "Your Zenvix verification code: $code\n\nUse it to $what. It expires in $minutes minutes and works only once.\n"
        . "Requested from IP " . client_ip() . " on " . date('d M Y, H:i T') . ".\n\nIf you didn't request this, ignore this e-mail.";
    SmtpMailer::fromSettings()->send($to, "$code is your Zenvix verification code", $html, $text);
}
