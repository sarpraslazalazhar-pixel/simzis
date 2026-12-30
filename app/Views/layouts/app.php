<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Portal kemitraan MPZ LAZWAF Al Azhar untuk data mitra, layanan, perjanjian, dan penghimpunan.">
    <meta name="csrf-token" content="<?= esc(csrf_hash()) ?>">
    <title><?= esc($pageTitle ?? 'Beranda') ?> | Kemitraan MPZ Al Azhar</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@20..48,400..500,0..1,0&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="<?= base_url('assets/vendor/tom-select/tom-select.min.css?v=2.7.0') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/vendor/leaflet/leaflet.css?v=1.9.4') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/tailwind.css?v=4.15') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/collections.css?v=2') ?>">
    <script>try{if(localStorage.getItem('mpz_sidebar_collapsed')==='1'){document.documentElement.classList.add('sidebar-collapsed');}}catch(e){}</script>
    <script src="<?= base_url('assets/js/htmx.min.js') ?>" defer></script>
    <script src="<?= base_url('assets/vendor/tom-select/tom-select.complete.min.js?v=2.7.0') ?>" defer></script>
    <script src="<?= base_url('assets/vendor/sweetalert2/sweetalert2.all.min.js?v=11') ?>" defer></script>
    <script src="<?= base_url('assets/vendor/leaflet/leaflet.js?v=1.9.4') ?>" defer></script>
    <script src="<?= base_url('assets/js/app.js?v=9.15') ?>" defer></script>
    <script src="<?= base_url('assets/js/collections.js?v=7') ?>" defer></script>
    <script src="<?= base_url('assets/vendor/apexcharts/apexcharts.min.js?v=8.10.2') ?>" defer></script>
    <script src="<?= base_url('assets/js/dashboard.js?v=4') ?>" defer></script>
