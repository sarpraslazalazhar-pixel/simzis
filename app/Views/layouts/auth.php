<?php
$bodyExtra  = trim($this->renderSection('bodyClass'));
$shellClass = trim($this->renderSection('shellClass'));
if ($shellClass === '') {
    $shellClass = 'auth-shell' . (! empty($narrowShell) ? ' auth-shell-narrow' : '');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Halaman masuk dan pengajuan akses terverifikasi Portal Kemitraan MPZ LAZWAF Al Azhar.">
    <meta name="csrf-token" content="<?= esc(csrf_hash()) ?>">
    <title><?= esc($pageTitle ?? 'Portal') ?> | Kemitraan MPZ Al Azhar</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@20..48,400..500,0..1,0&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap">
    <?php if (! empty($loadTomSelect)): ?>
        <link rel="stylesheet" href="<?= base_url('assets/vendor/tom-select/tom-select.min.css?v=2.7.0') ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= base_url('assets/css/tailwind.css?v=4.15') ?>">
    <?php if (! empty($loadTomSelect)): ?>
        <script src="<?= base_url('assets/vendor/tom-select/tom-select.complete.min.js?v=2.7.0') ?>" defer></script>
    <?php endif; ?>
    <script src="<?= base_url('assets/js/app.js?v=9.14') ?>" defer></script>
</head>
<body class="auth-body<?= $bodyExtra !== '' ? ' ' . esc($bodyExtra) : '' ?>">
    <a class="skip-link" href="#main-content">Lompat ke konten utama</a>
    <main id="main-content" class="<?= esc($shellClass) ?>">
        <?= $this->renderSection('content') ?>
    </main>
</body>
</html>
