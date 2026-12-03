<?php
/**
 * Website content: defaults are the original site copy; anything saved in the admin panel overrides them.
 * Text fields allow `code` and **bold** (see fmt()); everything else is escaped.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function content_defaults(): array
{
    return [
        'seo' => [
            'title' => 'ZENVIX | Premium Local Web Server & Hosting Suite for Windows',
            'description' => 'Zenvix is a professional multi-framework local web hosting OS and developer suite for Windows. Run Nginx, Apache, PHP, MySQL, phpMyAdmin, and Mailpit with zero config.',
        ],
        'download' => [
            'url' => 'https://github.com/CodersCircle/zenvix/raw/main/versions/Zenvix-Setup-V113.exe',
            'version' => '1.1.3',
            'size' => '73 MB',
            'nav_label' => 'Download Setup',
            'hero_label' => 'Download for Windows',
            'cta_label' => 'Download Zenvix Setup for Windows',
            'counter_base' => 437,
        ],
        'hero' => [
            'badge' => 'Exclusively for Windows 10 & 11 • Made in India',
            'title_start' => 'The Next-Gen',
            'title_highlight' => 'Local Web Server Suite',
            'title_end' => 'for Developers',
            'notice' => 'Windows may show "Windows protected your PC" because the installer isn\'t code-signed yet. Click **More info → Run anyway** to install.',
            'subtitle' => 'A professional, state-of-the-art local hosting engine and dev environment orchestrator. Launch Nginx, Apache, PHP-FPM, Databases, and phpMyAdmin in a single click with absolute zero configuration.',
            'explore_label' => 'Explore Features',
        ],
        'features' => [
            'title' => 'Engineered For Pure Performance',
            'subtitle' => 'Everything you need to build, test, and run modern PHP, Laravel, Node.js, and static websites locally.',
            'items' => [
                ['icon' => 'globe', 'title' => 'Multi-Server Runtime', 'text' => 'Instantly switch or simultaneously run high-performance Nginx and Apache servers configured with optimal local headers.'],
                ['icon' => 'code-2', 'title' => 'PHP Version Manager', 'text' => 'Switch seamlessly between multiple pre-configured PHP versions bundled directly with advanced FPM, OPcache, and extensions.'],
                ['icon' => 'database', 'title' => 'Database & phpMyAdmin', 'text' => 'Pre-packaged MySQL database engine and integrated phpMyAdmin accessible instantly at `http://localhost:8080/phpmyadmin/`.'],
                ['icon' => 'mail', 'title' => 'Mailpit Integration', 'text' => 'Never misconfigure real SMTP servers in testing. Captures all outgoing application emails locally with an intuitive web dashboard.'],
                ['icon' => 'shield-check', 'title' => 'One-Click SSL & HTTPS', 'text' => 'Auto-generate fully trusted local SSL certificates for all your local projects. Browse with secure HTTPS seamlessly.'],
                ['icon' => 'zap', 'title' => 'Zero Configuration', 'text' => 'No messy path variables, manually edited config files, or virtual host rules. Click install, click run, and start building.'],
            ],
        ],
        'guide' => [
            'title' => 'Setup Walkthrough',
            'subtitle' => 'Get ZENVIX up and running on your local machine in three quick steps.',
            'steps' => [
                ['title' => 'Run the Wizard Installer', 'text' => 'Download the standalone installer and run the wizard. It sets up files in a secured `C:\Zenvix` directory, creates desktop icons, and configures Windows Services automatically.'],
                ['title' => 'Launch and Start Services', 'text' => 'Open the app control panel. Start NGINX/Apache, PHP, and MySQL from the UI. Runtimes will spin up instantly in secure, isolated sandbox environments.'],
                ['title' => 'Create Projects & Databases', 'text' => 'Access phpMyAdmin directly at `localhost:8080/phpmyadmin/` to create tables. Map directories to automatic local domains instantly.'],
            ],
            'smartscreen_note' => 'If SmartScreen says "Windows protected your PC", click **More info → Run anyway**. It appears for new unsigned apps; Zenvix is open source and code signing is on the way.',
        ],
        'requirements' => [
            'title' => 'Windows System Requirements',
            'text' => 'ZENVIX is built from the ground up strictly using native Win32 controls, NGINX core binaries, and .NET 8.0, guaranteeing extremely fast performance and near-zero memory footprint.',
            'items' => [
                ['label' => 'OS Version', 'value' => 'Windows 10 or Windows 11 (64-bit strictly supported)'],
                ['label' => 'Memory', 'value' => '4GB RAM minimum (runs lightweight on less than 150MB total!)'],
                ['label' => 'Storage', 'value' => '250MB free space (bundles PHP 8.3, Apache, Nginx, SQLite & databases)'],
                ['label' => 'Permissions', 'value' => 'Administrator privileges are recommended during installation to auto-configure hosts files and Windows services.'],
            ],
        ],
        'cta' => [
            'title' => 'Ready to Elevate Your Local Workflow?',
            'text' => 'Download ZENVIX now and say goodbye to complex Vagrant setups, heavy Docker containers, and outdated local stacks.',
        ],
        'footer' => [
            'description' => 'Premium Local Developer OS & Hosting Suite for Windows. Built for high performance, stability, and absolute zero configuration.',
            'copyright' => '© 2026 Zenvix. Built with ❤️ in India for developers worldwide.',
            'github_url' => 'https://github.com/CodersCircle/zenvix',
            'releases_url' => 'https://github.com/CodersCircle/zenvix/releases',
            'issues_url' => 'https://github.com/CodersCircle/zenvix/issues',
        ],
        'donation' => [
            'enabled' => true,
            'title' => 'Support Zenvix',
            'subtitle' => 'Zenvix is free and open source. If it saves you time, a small contribution keeps development going.',
            'upi_id' => '',
            'upi_name' => 'Zenvix',
            'upi_qr' => '',
            'upi_note' => 'Scan with any UPI app – Google Pay, PhonePe, Paytm, BHIM.',
            'methods' => [
                ['name' => 'PayPal', 'url' => '', 'text' => 'Cards & PayPal balance, worldwide'],
                ['name' => 'GitHub Sponsors', 'url' => '', 'text' => 'Monthly or one-time, via GitHub'],
                ['name' => 'Razorpay', 'url' => '', 'text' => 'Cards, UPI & netbanking (international cards supported)'],
            ],
            'disclaimer' => 'Contributions are voluntary support for an open-source project. They are non-refundable and do not buy a product, service or tax benefit.',
        ],
        'branding' => [
            'site_logo' => 'assets/logo/zen-logo.png',
            'admin_logo' => 'assets/logo/zen-logo.png',
            'favicon' => 'assets/Icons/favicon.ico',
        ],
    ];
}

/** Defaults merged with saved content (lists are replaced as a whole, so items can be removed). */
function content(): array
{
    static $merged = null;
    if ($merged !== null) return $merged;
    $merged = content_defaults();
    try {
        foreach ($merged as $section => $values) {
            $saved = setting('content.' . $section);
            if (is_array($saved)) $merged[$section] = array_replace($values, $saved);
        }
    } catch (Throwable $ex) {
        error_log('Zenvix content: ' . $ex->getMessage()); // site still renders with defaults
    }
    return $merged;
}

function c(string $path, mixed $default = ''): mixed
{
    $v = content();
    foreach (explode('.', $path) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return $default;
        $v = $v[$k];
    }
    return $v;
}

/** Lucide icon names offered in the admin for feature cards. */
function feature_icons(): array
{
    return ['globe', 'code-2', 'database', 'mail', 'shield-check', 'zap', 'server', 'cpu', 'rocket', 'lock', 'terminal',
        'layers', 'git-branch', 'cloud', 'box', 'gauge', 'monitor', 'settings', 'sparkles', 'refresh-cw', 'folder', 'package'];
}
