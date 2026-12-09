# ZENVIX: Feature List and How It Works

Reference for building a Flutter version of Zenvix. Written from the Zenvix **v1.1.4** source code and the
installed app. Screenshots are in [`screenshots/`](screenshots/).

- **What it is:** a Windows desktop "local web-dev operating system" (like XAMPP / Laragon / Laravel Herd).
  It downloads and runs Nginx, Apache, PHP, MySQL and friends for you, gives every project a local domain
  with HTTPS, and adds deployment, load balancing and an API tester on top.
- **Publisher / licence:** Coders Circle, MIT licence.
- **Stack today:** C# / .NET 8, WPF, MVVM (CommunityToolkit.Mvvm), dependency injection
  (`Microsoft.Extensions.DependencyInjection`), Serilog logging, xUnit tests. The UI uses its own
  design system (`DesignSystemResources.xaml`, Commissioner font).
- **Platform:** Windows 10/11 x64 only. Standalone installer (Inno Setup) plus a Microsoft Store (MSIX) edition.

---

## 1. Screens (sidebar order)

| # | Screen | Screenshot |
|---|---|---|
| 1 | Dashboard | `screenshots/01-dashboard.jpg` |
| 2 | Websites | `screenshots/02-websites.jpg` |
| 3 | Deployment (Share Demo / Deploy to Server) | `03-deployment-share-demo.jpg`, `12-deployment-deploy-to-server.jpg` |
| 4 | Databases | `04-databases.jpg` |
| 5 | Services | `05-services-top.jpg`, `06-services-databases-developer.jpg` |
| 6 | Auto Scaling | `07-auto-scaling.jpg` |
| 7 | API Testing | `08-api-testing.jpg` |
| 8 | Logs | `09-logs.jpg` |
| 9 | Settings | `10-settings-profile-and-updates.jpg`, `11-settings-php-extensions.jpg` |
| - | New Project wizard (3 steps) | `13-new-project-wizard-step1.jpg`, `14-new-project-wizard-step2-mobile.jpg` |

Shell layout (every screen): left sidebar (logo, version, 9 items) + top bar with 4 status tiles
(System status, CPU, Memory, Health monitor), an "updates available" pill and a profile avatar (initials,
e.g. `JS`). Closing the window hides Zenvix to the **system tray**; services keep running. A tray flyout
shows services and an **Exit Zenvix** action. UI scale is saved in `config/ui.json` (handles 125% Windows scaling).

---

## 2. Features by screen

### 2.1 Dashboard
- **Active Services** list: Nginx (port 80), Apache (8080), MySQL (3307), Mailpit SMTP (1025, web UI 8025).
  Each row: coloured status dot, version, port, **START/STOP**. Mailpit also has **Send Test** (sends a test mail).
- **Quick Actions:** *Stop All*, *Flush DNS*, *Trust SSL* (trust the local certificate authority), *Clear Cache*.
- **Runtime Activity:** live feed ("update(s) available", "Startup scan complete", ...).
- Status tiles update from real system metrics (CPU %, memory).

### 2.2 Websites (projects)
- A card per project: name, domain (`name.zenvix`), status (Stopped / Starting / Running / Error), **SSL toggle**,
  PHP version chip, framework icon, a row of 4 shortcut icons (folder, code, terminal and browser look-alikes; check the source for exact actions),
  **START / Remove / delete**.
- **New Project wizard** (3 steps): pick a category, then a technology, then name / folder / options.
  - Categories: Website, Mobile App, Admin Panel, API Backend, Static Site, Import Project.
  - Mobile App choices: **Flutter**, React Native, Ionic.
  - Project types in code: Laravel, WordPress, PHP, NodeJS, Static, Vite, React, Vue, Flutter, ReactNative, Ionic.
- Projects can be **scanned** from the `projects` folder and **imported** from any folder.
- Per project: PHP version, public directory (e.g. `public` for Laravel), admin path (`/admin`, `/wp-admin`) with
  stored admin e-mail / password, notes, SSL diagnostics.
