# Zenvix website – admin panel

PHP 8.0+ with `pdo_sqlite`, `openssl` and `fileinfo` (standard on Hostinger, cPanel and most hosts).
No Composer packages, no database server – content is stored in `data/zenvix.sqlite`.

## Deploy

1. Upload the whole `zenvixweb` folder to your web root (e.g. `public_html`).
2. Make `data/` and `assets/uploads/` writable by PHP (755, or 775 on some hosts).
3. Open `https://your-domain/admin/`. You'll see the **setup** page.
4. In your hosting File Manager open `data/setup-key.txt` and copy the key (it exists only until setup is finished).
5. Enter the key, your name, admin e-mail and SMTP details → a code is e-mailed to you → enter it → you're in.

Tip: for the best security, set the environment variable `ZENVIX_DATA_DIR` to a folder **outside** the web root
(e.g. `/home/user/zenvix-data`); otherwise `data/` is protected by `.htaccess`.

### Nginx

`.htaccess` files are Apache/LiteSpeed only. On Nginx add:

```nginx
location ~ ^/(data|includes)/ { deny all; }
location ~ /\.(?!well-known) { deny all; }
location ^~ /assets/uploads/ { location ~ \.(php|phtml|phar|html?|svg|js)$ { deny all; } }
```

## SMTP examples

| Provider | Host | Port | Encryption | Password |
|---|---|---|---|---|
| Gmail / Google Workspace | smtp.gmail.com | 587 | STARTTLS | App Password (needs 2-step verification) |
| Zoho Mail (India) | smtppro.zoho.in | 465 | SSL | App-specific password |
| Hostinger e-mail | smtp.hostinger.com | 465 | SSL | Mailbox password |
| Brevo (free 300/day) | smtp-relay.brevo.com | 587 | STARTTLS | SMTP key |

Use **Email & SMTP → Send test e-mail** after saving.

## Security model

- Passwordless sign-in: 6-digit e-mail code, stored only as an HMAC, valid 10 min (3–30, configurable), single use.
- 5 wrong tries burn a code; 1 code per 60 s per address, 5 per hour per address, 10 per hour per IP;
  an IP is blocked for an hour after 20 wrong codes.
- The sign-in page answers the same for unknown addresses (no admin discovery).
- First admin needs the one-time setup key from the server.
- Sessions: HttpOnly + SameSite=Strict cookies (`__Host-` prefix on HTTPS), new session id on sign-in,
  tied to the browser, 30 min idle / 8 h maximum, "sign out all other sessions".
- CSRF token on every form; Content-Security-Policy, no framing, `no-store` caching on admin pages.
- Uploads: real PNG/JPG/WebP/GIF/ICO only (checked by content), random names, max 2 MB, scripts can't run in `assets/uploads`. SVG is refused (it can contain scripts).
- SMTP password encrypted (AES-256-GCM) with a key in `data/secret.key`.
- Content: HTML is escaped; only `` `code` `` and `**bold**` are formatted; links must be http(s).
- Everything important is in **Security → Activity log**.

Lost access to every admin e-mail? Rename `data/zenvix.sqlite` with your host's File Manager: the setup page
appears again with a new setup key (website content then shows its defaults until you restore the file).
Adding a second admin e-mail in **Security** avoids this.

## Donations

UPI (India): add your UPI ID – the site shows a scannable QR (or upload the QR from your bank app),
a Copy button and a "Pay with UPI app" button on phones.
International: add payment links (PayPal.me, Razorpay Payment Page with international cards enabled,
GitHub Sponsors, Buy Me a Coffee, Ko-fi). Empty links are hidden.
