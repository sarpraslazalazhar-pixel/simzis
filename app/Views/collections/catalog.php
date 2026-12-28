<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php use App\Libraries\CollectionPolicy as Policy; ?>
<div class="col-page">
    <header><h1>Katalog Qurban</h1><p>Harga dan lokasi distribusi untuk penyaluran melalui LAZ.</p></header>
    <?php if ($canManage): ?>
        <form class="col-panel" action="<?= site_url('program/katalog-qurban' . ($editing ? '/' . $editing['id'] : '')) ?>" method="post">
            <?= csrf_field() ?>
            <h2><?= $editing ? 'Edit pilihan Qurban' : 'Tambah pilihan Qurban' ?></h2>
            <div class="col-fields">
                <label>Hewan<select name="animal" required>
                    <?php foreach (Policy::ANIMALS as $key => $label): ?><option value="<?= $key ?>" <?= old('animal', $editing['animal'] ?? '') === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach ?>
                </select></label>
                <?php foreach (['zone' => 'Lokasi distribusi', 'variant' => 'Ukuran atau bentuk', 'unit_label' => 'Satuan'] as $field => $label): ?>
                    <label><?= $label ?><input required name="<?= $field ?>" maxlength="<?= $field === 'unit_label' ? 40 : 150 ?>" value="<?= esc(old($field, $editing[$field] ?? '', false)) ?>"></label>
                <?php endforeach ?>
                <label>Harga per satuan (Rp)<input name="price_rp" required type="number" min="1" max="<?= Policy::MAX_RP ?>" value="<?= old('price_rp', $editing['price_rp'] ?? '') ?>"></label>
                <label class="col-check"><input name="is_active" type="checkbox" value="1" <?= ($editing['is_active'] ?? true) ? 'checked' : '' ?>> Tersedia untuk setoran</label>
            </div>
            <div class="col-actions"><button class="btn btn-primary">Simpan pilihan</button>
                <?php if ($editing): ?><a class="btn btn-secondary" href="<?= site_url('program/katalog-qurban') ?>">Batal edit</a><?php endif ?>
            </div>
        </form>
    <?php endif ?>
    <section class="col-panel">
        <h2>Daftar pilihan (<?= count($items) ?>)</h2>
        <?php if (! $items): ?><p>Belum ada pilihan Qurban. Tambahkan harga dari katalog resmi LAZ.</p><?php endif ?>
        <?php foreach ($items as $item): ?>
            <article class="col-between">
                <div><strong><?= esc(Policy::ANIMALS[$item['animal']] . ' · ' . $item['variant']) ?></strong>
                <p><?= esc($item['zone']) ?> · <?= mpz_rupiah($item['price_rp']) ?> per <?= esc($item['unit_label']) ?></p></div>
                <div class="col-actions"><?= mpz_badge_html($item['is_active'] ? 'ACTIVE' : 'INACTIVE') ?>
                    <?php if ($canManage): ?><a class="btn btn-secondary" href="<?= site_url('program/katalog-qurban?edit=' . $item['id']) ?>">Edit</a><?php endif ?>
                </div>
            </article>
        <?php endforeach ?>
    </section>
</div>
<?= $this->endSection() ?>