- Dev-server projects (Node / Vite / Flutter / Expo / Ionic) run their own command in a separate console window
  (so hot reload and QR codes stay visible) on an assigned port; PHP projects are served by Nginx.

### 2.3 Deployment
Two tabs.
1. **Share Demo (Free):** one button per project. Starts the site, opens a free **Cloudflare quick tunnel**
   (`cloudflared`) and shows a public `https://...trycloudflare.com` link with *Copy link / Open / Stop sharing*.
   No account or router set-up. Limits (default **10 days per project, 2 live demos at a time**) can be changed
   from the Zenvix admin website (`zenvixweb`). Expired demos stop themselves. The tunnel serves a separate
   loopback-only vhost that hides dot-files (`.env`).
2. **Deploy to Server:** saved deployment profiles.
   - **SSH / SFTP:** uploads only changed files, runs post-deploy commands over SSH, remembers the server's
     host fingerprint, password or private-key login.
   - **Git:** connects the project to a remote (GitHub / GitLab / Bitbucket / own server) using the installed `git`
     and pushes with a commit message.
   - Choose the local folder, upload only one sub-folder, leave out folders (`.git`, `node_modules`, `.env`, ... by default),
     remote path, test connection, cancel, activity log.

### 2.4 Databases
- **Database Manager:** database instances (e.g. "MySQL Dev", port 3307) with *START/STOP, phpMyAdmin, Config, Logs, Remove*
  and **+ Add Instance**.
- Engines in code: MariaDB, MySQL, PostgreSQL, SQLite, MongoDB, Redis, Meilisearch (local) and Supabase, Firebase,
  PlanetScale, Neon (cloud shortcuts). Web panels: phpMyAdmin (MySQL/MariaDB), pgAdmin, Mongo Express, RedisInsight, Adminer.
- **Free cloud databases** list (new in 1.1.4): MongoDB Atlas, Supabase, Neon, Firebase, Aiven, Turso, Cloudflare D1,
  Upstash, each with an **Open** button to the sign-up page.
- **Old XAMPP/WAMP/Laragon data:** Zenvix quietly copies databases from other local MySQL servers into its own MySQL
  (never overwrites, keeps a `.sql` backup in `backups/`) and re-points projects, so data survives uninstalling XAMPP.

### 2.5 Services ("Stack Infrastructure")
Grouped cards, each service with version, port, RAM, uptime, **Config**, **Logs**, **START/STOP**:
- **Web servers:** Nginx, Apache.
- **Runtimes:** PHP-FPM, Node.js, Vite.
- **Databases:** MariaDB, MySQL, PostgreSQL, MongoDB, Redis.
- **Developer:** Mailpit, Queue Workers, Scheduler (Laravel queue / schedule).
- Start/stop all, auto-start flag, restart attempts, port-in-use detection.

### 2.6 Auto Scaling and Load Balancing
- Every PHP or Node project gets its **own local Nginx load balancer** on `127.0.0.1:18080+` in front of N instances
  (extra `php-cgi` workers, or the Node dev command with `PORT=...`).
- Panel shows instances (`0 / 5`), requests per second, average CPU, RAM, utilisation, instance monitoring and a
  scaling-events log.
- **Configuration:** min instances (default 1), max (5), capacity per instance (60 requests/minute), auto-scaling on/off.
- **Traffic simulation:** generate requests per second against the balancer to watch it scale.
- Rule: add instances when requests/minute exceed capacity or CPU is over 75%; remove after a 30-second cool-down;
  replace crashed instances.

### 2.7 API Testing (Postman-style)
- Methods, URL with `{{variables}}`, **Params / Headers / Body / Auth / Settings** tabs.
- Body kinds: None, JSON, form-data, x-www-form-urlencoded, Text, XML, HTML, JavaScript.
  Auth: None, Bearer, API key, Basic.
