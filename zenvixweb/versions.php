<?php require_once __DIR__ . '/includes/site.php'; ?>
<!DOCTYPE html>
<html lang="en" data-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ZENVIX | Version History & Git Activity</title>
    <meta name="description"
        content="View official releases, updates, and live git push activity for Zenvix Developer Workstation.">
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

    <style>
        .versions-container {
            max-width: 1200px;
            margin: 120px auto 60px;
            padding: 0 20px;
        }

        .page-header-title {
            font-size: 2.8rem;
            font-weight: 800;
            margin-bottom: 12px;
            text-align: center;
            font-family: 'Outfit', sans-serif;
        }

        .page-header-subtitle {
            font-size: 1.1rem;
            color: var(--text-secondary, #94a3b8);
            text-align: center;
            max-width: 600px;
            margin: 0 auto 50px;
        }

        .versions-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }

        @media (max-width: 968px) {
            .versions-grid {
                grid-template-columns: 1fr;
            }
        }

        .panel-title {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            color: #f8fafc;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            padding-bottom: 10px;
        }

        .list-wrapper {
            max-height: 600px;
            overflow-y: auto;
            padding-right: 8px;
        }

        /* Custom Scrollbar */
        .list-wrapper::-webkit-scrollbar {
            width: 6px;
        }

        .list-wrapper::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 4px;
        }

        .list-wrapper::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.15);
            border-radius: 4px;
        }

        .list-wrapper::-webkit-scrollbar-thumb:hover {
            background: rgba(255, 255, 255, 0.25);
        }

        .version-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.05);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            transition: transform 0.2s, border-color 0.2s, box-shadow 0.2s;
        }

        .version-card:hover {
            border-color: rgba(99, 102, 241, 0.4);
            box-shadow: 0 4px 20px rgba(99, 102, 241, 0.15);
            transform: translateY(-2px);
        }

        .version-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 10px;
        }

        .version-tag {
            background: linear-gradient(135deg, #4f46e5 0%, #06b6d4 100%);
            color: #ffffff;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 0.9rem;
        }

        .version-date {
            font-size: 0.8rem;
            color: #94a3b8;
        }

        .version-body {
            font-size: 0.9rem;
            color: #cbd5e1;
            line-height: 1.5;
            margin-bottom: 15px;
            white-space: pre-line;
        }

        .version-download-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.1);
            color: #f8fafc;
            border: none;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.2s;
        }

        .version-download-btn:hover {
            background: var(--accent-color, #4f46e5);
            color: #ffffff;
        }

        .commit-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 255, 255, 0.03);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 12px;
            display: flex;
            gap: 12px;
            align-items: flex-start;
        }

        .commit-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: #1e293b;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .commit-content {
            flex: 1;
        }

        .commit-message {
            font-size: 0.9rem;
            font-weight: 500;
            color: #e2e8f0;
            margin-bottom: 4px;
            line-height: 1.4;
        }

        .commit-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 0.75rem;
            color: #94a3b8;
        }

        .commit-author {
            font-weight: 500;
            color: #f1f5f9;
        }

        .commit-hash {
            font-family: monospace;
            background: rgba(255, 255, 255, 0.08);
            padding: 1px 6px;
            border-radius: 4px;
            color: #38bdf8;
        }

        .loading-spinner {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 50px 0;
            gap: 12px;
            color: #94a3b8;
            font-size: 0.95rem;
        }

        .spinner-icon {
            animation: spin 1s linear infinite;
            width: 32px;
            height: 32px;
            stroke: #4f46e5;
        }

        @keyframes spin {
            100% {
                transform: rotate(360deg);
            }
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #64748b;
            font-size: 0.95rem;
        }
    </style>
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
                <a href="./#features" class="nav-item">Features</a>
                <a href="versions.php" class="nav-item active">Versions</a>
                <?php if (donation_visible()): ?><a href="./#support" class="nav-item">Support</a><?php endif; ?>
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

    <!-- Main Content -->
    <main class="versions-container">
        <h1 class="page-header-title">Version Control & <span class="gradient-text">Git Activity</span></h1>
        <p class="page-header-subtitle">Track the latest developer updates, commits, and official releases fetched live
            from GitHub.</p>

        <div class="versions-grid">
            <!-- Official Releases Section -->
            <div class="glass-card panel-card">
                <h2 class="panel-title"><i data-lucide="award"></i> Official Releases</h2>
                <div class="list-wrapper" id="releases-list">
                    <div class="loading-spinner">
                        <svg class="spinner-icon" viewBox="0 0 50 50" fill="none" stroke-width="5"
                            stroke-linecap="round">
                            <circle cx="25" cy="25" r="20" stroke="rgba(255,255,255,0.1)" />
                            <circle cx="25" cy="25" r="20" stroke="currentColor" stroke-dasharray="80, 200"
                                stroke-dashoffset="0" />
                        </svg>
                        <span>Loading official releases...</span>
                    </div>
                </div>
            </div>

            <!-- Git Commits Section -->
            <div class="glass-card panel-card">
                <h2 class="panel-title"><i data-lucide="git-branch"></i> Git Activity (Commits)</h2>
                <div class="list-wrapper" id="commits-list">
                    <div class="loading-spinner">
                        <svg class="spinner-icon" viewBox="0 0 50 50" fill="none" stroke-width="5"
                            stroke-linecap="round">
                            <circle cx="25" cy="25" r="20" stroke="rgba(255,255,255,0.1)" />
                            <circle cx="25" cy="25" r="20" stroke="currentColor" stroke-dasharray="80, 200"
                                stroke-dashoffset="0" />
                        </svg>
                        <span>Loading recent Git commits...</span>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="footer">
        <div class="container footer-grid-container">
            <div class="footer-brand-column">
                <div class="footer-brand-row">
                    <img src="<?= e(c('branding.site_logo')) ?>" alt="Zenvix Logo" class="footer-logo-img">
                    <span class="india-flag-dots">
                        <span class="india-dot saffron"></span>
                        <span class="india-dot white"></span>
                        <span class="india-dot green"></span>
                    </span>
                </div>
                <p class="brand-description">Premium Local Developer OS & Hosting Suite for Windows. Built for high
                    performance, stability, and absolute zero configuration.</p>
            </div>

            <div class="footer-links-column">
                <h4>Product</h4>
                <a href="./#features">Features</a>
                <a href="versions.php">Version History</a>
                <a href="<?= e(c('download.url')) ?>" download>Download Setup <span class="zx-version">v<?= e(c('download.version')) ?></span></a>
            </div>

            <div class="footer-links-column">
                <h4>Resources</h4>
                <a href="<?= e(c('footer.github_url')) ?>" target="_blank" rel="noopener">GitHub Repository</a>
                <a href="<?= e(c('footer.releases_url')) ?>" target="_blank" rel="noopener">Releases</a>
                <a href="<?= e(c('footer.issues_url')) ?>" target="_blank" rel="noopener">Issue Tracker</a>
            </div>

            <div class="footer-links-column">
                <h4>Legal</h4>
                <a href="./#privacy">Privacy Policy</a>
                <a href="./#terms">Terms of Service</a>
            </div>
        </div>

        <div class="container footer-bottom">
            <div class="footer-copyright">
                <span><?= e(c('footer.copyright')) ?></span>
                <span class="footer-version">V: <strong class="zx-version">v<?= e(c('download.version')) ?></strong></span>
            </div>
        </div>
    </footer>

    <script>
        document.addEventListener("DOMContentLoaded", () => {
            lucide.createIcons();
            fetchReleases();
            fetchCommits();
            updateDownloadLinks();
        });

        async function fetchReleases() {
            const container = document.getElementById("releases-list");
            try {
                const response = await fetch("https://api.github.com/repos/CodersCircle/zenvix/contents/versions");
                if (!response.ok) throw new Error("Failed to fetch versions folder contents");

                const files = await response.json();
                // Filter only setup executables
                const setupFiles = files.filter(f => f.name.startsWith("Zenvix-Setup-V") && f.name.endsWith(".exe"));

                if (setupFiles.length === 0) {
                    container.innerHTML = '<div class="empty-state">No installers found in versions folder.</div>';
                    return;
                }

                // Sort files descending (e.g. V105 first, then V102)
                setupFiles.sort((a, b) => b.name.localeCompare(a.name));

                // Take last 3 versions
                const recentFiles = setupFiles.slice(0, 3);
                let html = "";

                for (const file of recentFiles) {
                    let dateStr = "Unknown Date";
                    let shortDesc = "No description provided.";
                    const downloadUrl = file.download_url;

                    // Parse version name from filename (e.g. Zenvix-Setup-V105.exe -> v1.0.5)
                    let versionTag = file.name.replace("Zenvix-Setup-", "").replace(".exe", "");
                    const vMatch = versionTag.match(/V(\d)(\d)(\d)/);
                    if (vMatch) {
                        versionTag = `v${vMatch[1]}.${vMatch[2]}.${vMatch[3]}`;
                    }

                    try {
                        // Fetch commit details for this file to get date and commit message (short description)
                        const commitRes = await fetch(`https://api.github.com/repos/CodersCircle/zenvix/commits?path=versions/${file.name}`);
                        if (commitRes.ok) {
                            const commits = await commitRes.json();
                            if (commits && commits.length > 0) {
                                const latestCommit = commits[0];
                                dateStr = new Date(latestCommit.commit.author.date).toLocaleString("en-US", {
                                    dateStyle: "medium",
                                    timeStyle: "short"
                                });

                            }
                        }
                    } catch (cErr) {
                        console.log(`Failed to fetch commit date for ${file.name}:`, cErr);
                    }

                    html += `
                        <div class="commit-card">
                            <div class="commit-avatar" style="display: flex; align-items: center; justify-content: center; background: rgba(99, 102, 241, 0.1); border: 1px solid rgba(99, 102, 241, 0.25);">
                                <i data-lucide="package" style="width: 18px; height: 18px; stroke: #818cf8;"></i>
                            </div>
                            <div class="commit-content">
                                <div class="commit-message" style="display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                                    <span>Zenvix Setup ${versionTag}</span>
                                    <a href="${downloadUrl}" class="version-download-btn" target="_blank" style="padding: 4px 10px; font-size: 0.75rem; border-radius: 6px; margin: 0; background: rgba(99, 102, 241, 0.15); color: #818cf8; border: 1px solid rgba(99, 102, 241, 0.25); text-decoration: none; font-weight: 500; display: inline-flex; align-items: center; gap: 4px;">
                                        <i data-lucide="download" style="width: 12px; height: 12px;"></i> Download
                                    </a>
                                </div>
                                <div class="commit-meta">
                                    <span class="commit-author">CodersCircle</span>
                                    <span class="commit-hash" style="background: rgba(16, 185, 129, 0.12); color: #34d399; font-family: sans-serif; font-size: 0.7rem; font-weight: 600;">Active</span>
                                    <span>${dateStr}</span>
                                </div>
                            </div>
                        </div>
                    `;
                }

                container.innerHTML = html;
                lucide.createIcons();
            } catch (err) {
                container.innerHTML = `<div class="empty-state" style="color: #ef4444;">Error loading versions: ${err.message}</div>`;
            }
        }

        async function fetchCommits() {
            const container = document.getElementById("commits-list");
            try {
                const response = await fetch("https://api.github.com/repos/CodersCircle/zenvix/commits");
                if (!response.ok) throw new Error("Failed to fetch commits");

                const commits = await response.json();
                if (commits.length === 0) {
                    container.innerHTML = '<div class="empty-state">No commits found.</div>';
                    return;
                }

                let html = "";
                commits.slice(0, 3).forEach(c => {
                    const date = new Date(c.commit.author.date).toLocaleString("en-US", {
                        dateStyle: "medium",
                        timeStyle: "short"
                    });
                    const authorName = c.commit.author.name;
                    const avatarUrl = c.author ? c.author.avatar_url : "https://github.com/identicons/github.png";
                    const shortHash = c.sha.substring(0, 7);
                    const commitMsg = c.commit.message.split("\n")[0];

                    html += `
                        <div class="commit-card">
                            <img src="${avatarUrl}" alt="${authorName}" class="commit-avatar">
                            <div class="commit-content">
                                <div class="commit-message">${commitMsg}</div>
                                <div class="commit-meta">
                                    <span class="commit-author">${authorName}</span>
                                    <span class="commit-hash">${shortHash}</span>
                                    <span>${date}</span>
                                </div>
                            </div>
                        </div>
                    `;
                });
                container.innerHTML = html;
            } catch (err) {
                container.innerHTML = `<div class="empty-state" style="color: #ef4444;">Error loading commits: ${err.message}</div>`;
            }
        }

        async function updateDownloadLinks() {
            try {
                const response = await fetch("https://api.github.com/repos/CodersCircle/zenvix/contents/versions");
                if (!response.ok) return;
                const files = await response.json();
                const setupFiles = files.filter(f => f.name.startsWith("Zenvix-Setup-V") && f.name.endsWith(".exe"));
                if (setupFiles.length > 0) {
                    setupFiles.sort((a, b) => b.name.localeCompare(a.name));
                    const latestFile = setupFiles[0];
                    // Installers live in the versions/ folder (raw/main/<file> at the repo root is a 404).
                    const downloadUrl = `https://github.com/CodersCircle/zenvix/raw/main/versions/${latestFile.name}`;
                    
                    const elements = document.querySelectorAll("[download]");
                    elements.forEach(el => {
                        el.href = downloadUrl;
                        if (el.id === "nav-download-btn") {
                            let versionTag = latestFile.name.replace("Zenvix-Setup-", "").replace(".exe", "");
                            const vMatch = versionTag.match(/V(\d)(\d)(\d)/);
                            if (vMatch) versionTag = `v${vMatch[1]}.${vMatch[2]}.${vMatch[3]}`;
                            el.innerHTML = `<i data-lucide="download"></i> Download ${versionTag}`;
                        }
                    });
                    if (window.lucide) window.lucide.createIcons();
                }
            } catch (err) {
                console.error("Error updating download links:", err);
            }
        }
    </script>
</body>

</html>