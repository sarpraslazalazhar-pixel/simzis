<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$telephone          = preg_replace('/[\s().-]+/', '', (string) $unit['phone']);
$picTabCount        = (int) ($activePicCount ?? 0);
$bankTabCount       = count($bankAccounts ?? []);
$canManageUsers     = ! empty($canManageUsers);
$managePicUrl       = $picTabCount > 0
    ? site_url('akses/pengguna?tab=mpz&unit_id=' . (int) $unit['id'])
    : site_url('akses/pengguna?tab=mpz&create_unit=' . (int) $unit['id']);
$affType                 = strtoupper((string) ($unit['affiliation_type'] ?? 'INTERNAL'));
$intType                 = strtoupper((string) ($unit['internal_type'] ?? ''));
$affBadgeTw              = $affType === 'EXTERNAL'
    ? 'bg-ext-bg text-ext-ink'
    : ($intType === 'CABANG' ? 'bg-info-bg text-info-ink' : 'bg-ok-bg text-ok-ink');
$inputTw                 = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15';

$extraRows = [];
if (! empty($unit['regency']) && trim((string) $unit['regency']) !== '-' && ! empty($unit['city']) && strcasecmp(trim((string) $unit['regency']), trim((string) $unit['city'])) !== 0) {
    $extraRows[] = ['label' => 'Kabupaten (data tersimpan)', 'value' => (string) $unit['regency']];
}
if (! empty($unit['foundation_name'])) {
    $extraRows[] = ['label' => 'Yayasan pengelola', 'value' => (string) $unit['foundation_name']];
}
if (! empty($unit['region_name'])) {
    $regVal = (string) $unit['region_name'];
    if (! empty($unit['region_type'])) {
        $regVal .= ' (' . $unit['region_type'] . ')';
    }
    $extraRows[] = [
        'label' => 'Wilayah koordinasi',
        'value' => $regVal,
        'sub'   => ! empty($unit['region_foundation']) ? 'Yayasan wilayah: ' . $unit['region_foundation'] : '',
    ];
}
if (! empty($unit['leader_name'])) {
    $extraRows[] = ['label' => (string) ($unit['leader_title'] ?: 'Pimpinan Lembaga'), 'value' => (string) $unit['leader_name']];
}
if (! empty($unit['pic_title'])) {
    $extraRows[] = ['label' => 'Jabatan PIC', 'value' => (string) $unit['pic_title']];
}
if (! empty($unit['sk_number'])) {
    $extraRows[] = ['label' => 'Nomor SK / MoU / PKS', 'value' => (string) $unit['sk_number']];
}
if (! empty($unit['sk_valid_until'])) {
    $extraRows[] = ['label' => 'Dokumen berlaku sampai', 'value' => mpz_format_date($unit['sk_valid_until'])];
}
if (! empty($unit['active_to'])) {
    $extraRows[] = ['label' => 'Masa aktif', 'value' => mpz_format_date($unit['active_from']) . ' s.d. ' . mpz_format_date($unit['active_to'])];
}
if ((int) $unit['is_kpw'] === 1) {
    $extraRows[] = ['label' => 'Status KPW', 'value' => 'Tercatat sebagai KPW'];
}
if (! empty($unit['legacy_ref'])) {
    $extraRows[] = ['label' => 'Referensi sistem lama', 'value' => (string) $unit['legacy_ref'], 'mono' => true];
}
foreach (($metadata ?? []) as $k => $v) {
    if (trim((string) $v) === '') {
        continue;
    }
    $extraRows[] = [
        'label' => match ($k) {
            'npsn'      => 'NPSN',
            'nomor_ahu' => 'Nomor AHU / Akta / NIB',
            'id_masjid' => 'ID Masjid / SK DKM',
            default     => ucfirst(str_replace('_', ' ', (string) $k)),
        },
        'value' => (string) $v,
    ];
}
if (! empty($unit['notes'])) {
    $extraRows[] = ['label' => 'Catatan internal', 'value' => (string) $unit['notes']];
}