- **Environments** (e.g. "Local") with variables, **Collections**, **History**, Save, **cURL** import/export.
- Response tabs: **Body, Raw, Headers, Cookies, Request**; shows final URL after redirects, binary responses can be saved.
- Settings: follow redirects, verify TLS (Zenvix's own local certificates are always accepted).
- Stored in `config/api-testing.json`.

### 2.8 Logs
- Left: list of daily log files (`logs/zenvixYYYYMMDD.log`) and per-service logs, with a search box.
- Right: dark log viewer with text filter, level filter (All / errors / warnings), auto-reload, Copy, Open folder,
  line count, and counters for errors and warnings.

### 2.9 Settings
- **Developer Profile:** username, first name, last name, live avatar preview (initials; `John Smith` is `JS`, `John` alone is `JO`).
- **Zenvix version:** pick any released build to update or roll back.
- **Services and Updates:** for **PHP, Composer, Node.js (LTS), Git, Flutter SDK** (and project packages such as Laravel,
  Filament, Livewire) it shows the version *inside Zenvix* and the one *on your system*, with a version picker,
  **Update** (Zenvix's copy) and **Update system** (your own install). *Check now* re-scans.
- **PHP extensions:** checkbox list (bz2, curl, gd, intl, mbstring, mysqli, openssl, pdo_mysql, pgsql, sqlite3, zip, ...)
  saved to `config/php-extensions.json` and written into `php.ini`.

---

## 3. How it works (the core)

### 3.1 Folder layout (standalone install, `C:\Zenvix`)
```
C:\Zenvix\
  Zenvix.exe                 single-file, self-contained app
  runtime-manifest.json      what to download (name, version, URL, binary path)
  Assets\  tools\            icons; phpMyAdmin, Adminer, pgAdmin, Mongo Express, RedisInsight packages
  runtimes\                  nginx\1.26.0  apache\2.4.71  phpfpm\8.x  mysql\9.7.0  mailpit  cloudflared ...
  sdk\                       composer, node, git, flutter, php-cli.ini (Zenvix-managed developer tools)
  projects\                  default place for new projects
  data\mysql\                database files
  containers\                data of container instances
  ssl\                       ZenvixRootCA.pfx / .crt  and  certs\<domain>\server.crt + server.key
  config\                    all settings (JSON) + generated\ (Nginx / Apache / MySQL config files)
  logs\  backups\  cache\downloads\
```
Everything lives in one folder, so nothing is installed on the PC. The **Store edition** uses `C:\ZenvixData` for data
because a packaged app cannot write to its own folder.

### 3.2 Config files (`config\*.json`)
| File | Holds |
|---|---|
| `projects.json` | list of websites (Id, Name, Domain, LocalPath, PhpVersion, Type, SslEnabled, PublicDir, DevCommand, DevPort, AdminPath, ...) |
| `deployments.json` | deploy profiles (SSH or Git, host, port, user, auth mode, paths, excludes, fingerprint) |
| `scaling.json` | per-project balancer port, min / max / capacity, auto on/off |
| `containers.json` | container specs |
| `api-testing.json` | collections, environments, history |
| `demo-shares.json` | install id, first-shared dates, last demo limits |
| `imported-databases.json` | which old databases were already copied |
| `php-extensions.json`, `php-version.txt`, `ui.json` | PHP extensions, active PHP, UI scale |

### 3.3 Runtime download and install (`runtime-manifest.json`)
10 entries; each has `Version`, `DownloadUrl`, `IsDefault`, `RelativeBinaryPath`:
Nginx 1.26.0, Apache 2.4.71, PHP 8.5.0 (default) and 8.3.6, MySQL 9.7.0, Mailpit 1.15.0, Redis 5.0.14, MariaDB 11.4.4,
PostgreSQL 16.6, MongoDB 7.0.15. `RuntimeInstaller` downloads the zip into `cache\downloads`, unpacks it
under `runtimes\`, and `RuntimeLocator` finds the best binary. Apache's URL is read live from apachelounge.com.

### 3.4 Default ports
| Service | Port | Service | Port |
|---|---|---|---|
| Nginx | 80 (443 for SSL) | MySQL (Zenvix) | 3307 |
| Apache | 8080 | MariaDB | 3306 |
| PHP-FPM (php-cgi) | 9000 + 3 extra workers | PostgreSQL | 5432 |
| Node / Vite | 3000 / 5173 | MongoDB / Redis | 27017 / 6379 |
| Mailpit SMTP / web | 1025 / 8025 | Auto-scaling balancers | 18080+ |
| Containers (MySQL, MariaDB, PG, Redis, Mongo, Mailpit) | 3310, 3320, 5433, 6380, 27018, 1030 (web 8030) | | |

phpMyAdmin is served by the running web server at `http://localhost:<port>/phpmyadmin/`.

### 3.5 What happens when you start a project
1. `WebsiteOrchestrator.DeployWebsiteAsync` is called for the project.
2. **Domain:** `HostsManager` adds `127.0.0.1  name.zenvix` inside a marked block of
   `C:\Windows\System32\drivers\etc\hosts` (needs administrator rights).
3. **SSL (optional):** `SSLManager` creates a root CA once (`CN=Zenvix Local Development Root CA`, saved as a
   password-protected `.pfx`) and signs a 1-year certificate for the domain (RSA, SHA-256, subject alternative name).
   *Trust SSL* adds the root CA to the Windows trusted roots, so browsers show a green lock.
4. **Config:** `RuntimeConfigGenerator` writes a vhost into `config\generated` (`listen 80;` or `listen 443 ssl;`,
   `server_name`, `root`, `location ~ \.php$ { fastcgi_pass php_pool; ... }`) and a `php_pool` upstream listing every
   running `php-cgi` worker port.
5. **Services:** `ServicesOrchestrator` starts what is needed: PHP-FPM (one `php-cgi` plus 3 extra workers, because
   `php-cgi` serves one request at a time), Nginx or Apache, MySQL (it also checks the project's `.env` DB port and
   creates the database), and reloads Nginx.
6. **Health check:** it requests the site (with `*.zenvix` mapped to loopback) and only marks it **Running** when it answers.
7. State changes flow through `RuntimeStateManager` / `RuntimeStateBridge` to the UI (dashboard, websites, databases
   all stay in sync).

### 3.6 Process safety
- `ProcessOwnership` only treats a process as Zenvix's if its exe lives under the Zenvix folder, so it never kills
  XAMPP's or Herd's `mysqld` / `nginx`.
- `LocalStackConflictResolver` detects XAMPP, WAMP, Laragon, Laravel Herd, MAMP, Local, AMPPS, IIS (`W3SVC`) and
  standalone MySQL services that hold a needed port, and stops them so Zenvix can take over.
- MySQL is stopped with a clean `SHUTDOWN` (not a kill), so the next start takes seconds instead of a crash recovery.
- Single running copy (mutex); crash leftovers from a previous run are cleaned up at start.

### 3.7 Project creation (`ProjectScaffolder`)
Uses each framework's official tool from the Zenvix-managed `sdk\` folder (checking exit codes; never touches a
non-empty folder):
- Laravel: `composer create-project laravel/laravel`
- WordPress: downloads and unpacks the official zip
- React / Vue (plus TypeScript admin variants): `npm create vite@latest`
- Next.js: `create-next-app`
- **Flutter:** `flutter create --org com.zenvix --project-name <dart_name>`
- React Native: `create-expo-app`, dev command `npx expo start --port N`
- Ionic: `ionic start tabs --type=react --capacitor`
- Simple PHP / static: built-in starter templates

`ToolchainManager` downloads PHP CLI, Composer, Node LTS, Git and **Flutter SDK** (about 1.5 GB) into `sdk\` and puts them
on `PATH` for scaffolding and dev servers. Dependencies are installed automatically (Composer needs PHP, Flutter needs Git).

### 3.8 Containers (built-in, no Docker)
`ContainerEngine` runs isolated instances of MySQL, MariaDB, PostgreSQL, Redis, MongoDB and Mailpit, each with its own
version, data folder, port, credentials, log file and optional **memory limit** (a Windows Job Object). It also produces
ready-to-paste Laravel `.env` lines. (The view exists in the code but is not in the 1.1.4 sidebar.)

### 3.9 Updates
- **Zenvix itself:** lists `versions/Zenvix-Setup-V<major><minor><patch>.exe` through the GitHub contents API of
  `CodersCircle/zenvix`, compares versions, downloads the installer and runs it silently
  (`/VERYSILENT /CLOSEAPPLICATIONS /RESTARTAPPLICATIONS /DIR="C:\Zenvix"`). New versions are published as GitHub Releases by a workflow.
- **Tools and packages:** `UpdateService` checks the newest two stable versions of PHP, Node, Composer, Git, Flutter and the
  Laravel / Filament / Livewire packages. Major upgrades link to the official guide instead of auto-updating.

### 3.10 Sharing a demo (internal flow)
Check limits (`DemoShareService`) -> make sure the site and PHP are running -> write a loopback-only `share-<id>.conf`
on a free port -> confirm it answers (never publish a 502) -> start `cloudflared tunnel --url http://127.0.0.1:<port>` ->
read the `https://<random>.trycloudflare.com` URL -> register it with the Zenvix website for the project-named link
(`/demo/<project-name>`, needs the website URL configured) -> show it. A new link can take 1-2 minutes before DNS works.

### 3.11 Code layout (for reading the source)
```
src/
  Zenvix.Core            models (Website, Service, RuntimeServiceInstance, DatabaseInstance) + service interfaces
  Zenvix.Shared          AppPaths (data folders, Store edition detection), logging setup
  Zenvix.Infrastructure  database context (small)
  Zenvix.Runtime         starting / stopping processes: ServicesOrchestrator, ProcessManager, RuntimeInstaller,
                         RuntimeLocator, RuntimeConfigGenerator, DatabaseOrchestrationService, phpMyAdmin & tools
  Zenvix.Modules         features: WebsiteOrchestrator, SSLManager, HostsManager, Deployment (SSH / Git / tunnel / demo),
                         Scaling, Containers, ApiTesting, Toolchain (scaffolder, tool manager, updates), updater
  Zenvix.ViewModels      MVVM view models for every screen + state bridge
  Zenvix.UI              WPF views (xaml), design system, tray icon, App.xaml.cs (dependency injection setup)
  Zenvix.Tests           xUnit tests (74)
```
All services are registered as singletons in `App.xaml.cs`. Data models implement `INotifyPropertyChanged`.

---

## 4. Notes for a Flutter version

These are suggestions taken from how the C# code works, not from an existing Flutter plan.

- **Flutter Windows desktop can do the same job.** Everything above is "run a process, write a config file, read a log":
  `dart:io` `Process.start`, `File`, `HttpClient` / `package:dio` for downloads, `archive` for zips.
- **Keep the same JSON files and field names** (section 3.2) so both apps can read the same `config\` folder.
- **Pieces that need Windows-specific code** (use `dart:ffi` / `win32` package or a small helper exe):
  - editing the `hosts` file and installing a certificate into the trusted store (administrator rights, or per-user store);
  - Windows Job Objects (container memory limits);
  - system tray, hide-to-tray and single instance (`tray_manager`, `window_manager`, a named mutex);
  - reading installed software from the registry (finding other MySQL servers);
  - DPI-aware windows (Flutter handles scaling itself).
- **Certificates:** generating a root CA and signed leaf certificates is possible with `basic_utils` / `pointycastle`, or by shipping
  `openssl.exe` with the app.
- **State model:** the app is basically three observable lists (websites, services, databases) plus a log stream. In Flutter this fits
  Riverpod / Bloc, with one "orchestrator" class per area, the same as the C# modules.
- **Do not copy:** the Store-edition rules (no admin, `.localhost` domains) only matter if you also publish to the Microsoft Store.
- **Design tokens** (see screenshots): light grey page, white rounded cards (radius 12-16), indigo accent (`#5B5BEF`-like), red / green
  status dots, Commissioner font, 9-item left sidebar, 4 status tiles on top.
