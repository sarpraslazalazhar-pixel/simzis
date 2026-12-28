<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
use App\Libraries\CollectionPolicy as Policy;
$names = array_replace(Policy::SERVICES, ['RAMADAN' => 'Amaliyah Ramadhan']);
$enabled = isset($active[$code]);
?>
<div class="col-page">
    <header><h1>Pengaturan Layanan</h1><p>Aktifkan layanan yang tersedia pada form setoran. Tanggal setor menentukan perjanjian yang berlaku.</p></header>
    <nav class="col-tabs" aria-label="Layanan">
        <?php foreach ($names as $key => $name): ?>
            <a href="<?= site_url('program/' . strtolower($key)) ?>" <?= $code === $key ? 'aria-current="page"' : '' ?>><?= esc($name) ?></a>
        <?php endforeach ?>
    </nav>
    <section class="col-panel">
        <div class="col-between">
            <h2>Program <?= esc($names[$code]) ?> <?= mpz_badge_html($enabled ? 'ACTIVE' : 'INACTIVE') ?></h2>
            <?php if ($canManage && $service): ?>
                <form action="<?= site_url('master/layanan/' . $service['id'] . '/toggle') ?>" method="post" data-confirm="Ubah ketersediaan layanan untuk semua MPZ?">
                    <?= csrf_field() ?>
                    <button class="btn btn-secondary"><?= $enabled ? 'Nonaktifkan' : 'Aktifkan' ?> layanan</button>
                </form>
            <?php endif ?>
        </div>
        <?php if ($code === 'QURBAN'): ?>
            <article><strong>Qurban Melalui LAZ</strong><p>Harga mengikuti katalog. LAZ mengelola seluruh dana.</p></article>
            <article><strong>Qurban Melalui Mitra (Pengembalian)</strong><p>MPZ mengisi harga per ekor dan jumlah hewan jika perjanjian mengizinkan.</p></article>
        <?php else: ?>
            <h3><?= count(Policy::items($code)) ?> akad pada setoran baru</h3>
            <ul class="col-list">
                <?php foreach (Policy::items($code) as $label): ?><li><?= esc($label) ?></li><?php endforeach ?>
            </ul>
        <?php endif ?>
        <div class="col-actions">
            <a class="btn btn-primary" href="<?= site_url('program/perjanjian?service=' . $code) ?>">Perjanjian &amp; Tarif MPZ</a>
            <?php if ($code === 'QURBAN'): ?><a class="btn btn-secondary" href="<?= site_url('program/katalog-qurban') ?>">Katalog Qurban</a><?php endif ?>
        </div>
    </section>
    <?php if ($archive): ?>
        <details class="col-panel">
            <summary>Arsip periode lama</summary>
            <?php foreach ($archive as $period): ?>
                <a class="col-link" href="<?= site_url('program/' . strtolower($code) . '?period=' . $period['id']) ?>"><?= esc($period['name']) ?></a>
            <?php endforeach ?>
        </details>
    <?php endif ?>
</div>
<?= $this->endSection() ?>
