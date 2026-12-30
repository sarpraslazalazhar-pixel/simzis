<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akses Ditolak | Sistem Kemitraan MPZ Al Azhar</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@20..48,400..500,0..1,0&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="<?= base_url('assets/css/tailwind.css?v=4.15') ?>">
</head>
<body class="auth-body">
    <main class="auth-shell auth-shell-narrow">
        <section class="auth-panel auth-panel-standalone">
            <div class="auth-brand">
                <div class="empty-state-icon" style="margin:0 0 12px;">
                    <span class="ms-icon ms-icon-lg" aria-hidden="true">lock</span>
                </div>
                <h1>Akses tidak diizinkan (403)</h1>
            </div>
            <p class="text-muted mb-3"><?= esc($message ?? 'Anda tidak memiliki hak akses untuk membuka halaman ini.') ?></p>
            <div class="actions-row">
                <a class="btn btn-primary" href="<?= site_url('beranda') ?>">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">arrow_back</span>
                    <span>Kembali ke Beranda</span>
                </a>
            </div>
        </section>
    </main>
</body>
</html>
