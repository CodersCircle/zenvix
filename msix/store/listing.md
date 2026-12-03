# Microsoft Store submission: Zenvix

## Product
- Name to reserve: **Zenvix** (if taken, reserve another and pass it as `-DisplayName`)
- Publisher display name: **Coders Circle** (must match the Partner Center account exactly)
- Category: Developer tools
- Device family: Windows desktop, x64, Windows 10 version 2004 (19041) or later
- Privacy policy URL: https://coderscircle.github.io/zenvix/privacy.html (live only after `docs/privacy.html` is pushed)
- Website: https://coderscircle.github.io/zenvix/
- Support: https://github.com/CodersCircle/zenvix/issues
- Licence terms: contents of `LICENSE.txt` (unchanged)

## Description
The dependency notice must stay at the very beginning (Store policy 10.2.4).

> Zenvix downloads and runs separate open-source software that is not included in this package: web servers (Nginx, Apache), PHP, databases (MySQL, MariaDB and others) and developer tools. You choose what to install; an internet connection is needed for those downloads.
>
> Zenvix is a local web development suite for Windows. Build and test PHP, Laravel, WordPress, Node.js and static sites on your own PC.
>
> - Start and stop Nginx, Apache, PHP, MySQL and Mailpit from one dashboard or the system tray
> - Switch PHP versions and turn extensions on or off
> - Create projects with local *.localhost addresses and optional HTTPS
> - Manage databases with phpMyAdmin
> - Test APIs, run per-project load balancing, and deploy over SSH or Git
>
> Microsoft Store edition: local sites use *.localhost addresses, which browsers open without editing the Windows hosts file. Zenvix never asks for administrator rights. Your projects and databases are stored in C:\ZenvixData and are kept if you uninstall the app.

## Short description
Local web development on Windows: Nginx, Apache, PHP, MySQL, phpMyAdmin and more from one dashboard.

## Search terms (maximum 7)
local server, PHP, MySQL, Nginx, Apache, Laravel, web development

## Restricted capability justification: runFullTrust
Zenvix is a .NET 8 WPF desktop application for web developers. It needs full trust to start web, PHP and database servers as normal child processes of the current user, to manage their configuration files, and to show a system tray icon. It does not request elevation, install services or drivers, or edit the hosts file in the Store package.

## Notes for certification
1. No account or login is needed.
2. First run: open the dashboard and start Nginx, PHP and MySQL. Missing components are downloaded from their publishers (list in `runtime-manifest.json` inside the package). Allow a few minutes.
3. Windows Firewall may ask about the downloaded servers. Choosing Cancel still allows local use.
4. Create a project (New Project) and open its *.localhost address in a browser.
5. HTTPS asks Windows to trust a local certificate for the current user only.
6. All data is written to C:\ZenvixData. Deleting that folder removes it after uninstall.

## Age rating
Developer utility: no user-generated content sharing, purchases or ads. Answer the questionnaire accordingly.

## Assets
- Package tiles: generated into `msix/Assets` by `make-assets.ps1`
- Store logo 300x300: `msix/store/store-logo-300x300.png` (made from the 256px icon; a 1024px logo is sharper)
- Screenshots: at least 1 (recommended 4 or more), 1366x768 or larger, taken from the Store edition: dashboard, new project, projects list, API testing, settings

## Checklist before submitting
- [ ] Partner Center developer account and reserved app name
- [ ] Build with the real `-IdentityName` and `-Publisher`
- [ ] Local test: `build-msix.ps1 -Register`, close the standalone Zenvix, start the Store one, start Nginx/PHP/MySQL, create a project with HTTPS
- [ ] Windows App Certification Kit passes (run as administrator)
- [ ] `docs/privacy.html` pushed and reachable
- [ ] Screenshots, description, age rating, pricing (free) filled in
- [ ] Upload `msix/out/Zenvix_<version>_x64.msix`
