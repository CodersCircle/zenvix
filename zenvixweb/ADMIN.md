# Zenvix Web – Administration & Hosting Guide

A lightweight, high-performance website and administration suite for Zenvix.

---

## 1. System Requirements

- **PHP 8.0+** with the following standard extensions enabled:
  - `pdo_mysql` (for MySQL / MariaDB) or `pdo_sqlite` (for zero-config SQLite mode)
  - `openssl` (for secure session encryption and SMTP SSL/TLS communication)
  - `fileinfo` (for MIME-type validation on installer and asset uploads)
- **Web Server**: Apache, LiteSpeed, or Nginx.
- **Upload Limit**: Recommended `upload_max_filesize = 300M` and `post_max_size = 300M` in `php.ini` to support direct `.exe` installer uploads.

---

## 2. Quick Deployment

1. **Upload Files**: Upload the entire `zenvixweb` repository contents to your hosting directory (e.g. `public_html` or a subdomain folder).
2. **Set Permissions**: Ensure `data/` and `assets/uploads/` are writable by PHP (`chmod 755` or `chmod 775`).
3. **Configure Database**:
   - Copy `includes/config.sample.php` to `includes/config.php`.
   - Fill in your MySQL credentials (or leave as SQLite mode).
   - Tables (`zx_*`) are created automatically on the first visit - no SQL import needed. The first admin comes from `admin_email` / `admin_password` in `config.php`.
4. **Access Admin Panel**: Visit `https://your-domain.com/admin/` and sign in.

---

## 2b. Signing in

- Open `/admin/` and sign in with **e-mail + password**.
- The first admin is created automatically from `admin_email` / `admin_password` in `includes/config.php` (only if no admin exists yet; only a hash is stored).
- **Change the starter password straight away** (Admin -> My profile -> Change password). The panel shows a red warning while a common password such as `password` is in use.
- 5 wrong passwords lock an account for 15 minutes (10 per IP). The same error is shown for unknown e-mails and wrong passwords.
- **Forgot password?** A 6-digit code is e-mailed (10 minutes, single use) - this needs SMTP, which you set up inside the panel under **Email & SMTP**. Until SMTP works, reset the password in the database instead:
  `UPDATE zx_admins SET password_hash = '<hash>' WHERE email = '...';` with a hash from `php -r "echo password_hash('NewPass#2026', PASSWORD_DEFAULT);"`.
- More admins: **Security -> Admins -> Add admin** (name, e-mail, password).

---

## 3. Database Setup (MySQL & SQLite)

### Option A: MySQL / MariaDB (Recommended for Production)

1. Create a MySQL database and user in your hosting control panel (cPanel, Hostinger hPanel, Plesk, etc.).
2. Tables are created automatically on the first page load (no import needed).
3. Copy `includes/config.sample.php` to `includes/config.php` and edit it:
   ```php
   return [
       'db_driver'      => 'mysql',
       'db_host'        => '127.0.0.1', // or localhost
       'db_port'        => 3306,
       'db_name'        => 'your_db_name',
       'db_user'        => 'your_db_user',
       'db_pass'        => 'your_db_password',
       'admin_email'    => 'admin@zenvix.com',
       'admin_password' => 'your_admin_password',
   ];
   ```

### Option B: SQLite (Zero Configuration)

If no MySQL database is configured (or `'db_driver' => 'sqlite'`), the system automatically initializes an embedded SQLite database inside `data/zenvix.sqlite` with WAL mode enabled.

---

## 4. Key Features & Administration

### A. Direct `.exe` Installer Upload
- Go to **Admin Panel** -> **Website content** -> **Download**.
- You can upload new `.exe` installation files directly from your computer (up to 250 MB).
- When a file is uploaded, the download link automatically points to `assets/uploads/Your-Setup.exe` and updates the file size automatically (e.g., `73 MB`).
- This permanently avoids broken external GitHub raw download links.

### B. Theme Management (Light / Dark / System)
- **Main Website**: Defaults to **Light Mode** for all first-time visitors (`data-theme="light"`).
- Visitors can toggle between **Light**, **Dark**, and **System** themes via the navbar dropdown; the preference is saved in `localStorage`.
- **Admin Panel**: Features its own independent theme switcher in the admin header bar (supports Light, Dark, and System).