</head>
<body class="bg-cloud-white font-sans text-midnight antialiased">
    <a class="skip-link" href="#app-main">Lompat ke konten utama</a>
    <div id="htmx-progress" class="htmx-progress" role="progressbar" aria-label="Memuat halaman" aria-hidden="true"></div>
    <div id="sr-status" class="sr-only" aria-live="polite"></div>

    <div class="app-shell">
        <header class="mobile-topbar bg-white border-b border-cool-gray">
            <div class="mobile-topbar-brand">
                <img src="<?= base_url('assets/img/logo-laz-alazhar.png') ?>" alt="Al Azhar Lembaga Amil Zakat" class="mobile-topbar-logo" width="2000" height="480">
            </div>
            <button
                type="button"
                id="sidebarToggleBtn"
                class="menu-toggle-btn"
                aria-controls="appSidebar"
                aria-expanded="false"
            >
                <span class="ms-icon" aria-hidden="true">menu</span>
                <span>Menu</span>
            </button>
        </header>

        <div id="sidebarBackdrop" class="sidebar-backdrop" aria-hidden="true"></div>

        <aside id="appSidebar" class="sidebar bg-deep-navy text-slate-100" aria-label="Navigasi utama">
            <button
                type="button"
                id="sidebarCollapseBtn"
                class="sidebar-collapse-btn"
                aria-controls="appSidebar"
                aria-expanded="true"
                aria-label="Perkecil sidebar"
                title="Perkecil sidebar (Ctrl+B)"
            >
                <span class="ms-icon" aria-hidden="true">chevron_left</span>
            </button>

            <div class="sidebar-header">
                <a
                    href="<?= site_url('beranda') ?>"
                    class="sidebar-brand-stack"
                    aria-label="Ke Beranda Sistem Layanan Terpadu"
                    data-sidebar-tip="Sistem Layanan Terpadu"
                    hx-boost="true"
                    hx-target="#app-main"
                    hx-select="#app-main"
                    hx-swap="outerHTML show:window:top"
                    hx-indicator="#htmx-progress"
                >
                    <span class="sidebar-logo-pill">
                        <img src="<?= base_url('assets/img/logo-mpz.png') ?>" alt="Logo Sistem Layanan Terpadu" width="100" height="100">
                    </span>
                    <span class="sidebar-brand-name">Sistem Layanan Terpadu</span>
                </a>
                <button type="button" id="sidebarCloseBtn" class="sidebar-close-btn" aria-label="Tutup menu navigasi">
                    <span class="ms-icon" aria-hidden="true">close</span>
                </button>
            </div>


            <nav
                class="sidebar-nav"
                hx-boost="true"
                hx-target="#app-main"
                hx-select="#app-main"
                hx-swap="outerHTML show:window:top"
                hx-indicator="#htmx-progress"
            >
                <?php foreach ($navGroups ?? [] as $group): ?>
                    <div class="nav-group">
                        <div class="nav-group-label"><?= esc($group['label']) ?></div>
                        <?php foreach ($group['items'] as $item): ?>
                            <?php
                            $isActive = ($activeMenu ?? '') === $item['key'];
                            $badge    = $item['badge'] ?? null;
                            $tipLabel = $badge ? ($item['label'] . ' — ' . $badge['title']) : $item['label'];
                            ?>
                            <a
                                href="<?= esc($item['url']) ?>"
                                data-menu-key="<?= esc($item['key']) ?>"
                                data-sidebar-label="<?= esc($item['label']) ?>"
                                data-sidebar-tip="<?= esc($tipLabel) ?>"
                                class="nav-link rounded-[10px] <?= $isActive ? 'is-active bg-royal-blue text-white' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>"
                                <?= $isActive ? 'aria-current="page"' : '' ?>
                            >
                                <span class="ms-icon <?= $isActive ? 'is-filled text-white' : 'text-slate-300' ?>" aria-hidden="true"><?= esc($item['icon']) ?></span>
                                <span class="nav-label"><?= esc($item['label']) ?></span>
                                <?php if (is_array($badge)): ?>
                                    <span
                                        class="nav-badge is-<?= esc($badge['tone']) ?>"
                                        data-nav-badge="<?= esc($item['key']) ?>"
                                        title="<?= esc($badge['title']) ?>"
                                        aria-label="<?= esc($badge['title']) ?>"
                                    ><?= esc($badge['text']) ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </nav>

            <div class="sidebar-footer space-y-1">
                <a
                    href="<?= site_url('ganti-password') ?>"
                    data-menu-key="ganti-password"
                    data-sidebar-tip="Ganti Password"
                    class="nav-link rounded-[10px] text-slate-300 hover:bg-white/10 hover:text-white"
                    hx-boost="true"
                    hx-target="#app-main"
                    hx-select="#app-main"
                    hx-swap="outerHTML show:window:top"
                    hx-indicator="#htmx-progress"
                >
                    <span class="ms-icon text-slate-300" aria-hidden="true">lock_reset</span>
                    <span class="sidebar-footer-label">Ganti Password</span>
                </a>
                <form method="post" action="<?= site_url('logout') ?>" hx-boost="false">
                    <?= csrf_field() ?>
                    <button type="submit" class="sidebar-logout-btn" data-sidebar-tip="Keluar Akun">
                        <span class="ms-icon" aria-hidden="true">logout</span>
                        <span class="sidebar-footer-label">Keluar Akun</span>
                    </button>
                </form>
            </div>
        </aside>

        <main
            id="app-main"
            class="main-area"
            data-active-menu="<?= esc($activeMenu ?? '') ?>"
            data-asset-ver="4.15-9.15-7-4"
            data-nav-badges="<?= esc(json_encode($navReminders ?? [], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE), 'attr') ?>"
            hx-boost="true"
            hx-target="#app-main"
            hx-select="#app-main"
            hx-swap="outerHTML show:window:top"
            hx-indicator="#htmx-progress"
        >
            <div class="main-inner view-stage">
                <?= $this->include('partials/flash') ?>
                <?= $this->renderSection('content') ?>
            </div>
        </main>
    </div>
</body>
</html>
