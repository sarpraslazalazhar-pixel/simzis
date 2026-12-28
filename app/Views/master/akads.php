<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<header class="page-header">
    <div class="page-header-copy">
        <div class="breadcrumb">
            <a href="<?= site_url('master/periode') ?>">Periode dan Akad</a>
            <span aria-hidden="true">/</span>
            <span><?= esc($period['code']) ?></span>
        </div>
        <h1>Aturan Akad: <?= esc($period['name']) ?></h1>
    </div>
    <?php if ($canManage): ?>
        <div class="actions-row">
            <button type="button" class="btn btn-primary" data-dialog-open="add-akad-dialog">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                <span>Tambah Versi Akad</span>
            </button>
        </div>
    <?php endif; ?>
</header>

<div class="info-strip" role="note">
    <span class="ms-icon ms-icon-sm" aria-hidden="true">info</span>
    <span>Tarif porsi LAZ disimpan dalam integer basis poin (10000 bps = 100%, 1250 bps = 12,5%, 2000 bps = 20%) untuk pembulatan rupiah deterministik.</span>
</div>

<div class="data-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Kode Akad</th>
                <th>Nama Akad</th>
                <th>Versi</th>
                <th>Porsi LAZ</th>
                <th>Rekening Kembali</th>
                <th>Efektif</th>
                <th>Status</th>
                <?php if ($canApprove || $canManage): ?>
                    <th>Aksi</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rules as $rule): ?>
                <tr>
                    <td data-label="Kode"><span class="code-tag"><?= esc($rule['akad_code']) ?></span></td>
                    <td data-label="Nama">
                        <strong><?= esc($rule['akad_name']) ?></strong>
                        <?php if (! empty($rule['policy_ref'])): ?>
                            <div class="text-sm text-muted"><?= esc($rule['policy_ref']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td data-label="Versi">v<?= (int) $rule['version'] ?></td>
                    <td data-label="Porsi LAZ">
                        <strong><?= esc(mpz_bps_label((int) $rule['default_laz_bps'])) ?></strong>
                        <div class="text-sm text-muted"><?= (int) $rule['default_laz_bps'] ?> bps</div>
                    </td>
                    <td data-label="Rekening"><?= (int) $rule['requires_return_account'] === 1 ? 'Wajib' : 'Opsional / 0%' ?></td>
                    <td data-label="Efektif"><?= esc(mpz_format_date($rule['effective_from'])) ?></td>
                    <td data-label="Status"><?= mpz_badge_html($rule['status']) ?></td>
                    <?php if ($canApprove || $canManage): ?>
                        <td data-label="Aksi" class="cell-actions">
                            <div class="actions-row">
                                <?php if ($rule['status'] === 'DRAFT'): ?>
                                    <form method="post" action="<?= site_url('master/akad/' . $rule['id'] . '/status') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="status" value="APPROVED">
                                        <button type="submit" class="btn btn-accent btn-sm">Sahkan</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($rule['status'] !== 'REVOKED'): ?>
                                    <form method="post" action="<?= site_url('master/akad/' . $rule['id'] . '/status') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="status" value="REVOKED">
                                        <button type="submit" class="btn btn-danger btn-sm">Cabut</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($canManage): ?>
    <dialog id="add-akad-dialog" class="app-dialog" aria-labelledby="add-akad-title">
        <div class="dialog-head">
            <h2 id="add-akad-title">Tambah Versi Aturan Akad</h2>
            <button type="button" class="btn-icon" data-dialog-close="1" aria-label="Tutup dialog">
                <span class="ms-icon" aria-hidden="true">close</span>
            </button>
        </div>
        <div class="dialog-body">
            <form method="post" action="<?= site_url('master/periode/' . $period['id'] . '/akad') ?>" hx-disabled-elt="find button[type=submit]">
                <?= csrf_field() ?>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="akad_code">Kode akad</label>
                        <input type="text" id="akad_code" name="akad_code" class="form-input" placeholder="ZAKAT_MAAL" required>
                        <span class="form-hint">Kode sama otomatis membuat versi berikutnya.</span>
                    </div>
                    <div class="form-field">
                        <label for="akad_name">Nama akad</label>
                        <input type="text" id="akad_name" name="akad_name" class="form-input" placeholder="Zakat Maal" required>
                    </div>
                    <div class="form-field">
                        <label for="default_laz_bps">Tarif LAZ (bps 0 sampai 10000)</label>
                        <input type="number" id="default_laz_bps" name="default_laz_bps" class="form-input" min="0" max="10000" value="1250" required>
                    </div>
                    <div class="form-field">
                        <label for="effective_from">Efektif mulai</label>
                        <input type="date" id="effective_from" name="effective_from" class="form-input" value="<?= esc($period['starts_at']) ?>" required>
                    </div>
                    <div class="form-field form-field-full">
                        <label for="policy_ref">Referensi SK / kebijakan (opsional)</label>
                        <input type="text" id="policy_ref" name="policy_ref" class="form-input" placeholder="Nomor dokumen dasar kebijakan">
                    </div>
                    <div class="form-field form-field-full">
                        <label class="checkbox-row">
                            <input type="checkbox" name="allow_admin_override" value="1" checked>
                            <span>Izinkan penyesuaian khusus oleh Admin berizin</span>
                        </label>
                    </div>
                    <div class="form-field form-field-full">
                        <label class="checkbox-row">
                            <input type="checkbox" name="requires_return_account" value="1">
                            <span>Wajibkan rekening pengembalian mitra</span>
                        </label>
                    </div>
                </div>
                <div class="dialog-foot">
                    <button type="button" class="btn btn-secondary" data-dialog-close="1">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Versi Draf</button>
                </div>
            </form>
        </div>
    </dialog>
<?php endif; ?>
<?= $this->endSection() ?>