### C. Donations
- **Admin Panel** -> **Donations**: UPI ID (the site draws the QR code, or upload your bank's QR), Copy button, "Pay with UPI app" on phones, and links for PayPal / Razorpay / GitHub Sponsors and similar.
- The site never shows made-up supporters or amounts. Anything shown as a supporter must be a real one you added.

### D. Legal & Policies Editor
- Go to **Admin Panel** -> **Legal & Policies**.
- Edit **Terms of Service**, **Privacy Policy**, and **User Agreement** directly in the browser.
- Updates are saved instantly both to the database and to the static documents in `/legal/`.

### E. Test Email & SMTP Delivery
- Go to **Admin Panel** -> **Email & SMTP**.
- Enter recipient email address.
- Select from 4 email templates:
  1. **Standard SMTP Test** (Verifies server connection)
  2. **Thank You / Donation Receipt** (Branded supporter email)
  3. **OTP Security Code** (Login verification format)
  4. **Normal / Custom Message**
- Test button dispatches the email using your configured SMTP credentials with full error diagnostics.

---

## 5. Web Server Configuration

### Apache / LiteSpeed
`.htaccess` files are pre-configured to:
- Restrict direct access to `data/`, `includes/`, and sensitive files.
- Prevent PHP script execution inside `assets/uploads/`.

### Nginx
Add these location directives to your server block:
```nginx
location ~ ^/demo/([a-z0-9-]+)/?$ { rewrite ^/demo/([a-z0-9-]+)/?$ /api/demo.php?d=$1 last; }
location ~ ^/(data|includes)/ {
    deny all;
}
location ~ /\.(?!well-known) {
    deny all;
}
location ^~ /assets/uploads/ {
    location ~ \.(php|phtml|phar|html?|svg|js)$ {
        deny all;
    }
}
```

---

## 6. SMTP Provider Settings

| Provider | Host | Port | Encryption | Notes |
|---|---|---|---|---|
| **Hostinger** | `smtp.hostinger.com` | `465` | SSL | Use full mailbox address and password |
| **Gmail / Workspace** | `smtp.gmail.com` | `587` | STARTTLS | Requires Google 2-Step Verification + App Password |
| **Zoho Mail (India)** | `smtppro.zoho.in` | `465` | SSL | Requires Zoho App-Specific Password |
| **Brevo** | `smtp-relay.brevo.com` | `587` | STARTTLS | Free 300 emails/day with API SMTP key |

---

## 7. Security Architecture

- **Hashed Credentials**: Passwords use native `bcrypt` (`PASSWORD_DEFAULT`).
- **CSRF Protection**: All administrative actions require valid one-time anti-CSRF tokens.
- **Upload Safety**: Uploaded `.exe` and media files are stored with sanitized names and MIME-type verification, and script execution is blocked in upload folders.
- **Rate Limiting**: Integrated brute-force mitigation on authentication attempts.

---

## 8. Keep secrets out of git

`includes/config.php`, `data/` and `assets/uploads/` are git-ignored. Never commit database dumps that contain admin hashes or SMTP settings (the repository is public).

---

## 9. Admin panel on its own domain (e.g. admin.example.com)

One upload is enough - both domains use the same files:

1. Upload the whole `zenvixweb` folder (for example to `/home/user/zenvix`).
2. Website domain (`www.example.com`): document root = `/home/user/zenvix`.
3. Admin domain (`admin.example.com`): document root = `/home/user/zenvix/admin`.
4. In `includes/config.php` set `'site_url' => 'https://www.example.com'` so the admin loads logos and links from the website.
5. Use HTTPS on both. Sessions are per domain, so you sign in on the admin domain only.

Deploying from the Zenvix app: **Deployment -> Deploy to Server -> What to upload** lets you send the whole project or one folder, and "Leave out a folder" skips folders such as `admin`. Make one deployment per folder when the pieces go to different servers.

## Live demos

Admin -> **Live demos** sets how many days a project can stay live (default 10) and how many projects a user can have live at once (default 2).
The app reaches this site through `DemoShareService.DefaultServiceUrl` (or `config\share.json` `{"serviceUrl": "https://your-domain"}` in the Zenvix folder).
Shared links look like `https://your-domain/demo/<project-name>` and forward visitors to the running tunnel.
