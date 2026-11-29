<?php require_once __DIR__ . '/includes/site.php'; ?>
<!DOCTYPE html>
<html lang="en" data-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e(c('seo.title')) ?></title>
    <meta name="description" content="<?= e(c('seo.description')) ?>">
    <link rel="icon" href="<?= e(c('branding.favicon')) ?>">
    <script>
        (function() {
            var t = localStorage.getItem('zenvix_theme') || 'light';
            var active = (t === 'system') ? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : t;
            document.documentElement.setAttribute('data-theme', active);
            document.documentElement.setAttribute('data-theme-mode', t);
        })();
    </script>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <!-- Lucide Icons -->
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="assets/css/support.css">
</head>

<body>

    <!-- Background Gradients -->
    <div class="glow-bg">
        <div class="glow-circle glow-violet"></div>
        <div class="glow-circle glow-cyan"></div>
    </div>

    <!-- Header Navigation -->
    <header class="navbar" id="site-header">
        <div class="nav-container">
            <a href="./" class="brand-logo" id="logo-link">
                <img src="<?= e(c('branding.site_logo')) ?>" alt="Zenvix Logo" class="nav-logo-img">
                <span class="india-badge">
                    <span class="india-flag-dots">
                        <span class="india-dot saffron"></span>
                        <span class="india-dot white"></span>
                        <span class="india-dot green"></span>
                    </span>
                    Made in India
                </span>
            </a>
            <nav class="nav-menu" id="main-navigation">
                <a href="#features" class="nav-item">Features</a>
                <a href="versions.php" class="nav-item">Versions</a>
                <?php if (donation_visible()): ?><a href="#support" class="nav-item nav-support"><i data-lucide="heart"></i> Support</a><?php endif; ?>
            </nav>
            <div class="nav-actions">
                <!-- Theme Switcher (Light Default) -->
                <div class="theme-toggle-wrapper">
                    <button type="button" class="theme-toggle-btn" id="theme-toggle-btn" aria-label="Toggle theme" title="Theme (Light / Dark / System)">
                        <i data-lucide="sun" class="theme-icon theme-icon-sun"></i>
                        <i data-lucide="moon" class="theme-icon theme-icon-moon"></i>
                    </button>
                    <div class="theme-dropdown" id="theme-dropdown">
                        <button type="button" class="theme-option" data-theme="light"><i data-lucide="sun"></i> Light</button>
                        <button type="button" class="theme-option" data-theme="dark"><i data-lucide="moon"></i> Dark</button>
                        <button type="button" class="theme-option" data-theme="system"><i data-lucide="monitor"></i> System</button>
                    </div>
                </div>

                <!-- Combined Single Pill arranged in Column -->
                <div class="nav-stats-pill" id="nav-stats-pill">
                    <span class="pill-col-top">Latest <strong class="zx-version">v<?= e(c('download.version')) ?></strong></span>
                    <span class="pill-col-bottom"><span class="pulse-green-dot"></span><strong id="download-counter"><?= number_format((int)c('download.counter_base')) ?></strong> Downloads</span>
                </div>

                <!-- Download button kept in last position -->
                <div class="nav-download-wrapper">
                    <a href="<?= e(c('download.url')) ?>"
                        class="btn btn-primary btn-sm" id="nav-download-btn" download>
                        <i data-lucide="download"></i> <?= e(c('download.nav_label')) ?>
                    </a>
                    <span class="os-warning">Only for Windows</span>
                </div>
            </div>
        </div>
    </header>

    <!-- Hero Section -->
    <section class="hero-section" id="hero">
        <div class="hero-container">
            <div class="hero-badge">
                <span class="badge-dot"></span> <?= e(c('hero.badge')) ?>
                <span class="india-flag-dots" style="margin-left: 6px; margin-right: 0;">
                    <span class="india-dot saffron"></span>
                    <span class="india-dot white"></span>
                    <span class="india-dot green"></span>
                </span>
            </div>
            <h1 class="hero-title">
                <?= e(c('hero.title_start')) ?> <span class="gradient-text"><?= e(c('hero.title_highlight')) ?></span> <?= e(c('hero.title_end')) ?>
            </h1>
            <div class="hero-badge hero-badge-green">
                <span class="badge-dot"></span>
                <span><?= fmt(c('hero.notice')) ?></span>
            </div>
            <p class="hero-subtitle"><?= fmt(c('hero.subtitle')) ?></p>
            <div class="hero-ctas">
                <div class="hero-download-wrapper">
                    <a href="<?= e(c('download.url')) ?>"
                        class="btn btn-primary btn-lg btn-glow" id="hero-download-btn" download>
                        <i data-lucide="download"></i> <?= e(c('download.hero_label')) ?> <span class="btn-meta">(<?= e(c('download.size')) ?>)</span>
                    </a>

                    <span class="os-warning">Only for Windows</span>
                </div>
                <a href="#features" class="btn btn-secondary btn-lg" id="hero-explore-btn">
                    <?= e(c('hero.explore_label')) ?> <i data-lucide="arrow-right"></i>
                </a>
            </div>

            <!-- Dashboard Mockup Window -->
            <div class="mockup-wrapper">
                <div class="mockup-window">
                    <div class="window-header">
                        <div class="header-left">
                            <span class="window-icon"><span class="logo-dot small"></span></span>
                            <span class="window-title">ZENVIX - Development Studio</span>
                        </div>
                        <div class="window-controls">
                            <span class="control-btn control-minimize"><i data-lucide="minus"></i></span>
                            <span class="control-btn control-maximize"><i data-lucide="square"></i></span>
                            <span class="control-btn control-close" id="main-window-close"><i
                                    data-lucide="x"></i></span>
                        </div>
                    </div>
                    <div class="window-body">
                        <!-- Sidebar Mockup -->
                        <div class="mockup-sidebar">
                            <div class="sidebar-item active" data-target="dashboard"><i
                                    data-lucide="layout-dashboard"></i> Dashboard</div>
                            <div class="sidebar-item" data-target="websites"><i data-lucide="globe"></i> Websites</div>
                            <div class="sidebar-item" data-target="databases"><i data-lucide="database"></i> Databases
                            </div>
                            <div class="sidebar-item" data-target="services"><i data-lucide="sliders"></i> Services
                            </div>
                            <div class="sidebar-item" data-target="shell"><i data-lucide="terminal"></i> Shell</div>
                        </div>
                        <!-- Content Mockup -->
                        <div class="mockup-content">
                            <div class="mockup-topbar">
                                <div class="topbar-status"><span class="status-indicator online"></span> System Running
                                </div>
                                <div class="topbar-user"><span class="user-avatar">CC</span> Coders Circle</div>
                            </div>

                            <!-- PAGE: DASHBOARD -->
                            <div class="mockup-page active" id="page-dashboard">
                                <div class="mockup-dashboard-cards">
                                    <div class="dashboard-card card-glow">
                                        <div class="card-icon"><i data-lucide="cpu" class="text-violet"></i></div>
                                        <div class="card-details">
                                            <h4>NGINX Engine</h4>
                                            <p>Port 80 • Active</p>
                                        </div>
                                        <div class="item-controls">
                                            <span class="badge badge-success">Running</span>
                                            <span class="toggle-btn active"><span class="toggle-dot"></span></span>
                                        </div>
                                    </div>
                                    <div class="dashboard-card card-glow">
                                        <div class="card-icon"><i data-lucide="server" class="text-cyan"></i></div>
                                        <div class="card-details">
                                            <h4>PHP 8.3-FPM</h4>
                                            <p>Global Dev Version</p>
                                        </div>
                                        <div class="item-controls">
                                            <span class="badge badge-success">Running</span>
                                            <span class="toggle-btn active"><span class="toggle-dot"></span></span>
                                        </div>
                                    </div>
                                    <div class="dashboard-card card-glow">
                                        <div class="card-icon"><i data-lucide="database" class="text-indigo"></i></div>
                                        <div class="card-details">
                                            <h4>MySQL Engine</h4>
                                            <p>Port 3306 • Secured</p>
                                        </div>
                                        <div class="item-controls">
                                            <span class="badge badge-success">Running</span>
                                            <span class="toggle-btn active"><span class="toggle-dot"></span></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- PAGE: WEBSITES -->
                            <div class="mockup-page" id="page-websites" style="display: none;">
                                <div class="page-header">
                                    <h3>Active Workstations</h3>
                                    <span class="btn btn-primary btn-xs"><i data-lucide="plus"></i> Add Site</span>
                                </div>
                                <div class="mockup-list">
                                    <div class="list-item">
                                        <div class="item-info">
                                            <div class="item-title">laravel-blog.test</div>
                                            <div class="item-subtitle">C:\Zenvix\projects\laravel-blog</div>
                                        </div>
                                        <div class="item-controls">
                                            <button class="btn btn-secondary btn-xs btn-view-site"
                                                data-site="laravel-blog.test"><i data-lucide="eye"
                                                    style="width:12px; height:12px; margin-right:4px; vertical-align:middle; display:inline-block;"></i>
                                                View</button>
                                            <span class="badge badge-success">HTTPS Active</span>
                                        </div>
                                    </div>
                                    <div class="list-item">
                                        <div class="item-info">
                                            <div class="item-title">react-dashboard.test</div>
                                            <div class="item-subtitle">Port 3000 • Proxy -> Node.js</div>
                                        </div>
                                        <div class="item-controls">
                                            <button class="btn btn-secondary btn-xs btn-view-site"
                                                data-site="react-dashboard.test"><i data-lucide="eye"
                                                    style="width:12px; height:12px; margin-right:4px; vertical-align:middle; display:inline-block;"></i>
                                                View</button>
                                            <span class="badge badge-success">Online</span>
                                        </div>
                                    </div>
                                    <div class="list-item">
                                        <div class="item-info">
                                            <div class="item-title">wordpress-store.test</div>
                                            <div class="item-subtitle">Apache Server • PHP 8.2</div>
                                        </div>
                                        <div class="item-controls">
                                            <button class="btn btn-secondary btn-xs btn-view-site"
                                                data-site="wordpress-store.test"><i data-lucide="eye"
                                                    style="width:12px; height:12px; margin-right:4px; vertical-align:middle; display:inline-block;"></i>
                                                View</button>
                                            <span class="badge badge-success">HTTPS Active</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- PAGE: DATABASES -->
                            <div class="mockup-page" id="page-databases" style="display: none;">
                                <div class="page-header">
                                    <h3>Database Engines</h3>
                                    <span class="btn btn-secondary btn-xs"><i data-lucide="external-link"></i>
                                        phpMyAdmin</span>
                                </div>
                                <div class="mockup-list">
                                    <div class="list-item">
                                        <div class="item-info">
                                            <div class="item-title">mysql_core_db</div>
                                            <div class="item-subtitle">MySQL 8.0 • 3 Tables • 4.2 MB</div>
                                        </div>
                                        <span class="badge badge-success">Running</span>
                                    </div>
                                    <div class="list-item">
                                        <div class="item-info">
                                            <div class="item-title">laravel_blog_db</div>
                                            <div class="item-subtitle">MySQL 8.0 • 18 Tables • 12.8 MB</div>
                                        </div>
                                        <span class="badge badge-success">Running</span>
                                    </div>
                                    <div class="list-item">
                                        <div class="item-info">
                                            <div class="item-title">local_sqlite.db</div>
                                            <div class="item-subtitle">SQLite 3 • Embedded File • 512 KB</div>
                                        </div>
                                        <span class="badge badge-success">Connected</span>
                                    </div>
                                </div>
                            </div>

                            <!-- PAGE: SERVICES -->
                            <div class="mockup-page" id="page-services" style="display: none;">
                                <div class="page-header">
                                    <h3>Background Services</h3>
                                </div>
                                <div class="mockup-list mini-list">
                                    <div class="list-item mini">
                                        <div class="item-title">NGINX Web Server</div>
                                        <div class="item-controls">
                                            <span class="badge badge-success">Running</span>
                                            <span class="toggle-btn active"><span class="toggle-dot"></span></span>
                                        </div>
                                    </div>
                                    <div class="list-item mini">
                                        <div class="item-title">Apache Web Server</div>
                                        <div class="item-controls">
                                            <span class="badge badge-muted">Stopped</span>
                                            <span class="toggle-btn"><span class="toggle-dot"></span></span>
                                        </div>
                                    </div>
                                    <div class="list-item mini">
                                        <div class="item-title">PHP 8.3 FastCGI</div>
                                        <div class="item-controls">
                                            <span class="badge badge-success">Running</span>
                                            <span class="toggle-btn active"><span class="toggle-dot"></span></span>
                                        </div>
                                    </div>
                                    <div class="list-item mini">
                                        <div class="item-title">Mailpit Capture Engine</div>
                                        <div class="item-controls">
                                            <span class="badge badge-success">Running</span>
                                            <span class="toggle-btn active"><span class="toggle-dot"></span></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- PAGE: SHELL -->
                            <div class="mockup-page" id="page-shell" style="display: none;">
                                <div class="mockup-terminal">
                                    <div class="terminal-body">
                                        <p class="text-muted">Zenvix CLI Developer Console [Version 1.0.4]</p>
                                        <p class="text-muted">(c) 2026 CodersCircle. All rights reserved.</p>
                                        <br>
                                        <p><span class="text-cyan">zenvix &gt;</span> zenvix start</p>
                                        <p class="text-green">[✓] Nginx web server started on port 80</p>
                                        <p class="text-green">[✓] PHP-FPM process pool started</p>
                                        <p class="text-green">[✓] MySQL database engine started</p>
                                        <p class="text-green">[✓] Mailpit SMTP relay captures ready</p>
                                        <br>
                                        <p><span class="text-cyan">zenvix &gt;</span> <span
                                                class="terminal-cursor">_</span></p>
                                    </div>
                                </div>
                            </div>


                            <!-- Premium Toast Notification -->
                            <div class="mockup-toast" id="mockup-toast">
                                <div class="toast-icon-wrapper" id="toast-icon-box">
                                    <i data-lucide="check-circle" id="toast-icon"></i>
                                </div>
                                <div class="toast-details">
                                    <h5 id="toast-title">Service Started</h5>
                                    <p id="toast-msg">Service is now operational.</p>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>

        </div>
    </section>

    <!-- Features Section -->
    <section class="section" id="features">
        <div class="container">
            <div class="section-header">
                <h2 class="section-title"><?= e(c('features.title')) ?></h2>
                <p class="section-subtitle"><?= fmt(c('features.subtitle')) ?></p>
            </div>

            <div class="features-grid">
                <?php foreach (c('features.items', []) as $item): ?>
                    <div class="feature-card glass-card">
                        <div class="feature-icon"><i data-lucide="<?= e($item['icon'] ?? 'sparkles') ?>"></i></div>
                        <h3><?= e($item['title'] ?? '') ?></h3>
                        <p><?= fmt($item['text'] ?? '') ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Setup Guide / Walkthrough Section -->
    <section class="section section-alt" id="guide">
        <div class="container">
            <div class="section-header">
                <h2 class="section-title"><?= e(c('guide.title')) ?></h2>
                <p class="section-subtitle"><?= fmt(c('guide.subtitle')) ?></p>
            </div>

            <div class="steps-container">
                <?php foreach (c('guide.steps', []) as $n => $step): ?>
                    <div class="step-item">
                        <div class="step-number"><?= $n + 1 ?></div>
                        <div class="step-content glass-card">
                            <h3><?= e($step['title'] ?? '') ?></h3>
                            <p><?= fmt($step['text'] ?? '') ?></p>
                            <?php if ($n === 0 && c('guide.smartscreen_note')): ?>
                                <p class="smartscreen-note">
                                    <i data-lucide="shield-check"></i>
                                    <span><?= fmt(c('guide.smartscreen_note')) ?></span>
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- System Requirements Section -->
    <section class="section" id="requirements">
        <div class="container">
            <div class="req-card glass-card">
                <div class="req-content">
                    <h2><?= e(c('requirements.title')) ?></h2>
                    <p><?= fmt(c('requirements.text')) ?></p>

                    <ul class="req-list">
                        <?php foreach (c('requirements.items', []) as $req): ?>
                            <li><strong><?= e($req['label'] ?? '') ?>:</strong> <?= fmt($req['value'] ?? '') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="req-visual">
                    <i data-lucide="monitor" class="req-monitor-icon"></i>
                </div>
            </div>
        </div>
    </section>

    <!-- CTA Section -->
    <section class="section section-cta">
        <div class="container text-center">
            <h2><?= e(c('cta.title')) ?></h2>
            <p><?= fmt(c('cta.text')) ?></p>
            <div class="cta-actions">
                <div class="footer-download-wrapper">
                    <a href="<?= e(c('download.url')) ?>"
                        class="btn btn-primary btn-lg btn-glow" id="footer-download-btn" download>
                        <i data-lucide="download"></i> <?= e(c('download.cta_label')) ?>
                    </a>
                    <span class="latest-version">Latest <strong class="zx-version">v<?= e(c('download.version')) ?></strong></span>
                    <span class="os-warning">Only for Windows</span>
                </div>
            </div>
        </div>
    </section>

    <?php require __DIR__ . '/includes/partials/support.php'; ?>

    <!-- Footer -->
    <footer class="footer">
        <div class="container footer-grid-container">
            <!-- Left Brand Column -->
            <div class="footer-brand-column">
                <div class="footer-brand-row">
                    <img src="<?= e(c('branding.site_logo')) ?>" alt="Zenvix Logo" class="footer-logo-img">
                    <span class="india-flag-dots">
                        <span class="india-dot saffron"></span>
                        <span class="india-dot white"></span>
                        <span class="india-dot green"></span>
                    </span>
                </div>
                <p class="brand-description"><?= fmt(c('footer.description')) ?></p>
            </div>

            <!-- Link Column 1 -->
            <div class="footer-links-column">
                <h4>Product</h4>
                <a href="#features">Features</a>
                <a href="#guide">Setup Guide</a>
                <a href="#requirements">Requirements</a>
                <a href="<?= e(c('download.url')) ?>" download>Download Setup <span class="zx-version">v<?= e(c('download.version')) ?></span></a>
            </div>

            <!-- Link Column 2 -->
            <div class="footer-links-column">
                <h4>Resources</h4>
                <a href="<?= e(c('footer.github_url')) ?>" target="_blank" rel="noopener">GitHub Repository</a>
                <a href="<?= e(c('footer.releases_url')) ?>" target="_blank" rel="noopener">Releases</a>
                <a href="<?= e(c('footer.issues_url')) ?>" target="_blank" rel="noopener">Issue Tracker</a>
                <?php if (donation_visible()): ?><a href="#support">Support Zenvix</a><?php endif; ?>
            </div>

            <!-- Link Column 3 -->
            <div class="footer-links-column">
                <h4>Legal & Trust</h4>
                <a href="javascript:void(0)" class="legal-link" data-doc="privacy">Privacy Policy</a>
                <a href="javascript:void(0)" class="legal-link" data-doc="terms">Terms of Service</a>
                <a href="javascript:void(0)" class="legal-link" data-doc="agreement">User Agreement</a>
            </div>
        </div>

        <!-- Copyright Centered Bottom Section -->
        <div class="container footer-bottom">
            <div class="footer-copyright">
                <span><?= e(c('footer.copyright')) ?></span>
                <span class="footer-version">V: <strong class="zx-version">v<?= e(c('download.version')) ?></strong></span>
            </div>
        </div>
    </footer>

    <!-- Premium Custom Legal modal -->
    <div class="legal-modal-overlay" id="legal-modal">
        <div class="legal-modal-window glass-card">
            <div class="legal-modal-header">
                <h3 id="legal-modal-title">Privacy Policy</h3>
                <button class="legal-modal-close" id="legal-modal-close-btn">&times;</button>
            </div>
            <div class="legal-modal-body" id="legal-modal-content">
                <!-- Loaded dynamically via JS -->
            </div>
        </div>
    </div>

    <!-- Real-Looking Browser Popup Modal -->
    <div class="browser-modal-overlay" id="browser-modal">
        <div class="browser-modal-window">
            <div class="browser-modal-header window-header">
                <div class="header-left">
                    <span class="window-icon"><i data-lucide="globe" class="text-violet"
                            style="width:14px; height:14px; display:inline-block; vertical-align:middle; margin-right:4px;"></i></span>
                    <span class="browser-modal-title window-title" id="browser-modal-title">react-dashboard.test -
                        Zenvix Browser Preview</span>
                </div>
                <div class="window-controls">
                    <span class="control-btn control-minimize"><i data-lucide="minus"></i></span>
                    <span class="control-btn control-maximize"><i data-lucide="square"></i></span>
                    <span class="control-btn control-close" id="modal-close-btn"><i data-lucide="x"></i></span>
                </div>
            </div>
            <div class="browser-address-bar">
                <span class="browser-back-btn" id="modal-browser-back"><i data-lucide="arrow-left"></i> Back</span>
                <div class="browser-url">
                    <i data-lucide="lock" class="text-green"></i>
                    <span id="modal-browser-url-text">https://react-dashboard.test/dashboard</span>
                </div>
                <span class="browser-refresh-btn"><i data-lucide="rotate-cw"></i></span>
            </div>
            <div class="browser-viewport" id="browser-viewport-container">
                <!-- High-Fidelity Website Dashboard Content Loaded Dynamically from components/dashboard-preview.html -->
            </div>
        </div>
    </div>

    <!-- Motivational Developer Quote Popup Modal -->
    <div class="quote-modal-overlay" id="quote-modal">
        <div class="quote-modal-window card-glow">
            <div class="quote-modal-header-box">
                <div class="quote-modal-icon"><i data-lucide="sparkles"></i></div>
                <h3>ZENVIX Code Inspiration</h3>
            </div>
            <div class="quote-modal-body">
                <div class="quote-text" id="quote-text">
                    "First, solve the problem. Then, write the code.<br>Your logic is your superpower."
                </div>
            </div>
            <div class="quote-modal-footer">
                <button class="btn btn-primary btn-sm btn-glow" id="quote-close-btn">
                    <i data-lucide="zap"></i> Keep Building!
                </button>
            </div>
        </div>
    </div>

    <!-- Initialize Lucide Icons & Interactive Features -->
    <script>
        window.ZENVIX_SITE = <?= json_encode(['version' => c('download.version'), 'historic' => (int)c('download.counter_base')]) ?>;
    </script>
    <script src="js/app.js" defer></script>
    <script src="assets/js/support.js" defer></script>
</body>

</html>