$hasHistoryTab = ! empty($groups) || ! empty($regionHistory) || ! empty($audits);
$initialTab    = (string) ($activeTab ?? 'profil');
if (! in_array($initialTab, ['profil', 'pic', 'rekening', 'riwayat'], true) || ($initialTab === 'riwayat' && ! $hasHistoryTab)) {
    $initialTab = 'profil';
}
?>
<div class="mpz-page space-y-5">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-1.5">
            <nav class="flex flex-wrap items-center gap-1.5 text-xs font-medium text-slate-600" aria-label="Lokasi halaman">
                <a class="text-royal-blue hover:text-info-ink hover:underline" href="<?= site_url('mpz') ?>">Database MPZ</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page" class="text-midnight">Detail Unit</span>
            </nav>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-3xl"><?= esc($unit['name']) ?></h1>
            <div class="flex flex-wrap items-center gap-2 text-sm text-slate-600">
                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold <?= esc(mpz_category_badge_class((string) ($unit['category_code'] ?? ''), (string) ($unit['entity_group'] ?? ''))) ?>"><?= esc($unit['category_name']) ?> · <?= esc(mpz_entity_group_label($unit['entity_group'])) ?></span>
                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold <?= $affBadgeTw ?>"><?= esc(mpz_affiliation_label($affType, $intType)) ?></span>
                <?= mpz_badge_html($unit['partnership_status']) ?>
            </div>
        </div>
        <?php if ($canManage): ?>
            <?php
            $isUnitActive = strtoupper((string) ($unit['partnership_status'] ?? 'ACTIVE')) === 'ACTIVE';
            $nextStatus   = $isUnitActive ? 'INACTIVE' : 'ACTIVE';
            $toggleLabel  = $isUnitActive ? 'Nonaktifkan' : 'Aktifkan';
            $toggleIcon   = $isUnitActive ? 'block' : 'check_circle';
            $toggleClass  = $isUnitActive
                ? 'bg-err-bg text-err-ink hover:bg-red-200 focus-visible:outline-err-ink'
                : 'bg-ok-bg text-ok-ink hover:bg-emerald-200 focus-visible:outline-ok-ink';
            ?>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight shadow-card transition-colors hover:bg-soft-blue focus-visible:outline-2 focus-visible:outline-royal-blue" data-dialog-open="status-dialog">
                    <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">published_with_changes</span>
                    <span>Ubah Status</span>
                </button>
                <a class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2" href="<?= site_url('mpz/' . $unit['id'] . '/edit') ?>">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">edit</span>
                    <span>Edit</span>
                </a>
                <button
                    type="button"
                    class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-[10px] border-0 px-4 text-sm font-semibold transition-colors focus-visible:outline-2 <?= $toggleClass ?>"
                    data-mpz-toggle-status="1"
                    data-status-url="<?= site_url('mpz/' . $unit['id'] . '/status') ?>"
                    data-unit-name="<?= esc($unit['name']) ?>"
                    data-target-status="<?= $nextStatus ?>"
                    data-fallback-dialog="toggle-mpz-status-dialog"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= $toggleIcon ?></span>
                    <span><?= $toggleLabel ?></span>
                </button>
            </div>
        <?php endif; ?>
    </header>

    <?php if (empty($bankAccounts)): ?>
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-warn-bg px-4 py-3 text-sm text-warn-ink" role="alert">
            <div class="flex items-center gap-2.5">
                <span class="ms-icon ms-icon-sm shrink-0" aria-hidden="true">warning</span>
                <span><strong>Nomor rekening belum diisi.</strong> Lengkapi rekening pengembalian dana untuk unit ini.</span>
            </div>
            <?php if ($canAddBank): ?>
                <button type="button" class="inline-flex min-h-9 cursor-pointer items-center gap-1 rounded-[10px] border-0 bg-amber-600 px-3.5 text-xs font-semibold text-white hover:bg-amber-700" data-dialog-open="add-bank-dialog">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                    <span>Isi Rekening</span>
                </button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div data-mpz-tabs="1" data-initial-tab="<?= esc($initialTab) ?>" class="space-y-4">
        <div class="overflow-x-auto border-b border-cool-gray" role="tablist" aria-label="Bagian detail unit MPZ">
            <div class="inline-flex min-w-max items-center gap-1">
                <button
                    type="button"
                    id="tab-btn-profil"
                    role="tab"
                    data-tab-target="profil"
                    aria-controls="tab-panel-profil"
                    aria-selected="<?= $initialTab === 'profil' ? 'true' : 'false' ?>"
                    tabindex="<?= $initialTab === 'profil' ? '0' : '-1' ?>"
                    class="mpz-tab-btn"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">domain</span>
                    <span>Profil</span>
                </button>

                <button
                    type="button"
                    id="tab-btn-pic"
                    role="tab"
                    data-tab-target="pic"
                    aria-controls="tab-panel-pic"
                    aria-selected="<?= $initialTab === 'pic' ? 'true' : 'false' ?>"
                    tabindex="<?= $initialTab === 'pic' ? '0' : '-1' ?>"
                    class="mpz-tab-btn"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">group</span>
                    <span>Akun PIC</span>
                    <?php if ($picTabCount > 0): ?>
                        <span class="mpz-tab-count tabular-nums"><?= $picTabCount ?></span>
                    <?php endif; ?>
                </button>

                <button
                    type="button"
                    id="tab-btn-rekening"
                    role="tab"
                    data-tab-target="rekening"
                    aria-controls="tab-panel-rekening"
                    aria-selected="<?= $initialTab === 'rekening' ? 'true' : 'false' ?>"
                    tabindex="<?= $initialTab === 'rekening' ? '0' : '-1' ?>"
                    class="mpz-tab-btn"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">account_balance_wallet</span>
                    <span>Rekening</span>
                    <?php if ($bankTabCount > 0): ?>
                        <span class="mpz-tab-count tabular-nums"><?= $bankTabCount ?></span>
                    <?php endif; ?>
                </button>

                <?php if ($hasHistoryTab): ?>
                    <button
                        type="button"
                        id="tab-btn-riwayat"
                        role="tab"
                        data-tab-target="riwayat"
                        aria-controls="tab-panel-riwayat"
                        aria-selected="<?= $initialTab === 'riwayat' ? 'true' : 'false' ?>"
                        tabindex="<?= $initialTab === 'riwayat' ? '0' : '-1' ?>"
                        class="mpz-tab-btn"
                    >
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">history</span>
                        <span>Riwayat &amp; Audit</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div id="tab-panel-profil" role="tabpanel" aria-labelledby="tab-btn-profil" data-tab-panel="profil" class="space-y-4" <?= $initialTab === 'profil' ? '' : 'hidden' ?>>
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <section class="rounded-2xl border border-cool-gray bg-white p-5 shadow-card" aria-labelledby="mpz-profile-mitra-lokasi">
                    <h2 id="mpz-profile-mitra-lokasi" class="mb-4 flex items-center gap-2 border-b border-cool-gray pb-2.5 text-base font-bold text-midnight">
                        <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">location_on</span>
                        <span>Data Mitra &amp; Lokasi</span>
                    </h2>
                    <dl class="divide-y divide-cool-gray/70 text-sm">
                        <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                            <dt class="font-medium text-slate-600">Kategori</dt>
                            <dd class="font-medium text-midnight"><?= esc($unit['category_name']) ?></dd>
                        </div>
                        <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                            <dt class="font-medium text-slate-600">Kanal &amp; Afiliasi</dt>
                            <dd class="flex flex-wrap items-center gap-1.5">
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold <?= $affBadgeTw ?>"><?= esc(mpz_affiliation_label($affType, $intType)) ?></span>
                                <?php if (! empty($unit['channel_name'])): ?>
                                    <span class="text-xs font-medium text-slate-600"><?= esc($unit['channel_name']) ?></span>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                            <dt class="font-medium text-slate-600">Regional</dt>
                            <dd class="font-medium text-midnight"><?= esc(! empty($unit['region_name']) ? $unit['region_name'] : 'Belum ditetapkan') ?></dd>
                        </div>
                        <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                            <dt class="font-medium text-slate-600">Alamat</dt>
                            <dd class="text-midnight"><?= esc(! empty($unit['address']) ? $unit['address'] : '-') ?></dd>
                        </div>
                        <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                            <dt class="font-medium text-slate-600">Kodepos</dt>
                            <dd class="font-medium tabular-nums text-midnight"><?= esc(! empty($unit['postal_code']) ? $unit['postal_code'] : '-') ?></dd>
                        </div>
                        <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                            <dt class="font-medium text-slate-600">Provinsi</dt>
                            <dd class="font-medium text-midnight"><?= esc(! empty($unit['province']) ? $unit['province'] : '-') ?></dd>
                        </div>
                        <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                            <dt class="font-medium text-slate-600">Kota</dt>
                            <dd class="font-medium text-midnight"><?= esc(! empty($unit['city']) ? $unit['city'] : (! empty($unit['regency']) ? $unit['regency'] : '-')) ?></dd>
                        </div>
                        <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                            <dt class="font-medium text-slate-600">Kecamatan</dt>
                            <dd class="font-medium text-midnight"><?= esc(! empty($unit['district']) ? $unit['district'] : '-') ?></dd>
                        </div>
                        <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                            <dt class="font-medium text-slate-600">Kelurahan</dt>
                            <dd class="font-medium text-midnight"><?= esc(! empty($unit['subdistrict']) ? $unit['subdistrict'] : '-') ?></dd>
                        </div>
                    </dl>
                </section>

                <section class="rounded-2xl border border-cool-gray bg-white p-5 shadow-card" aria-labelledby="mpz-profile-contact">
                    <h2 id="mpz-profile-contact" class="mb-4 flex items-center gap-2 border-b border-cool-gray pb-2.5 text-base font-bold text-midnight">
                        <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">contacts</span>
                        <span>Kontak</span>
                    </h2>
                    <dl class="divide-y divide-cool-gray/70 text-sm">
                        <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                            <dt class="font-medium text-slate-600">Nama Kontak (PIC)</dt>
                            <dd class="font-medium text-midnight"><?= esc(! empty($unit['pic_name']) ? $unit['pic_name'] : '-') ?></dd>
                        </div>
                        <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                            <dt class="font-medium text-slate-600">Telepon</dt>
                            <dd class="tabular-nums text-midnight">
                                <?php if (preg_match('/^\+?[0-9]+$/D', $telephone)): ?>
                                    <a class="font-medium text-royal-blue hover:text-info-ink hover:underline" href="tel:<?= esc($telephone) ?>"><?= esc($unit['phone']) ?></a>
                                <?php else: ?>
                                    <?= esc(! empty($unit['phone']) ? $unit['phone'] : '-') ?>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[11rem_1fr]">
                            <dt class="font-medium text-slate-600">Email</dt>
                            <dd class="break-all text-midnight">
                                <?php if (! empty($unit['email'])): ?>
                                    <a class="font-medium text-royal-blue hover:text-info-ink hover:underline" href="mailto:<?= str_replace('%40', '@', rawurlencode($unit['email'])) ?>"><?= esc($unit['email']) ?></a>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>

            <?php if ($extraRows !== []): ?>
                <section class="rounded-2xl border border-cool-gray bg-white p-5 shadow-card" aria-labelledby="mpz-profile-extra">
                    <h2 id="mpz-profile-extra" class="mb-4 flex items-center gap-2 border-b border-cool-gray pb-2.5 text-base font-bold text-midnight">
                        <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">info</span>
                        <span>Informasi Tambahan (Data Tersimpan)</span>
                    </h2>
                    <dl class="divide-y divide-cool-gray/70 text-sm">
                        <?php foreach ($extraRows as $row): ?>
                            <div class="grid grid-cols-1 gap-1 py-2.5 sm:grid-cols-[14rem_1fr]">
                                <dt class="font-medium text-slate-600"><?= esc($row['label']) ?></dt>
                                <dd class="text-midnight <?= ! empty($row['mono']) ? 'font-mono text-xs' : 'font-medium' ?>">
                                    <div><?= esc($row['value']) ?></div>
                                    <?php if (! empty($row['sub'])): ?>
                                        <div class="mt-0.5 text-xs font-normal text-slate-600"><?= esc($row['sub']) ?></div>
                                    <?php endif; ?>
                                </dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </section>
            <?php endif; ?>
        </div>

        <div id="tab-panel-pic" role="tabpanel" aria-labelledby="tab-btn-pic" data-tab-panel="pic" <?= $initialTab === 'pic' ? '' : 'hidden' ?>>
            <section class="rounded-2xl border border-cool-gray bg-white p-5 shadow-card" aria-labelledby="mpz-pic-access-heading">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray pb-2.5">
                    <div class="flex items-center gap-2">
                        <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">group</span>
                        <h2 id="mpz-pic-access-heading" class="text-base font-bold text-midnight">Akun Login PIC</h2>
                    </div>
                    <?php if ($canManageUsers): ?>
                        <a href="<?= esc($managePicUrl) ?>" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border border-royal-blue/25 bg-soft-blue px-3.5 text-sm font-semibold text-info-ink transition-colors hover:bg-royal-blue hover:text-white focus-visible:outline-2 focus-visible:outline-royal-blue">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">manage_accounts</span>
                            <span><?= $picTabCount > 0 ? 'Kelola di Manajemen Pengguna' : 'Buat Akun di Manajemen Pengguna' ?></span>
                        </a>
                    <?php endif; ?>
                </div>
                <?php if (empty($assignments)): ?>
                    <div class="rounded-xl border border-dashed border-cool-gray bg-cloud-white px-4 py-8 text-center">
                        <h3 class="text-sm font-bold text-midnight">Belum ada akun login PIC</h3>
                        <p class="mx-auto mt-1 max-w-md text-xs text-slate-600">
                            <?= $canManageUsers
                                ? 'Pembuatan akun login PIC dilakukan terpusat melalui menu Manajemen Pengguna.'
                                : 'Belum ada akun PIC yang ditugaskan khusus ke unit ini.' ?>
                        </p>
                        <?php if ($canManageUsers): ?>
                            <a href="<?= esc($managePicUrl) ?>" class="mt-4 inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">
                                <span class="ms-icon ms-icon-sm" aria-hidden="true">person_add</span>
                                <span>Buat Akun PIC</span>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <ul class="divide-y divide-cool-gray rounded-xl border border-cool-gray bg-cloud-white/50">
                        <?php foreach ($assignments as $a): ?>
                            <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                                <div class="min-w-0 space-y-0.5">
                                    <strong class="block font-semibold text-midnight"><?= esc($a['full_name']) ?></strong>
                                    <?php if (! empty($a['username'])): ?>
                                        <div class="text-xs text-slate-600">Username: <span class="rounded bg-white px-1.5 py-0.5 font-mono text-royal-blue ring-1 ring-cool-gray"><?= esc($a['username']) ?></span></div>
                                    <?php endif; ?>
                                    <div class="break-all text-xs text-slate-600"><?= esc($a['email']) ?> · <?= esc($a['role_name']) ?></div>
                                    <div class="text-xs text-slate-600">
                                        Login terakhir: <?= ! empty($a['last_login_at']) ? esc(mpz_format_date($a['last_login_at'], true)) . ' UTC' : 'Belum pernah login' ?>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <?= ! empty($a['revoked_at']) ? mpz_badge_html('REVOKED') : mpz_badge_html($a['user_status']) ?>
                                    <?php if (! empty($canManagePic) && empty($a['revoked_at']) && ($a['role_code'] ?? '') === 'mpz'): ?>
                                        <form
                                            method="post"
                                            action="<?= site_url('mpz/' . $unit['id'] . '/pic/' . $a['id'] . '/cabut') ?>"
                                            hx-boost="false"
                                            data-confirm="Cabut akses login PIC <?= esc($a['full_name']) ?> dari unit <?= esc($unit['name']) ?>? Akses terkait langsung tertutup."
                                            data-confirm-btn="Ya, Cabut"
                                            data-confirm-color="#dc2626"
                                        >
                                            <?= csrf_field() ?>
                                            <button type="submit" class="inline-flex min-h-10 cursor-pointer items-center rounded-[10px] border-0 bg-err-bg px-3 text-xs font-semibold text-err-ink transition-colors hover:bg-red-200 focus-visible:outline-2 focus-visible:outline-err-ink">Cabut</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>

        <div id="tab-panel-rekening" role="tabpanel" aria-labelledby="tab-btn-rekening" data-tab-panel="rekening" <?= $initialTab === 'rekening' ? '' : 'hidden' ?>>
            <section id="rekening-pengembalian" class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray px-5 py-4">
                    <h2 class="flex items-center gap-2 text-base font-bold text-midnight">
                        <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">account_balance_wallet</span>
                        <span>Rekening Pengembalian</span>
                    </h2>
                    <?php if ($canAddBank): ?>
                        <button type="button" class="inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-[10px] border border-royal-blue/25 bg-soft-blue px-3.5 text-sm font-semibold text-info-ink transition-colors hover:bg-royal-blue hover:text-white focus-visible:outline-2 focus-visible:outline-royal-blue" data-dialog-open="add-bank-dialog">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                            <span>Tambah Rekening</span>
                        </button>
                    <?php endif; ?>
                </div>
                <div class="mx-5 mt-4 flex items-start gap-2 rounded-xl border border-info-bg bg-soft-blue px-3.5 py-2.5 text-xs text-info-ink" role="note">
                    <span class="ms-icon ms-icon-sm mt-0.5 shrink-0" aria-hidden="true">info</span>
                    <span>Nomor rekening disimpan terenkripsi dan hanya menampilkan empat digit terakhir.</span>
                </div>

                <div class="p-5">
                    <?php if (empty($bankAccounts)): ?>
                        <div class="rounded-xl border border-dashed border-cool-gray bg-cloud-white px-4 py-8 text-center">
                            <h3 class="text-sm font-bold text-midnight">Belum ada rekening pengembalian</h3>
                            <p class="mt-1 text-xs text-slate-600">Pengembalian dana memerlukan rekening resmi atas nama lembaga.</p>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto rounded-xl border border-cool-gray">
                            <table class="w-full border-collapse text-sm">
                                <thead>
                                    <tr class="border-b border-cool-gray bg-table-head">
                                        <th class="px-3.5 py-3 text-left text-[0.7rem] font-bold uppercase tracking-wider text-slate-600">Bank</th>
                                        <th class="px-3.5 py-3 text-left text-[0.7rem] font-bold uppercase tracking-wider text-slate-600">Nomor (Termasking)</th>
                                        <th class="px-3.5 py-3 text-left text-[0.7rem] font-bold uppercase tracking-wider text-slate-600">Pemilik Rekening</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-cool-gray bg-white">
                                    <?php foreach ($bankAccounts as $acc): ?>
                                        <tr class="transition-colors duration-150 hover:bg-row-hover">
                                            <td class="px-3.5 py-3 align-middle" data-label="Bank">
                                                <strong class="font-semibold text-midnight"><?= esc($acc['bank_name']) ?></strong>
                                                <?php if ((int) $acc['is_primary'] === 1): ?>
                                                    <div class="mt-1"><span class="inline-flex items-center rounded-full bg-info-bg px-2 py-0.5 text-[0.68rem] font-semibold text-info-ink">Utama</span></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-3.5 py-3 align-middle" data-label="Nomor"><span class="rounded bg-cloud-white px-2 py-0.5 font-mono text-xs font-medium text-midnight ring-1 ring-cool-gray">****<?= esc($acc['account_number_last4']) ?></span></td>
                                            <td class="px-3.5 py-3 align-middle text-midnight" data-label="Pemilik"><?= esc($acc['account_holder']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <?php if ($hasHistoryTab): ?>
            <div id="tab-panel-riwayat" role="tabpanel" aria-labelledby="tab-btn-riwayat" data-tab-panel="riwayat" class="grid grid-cols-1 gap-4 <?= (! empty($groups) || ! empty($regionHistory)) && ! empty($audits) ? 'lg:grid-cols-2' : '' ?>" <?= $initialTab === 'riwayat' ? '' : 'hidden' ?>>
                <?php if (! empty($groups) || ! empty($regionHistory)): ?>
                    <section class="rounded-2xl border border-cool-gray bg-white p-5 shadow-card" aria-labelledby="mpz-profile-groups">
                        <h2 id="mpz-profile-groups" class="mb-4 flex items-center gap-2 border-b border-cool-gray pb-2.5 text-base font-bold text-midnight">
                            <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">hub</span>
                            <span>Grup dan Riwayat Wilayah</span>
                        </h2>
                        <?php if (! empty($groups)): ?>
                            <h3 class="mb-1.5 text-xs font-bold uppercase tracking-wider text-slate-600">Keanggotaan grup</h3>
                            <ul class="mb-4 divide-y divide-cool-gray rounded-xl border border-cool-gray bg-cloud-white/60">
                                <?php foreach ($groups as $g): ?>
                                    <li class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 text-sm">
                                        <div>
                                            <strong class="font-semibold text-midnight"><?= esc($g['group_name']) ?></strong>
                                            <div class="text-xs text-slate-600"><?= esc($g['group_type']) ?> | Sejak <?= esc(mpz_format_date($g['valid_from'])) ?><?= ! empty($g['valid_to']) ? ' s.d. ' . esc(mpz_format_date($g['valid_to'])) : '' ?></div>
                                        </div>
                                        <?= empty($g['valid_to']) ? mpz_badge_html('ACTIVE') : mpz_badge_html('INACTIVE') ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <?php if (! empty($regionHistory)): ?>
                            <h3 class="mb-1.5 text-xs font-bold uppercase tracking-wider text-slate-600">Riwayat wilayah</h3>
                            <ul class="divide-y divide-cool-gray rounded-xl border border-cool-gray bg-cloud-white/60">
                                <?php foreach ($regionHistory as $rh): ?>
                                    <li class="px-3.5 py-2.5 text-sm">
                                        <strong class="font-semibold text-midnight"><?= esc($rh['region_name']) ?></strong> <span class="text-slate-600">(<?= esc($rh['relationship_type']) ?>)</span>
                                        <div class="text-xs text-slate-600"><?= esc(mpz_format_date($rh['valid_from'])) ?> s.d. <?= ! empty($rh['valid_to']) ? esc(mpz_format_date($rh['valid_to'])) : 'Aktif' ?></div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <?php if (! empty($audits)): ?>
                    <section class="rounded-2xl border border-cool-gray bg-white p-5 shadow-card">
                        <div class="mb-4 flex items-center gap-2 border-b border-cool-gray pb-2.5">
                            <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">history</span>
                            <h2 class="text-base font-bold text-midnight">Jejak Audit Unit</h2>
                        </div>
                        <ul class="divide-y divide-cool-gray rounded-xl border border-cool-gray bg-cloud-white/50">
                            <?php foreach ($audits as $ev): ?>
                                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-sm">
                                    <div>
                                        <span class="rounded bg-white px-1.5 py-0.5 font-mono text-xs font-medium text-midnight ring-1 ring-cool-gray"><?= esc($ev['action']) ?></span>
                                        <div class="mt-0.5 text-xs text-slate-600"><?= esc(mpz_format_date($ev['occurred_at'], true)) ?> | <?= esc($ev['actor_email'] ?? 'Sistem') ?></div>
                                    </div>
                                    <?= mpz_badge_html($ev['result']) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($canManage): ?>
        <dialog id="status-dialog" class="app-dialog w-[min(30rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl border border-cool-gray bg-white p-0 shadow-dialog" aria-labelledby="status-dialog-title">
            <div class="flex items-center justify-between gap-4 border-b border-cool-gray bg-white px-5 py-4 text-midnight">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-soft-blue text-royal-blue" aria-hidden="true">
                        <span class="ms-icon ms-icon-sm">published_with_changes</span>
                    </span>
                    <h2 id="status-dialog-title" class="m-0 text-base font-bold text-midnight">Ubah Status Kemitraan</h2>
                </div>
                <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100 hover:text-midnight focus-visible:outline-2 focus-visible:outline-royal-blue" data-dialog-close="1" aria-label="Tutup dialog">
                    <span class="ms-icon" aria-hidden="true">close</span>
                </button>
            </div>
            <div class="p-5">
                <p class="mb-4 text-sm text-slate-600">Perubahan status tidak menghapus riwayat transaksi, wilayah, maupun keanggotaan grup.</p>
                <form method="post" action="<?= site_url('mpz/' . $unit['id'] . '/status') ?>" hx-disabled-elt="find button[type=submit]" class="space-y-4">
                    <?= csrf_field() ?>
                    <div>
                        <label for="status_change" class="mb-1 block text-sm font-semibold text-midnight">Status baru</label>
                        <select id="status_change" name="partnership_status" class="<?= $inputTw ?> cursor-pointer" required>
                            <?php foreach (mpz_partnership_statuses() as $key => $meta): ?>
                                <option value="<?= esc($key) ?>" <?= $unit['partnership_status'] === $key ? 'selected' : '' ?>><?= esc($meta['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="status_reason" class="mb-1 block text-sm font-semibold text-midnight">Alasan perubahan</label>
                        <input type="text" id="status_reason" name="reason" class="<?= $inputTw ?>" placeholder="Wajib saat menangguhkan atau menonaktifkan">
                    </div>
                    <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                        <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                        <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">Perbarui Status</button>
                    </div>
                </form>
            </div>
        </dialog>
    <?php endif; ?>

    <?php if ($canManage): ?>
        <dialog id="toggle-mpz-status-dialog" class="app-dialog w-[min(30rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl border border-cool-gray bg-white p-0 shadow-dialog" aria-labelledby="toggle-mpz-status-title">
            <div class="flex items-center justify-between gap-4 border-b border-cool-gray bg-white px-5 py-4 text-midnight">
                <h2 id="toggle-mpz-status-title" class="m-0 text-base font-bold text-midnight" data-mpz-toggle-title>Ubah Status MPZ</h2>
                <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100 hover:text-midnight focus-visible:outline-2 focus-visible:outline-royal-blue" data-dialog-close="1" aria-label="Tutup dialog">
                    <span class="ms-icon" aria-hidden="true">close</span>
                </button>
            </div>
            <div class="p-5">
                <p class="mb-4 text-sm text-slate-600" data-mpz-toggle-desc>Status unit MPZ akan diperbarui. Data dan akun PIC tetap tersimpan utuh.</p>
                <form id="toggle-mpz-status-form" method="post" action="<?= site_url('mpz/' . $unit['id'] . '/status') ?>" hx-boost="false">
                    <?= csrf_field() ?>
                    <input type="hidden" name="partnership_status" value="" data-mpz-toggle-status-input>
                    <input type="hidden" name="return_to" value="" data-mpz-toggle-return-input>
                    <div>
                        <label for="toggle_mpz_reason" class="mb-1 block text-sm font-semibold text-midnight">Catatan (opsional)</label>
                        <input
                            type="text"
                            id="toggle_mpz_reason"
                            name="reason"
                            class="<?= $inputTw ?>"
                            maxlength="500"
                            placeholder="Contoh: Kemitraan jeda sementara atau aktif kembali"
                        >
                    </div>
                    <div class="mt-4 flex justify-end gap-2 border-t border-cool-gray pt-3">
                        <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                        <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:opacity-90" data-mpz-toggle-submit>Simpan</button>
                    </div>
                </form>
            </div>
        </dialog>
    <?php endif; ?>

    <?php if ($canAddBank): ?>
        <dialog id="add-bank-dialog" class="app-dialog w-[min(34rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl border border-cool-gray bg-white p-0 shadow-dialog" aria-labelledby="add-bank-title">
            <div class="flex items-center justify-between gap-4 border-b border-cool-gray bg-white px-5 py-4 text-midnight">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-soft-blue text-royal-blue" aria-hidden="true">
                        <span class="ms-icon ms-icon-sm">account_balance_wallet</span>
                    </span>
                    <h2 id="add-bank-title" class="m-0 text-base font-bold text-midnight">Tambah Rekening Pengembalian</h2>
                </div>
                <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100 hover:text-midnight focus-visible:outline-2 focus-visible:outline-royal-blue" data-dialog-close="1" aria-label="Tutup dialog">
                    <span class="ms-icon" aria-hidden="true">close</span>
                </button>
            </div>
            <div class="p-5">
                <form method="post" action="<?= site_url('mpz/' . $unit['id'] . '/rekening') ?>" hx-disabled-elt="find button[type=submit]" class="space-y-4">
                    <?= csrf_field() ?>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="bank_name" class="mb-1 block text-sm font-semibold text-midnight">Nama bank</label>
                            <input type="text" id="bank_name" name="bank_name" class="<?= $inputTw ?>" placeholder="BSI / Bank Muamalat" required>
                        </div>
                        <div>
                            <label for="account_number" class="mb-1 block text-sm font-semibold text-midnight">Nomor rekening</label>
                            <input type="text" id="account_number" name="account_number" class="<?= $inputTw ?> tabular-nums font-mono" inputmode="numeric" pattern="[0-9]*" data-digits-only="1" maxlength="30" autocomplete="off" placeholder="6–30 digit angka" required>
                        </div>
                        <div class="sm:col-span-2">
                            <label for="account_holder" class="mb-1 block text-sm font-semibold text-midnight">Nama pemilik rekening</label>
                            <input type="text" id="account_holder" name="account_holder" class="<?= $inputTw ?>" placeholder="Sesuai buku rekening resmi lembaga" required>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm text-midnight">
                                <input type="checkbox" class="h-4 w-4 accent-royal-blue" name="is_primary" value="1" checked>
                                <span>Jadikan rekening utama</span>
                            </label>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                        <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                        <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Rekening Terenkripsi</button>
                    </div>
                </form>
            </div>
        </dialog>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
