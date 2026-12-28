<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<header class="page-header">
    <div class="page-header-copy">
        <h1>Periode dan Aturan Akad</h1>
        <p class="page-subtitle">Pisahkan siklus program tahunan (Hijriah dan Masehi) agar aturan dan angka historis tidak berubah saat periode baru dibuka.</p>
    </div>
    <?php if ($canManage): ?>
        <div class="actions-row">
            <button type="button" class="btn btn-primary" data-dialog-open="add-period-dialog">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                <span>Buka Draf Periode</span>
            </button>
        </div>
    <?php endif; ?>
</header>

<?= view('partials/seg_tabs', [
    'tabsLabel' => 'Navigasi program',
    'tabs'      => [
        ['label' => 'Master Layanan', 'url' => site_url('master/layanan'), 'active' => false],
        ['label' => 'Periode & Akad', 'url' => site_url('master/periode'), 'active' => true],
    ],
]) ?>

<div class="data-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Kode</th>
                <th>Nama Periode</th>
                <th>Layanan</th>
                <th>Rentang Tanggal</th>
                <th>Aturan Akad</th>
                <th>Status</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($periods as $p): ?>
                <tr>
                    <td data-label="Kode"><span class="code-tag"><?= esc($p['code']) ?></span></td>
                    <td data-label="Nama">
                        <strong><?= esc($p['name']) ?></strong>
                        <div class="text-sm text-muted"><?= ! empty($p['hijri_label']) ? esc($p['hijri_label']) . ' / ' : '' ?><?= (int) $p['gregorian_year'] ?> (<?= esc($p['timezone']) ?>)</div>
                    </td>
                    <td data-label="Layanan"><?= esc($p['service_name']) ?></td>
                    <td data-label="Rentang"><?= esc(mpz_format_date($p['starts_at'])) ?> s.d. <?= esc(mpz_format_date($p['ends_at'])) ?></td>
                    <td data-label="Aturan Akad"><?= (int) $p['akad_count'] ?> versi</td>
                    <td data-label="Status"><?= mpz_badge_html($p['status']) ?></td>
                    <td data-label="Aksi" class="cell-actions">
                        <div class="actions-row">
                            <a class="btn btn-secondary btn-sm" href="<?= site_url('master/periode/' . $p['id'] . '/akad') ?>">Lihat Akad</a>
                            <?php if ($canManage || $canApprove): ?>
                                <button type="button" class="btn btn-secondary btn-sm" data-dialog-open="period-status-<?= (int) $p['id'] ?>">Status</button>
                                <dialog id="period-status-<?= (int) $p['id'] ?>" class="app-dialog" aria-labelledby="pstatus-title-<?= (int) $p['id'] ?>">
                                    <div class="dialog-head">
                                        <h2 id="pstatus-title-<?= (int) $p['id'] ?>">Status Periode <?= esc($p['code']) ?></h2>
                                        <button type="button" class="btn-icon" data-dialog-close="1" aria-label="Tutup dialog">
                                            <span class="ms-icon" aria-hidden="true">close</span>
                                        </button>
                                    </div>
                                    <div class="dialog-body">
                                        <form method="post" action="<?= site_url('master/periode/' . $p['id'] . '/status') ?>" hx-disabled-elt="find button[type=submit]">
                                            <?= csrf_field() ?>
                                            <div class="form-field">
                                                <label for="psel-<?= (int) $p['id'] ?>">Status baru</label>
                                                <select id="psel-<?= (int) $p['id'] ?>" name="status" class="form-select">
                                                    <option value="DRAFT" <?= $p['status'] === 'DRAFT' ? 'selected' : '' ?>>Draf</option>
                                                    <option value="OPEN" <?= $p['status'] === 'OPEN' ? 'selected' : '' ?>>Dibuka</option>
                                                    <option value="CLOSED" <?= $p['status'] === 'CLOSED' ? 'selected' : '' ?>>Ditutup</option>
                                                    <option value="ARCHIVED" <?= $p['status'] === 'ARCHIVED' ? 'selected' : '' ?>>Diarsipkan</option>
                                                </select>
                                            </div>
                                            <div class="dialog-foot">
                                                <button type="button" class="btn btn-secondary" data-dialog-close="1">Batal</button>
                                                <button type="submit" class="btn btn-primary">Simpan Status</button>
                                            </div>
                                        </form>
                                    </div>
                                </dialog>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($canManage): ?>
    <dialog id="add-period-dialog" class="app-dialog" aria-labelledby="add-period-title">
        <div class="dialog-head">
            <h2 id="add-period-title">Buka Draf Periode Baru</h2>
            <button type="button" class="btn-icon" data-dialog-close="1" aria-label="Tutup dialog">
                <span class="ms-icon" aria-hidden="true">close</span>
            </button>
        </div>
        <div class="dialog-body">
            <form method="post" action="<?= site_url('master/periode') ?>" hx-disabled-elt="find button[type=submit]">
                <?= csrf_field() ?>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="per_code">Kode periode</label>
                        <input type="text" id="per_code" name="code" class="form-input" value="<?= esc(old('code')) ?>" placeholder="RAMADAN-1448H" required>
                    </div>
                    <div class="form-field">
                        <label for="per_service">Layanan</label>
                        <select id="per_service" name="service_id" class="form-select" required>
                            <option value="">Pilih layanan</option>
                            <?php foreach ($services as $s): ?>
                                <option value="<?= (int) $s['id'] ?>" <?= (string) old('service_id') === (string) $s['id'] ? 'selected' : '' ?>><?= esc($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="per_name">Nama periode</label>
                        <input type="text" id="per_name" name="name" class="form-input" value="<?= esc(old('name')) ?>" placeholder="Amaliyah Ramadan 1448 H" required>
                    </div>
                    <div class="form-field">
                        <label for="per_hijri">Label Hijriah (opsional)</label>
                        <input type="text" id="per_hijri" name="hijri_label" class="form-input" value="<?= esc(old('hijri_label')) ?>" placeholder="1448 H">
                    </div>
                    <div class="form-field">
                        <label for="per_year">Tahun Masehi</label>
                        <input type="number" id="per_year" name="gregorian_year" class="form-input" value="<?= esc(old('gregorian_year', date('Y'))) ?>" required>
                    </div>
                    <div class="form-field">
                        <label for="per_start">Tanggal mulai</label>
                        <input type="date" id="per_start" name="starts_at" class="form-input" value="<?= esc(old('starts_at')) ?>" required>
                    </div>
                    <div class="form-field">
                        <label for="per_end">Tanggal akhir</label>
                        <input type="date" id="per_end" name="ends_at" class="form-input" value="<?= esc(old('ends_at')) ?>" required>
                    </div>
                    <div class="form-field">
                        <label for="per_close">Batas penutupan (opsional)</label>
                        <input type="date" id="per_close" name="closing_at" class="form-input" value="<?= esc(old('closing_at')) ?>">
                    </div>
                </div>
                <div class="dialog-foot">
                    <button type="button" class="btn btn-secondary" data-dialog-close="1">Batal</button>
                    <button type="submit" class="btn btn-primary">Buat Draf Periode</button>
                </div>
            </form>
        </div>
    </dialog>
<?php endif; ?>
<?= $this->endSection() ?>
