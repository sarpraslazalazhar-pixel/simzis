<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$counts   = is_array($counts ?? null) ? $counts : [];
$selectTw = 'h-11 w-full rounded-[10px] border border-slate-300 bg-white pl-3 pr-8 text-sm text-midnight truncate hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$inputTw  = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$tabs = [
    ['key' => '', 'label' => 'Semua', 'count' => (int) ($counts['all'] ?? 0), 'alert' => false],
    ['key' => 'SUBMITTED', 'label' => 'Diajukan', 'count' => (int) ($counts['SUBMITTED'] ?? 0), 'alert' => true],
    ['key' => 'APPROVED', 'label' => 'Disetujui', 'count' => (int) ($counts['APPROVED'] ?? 0), 'alert' => false],
    ['key' => 'REJECTED', 'label' => 'Ditolak', 'count' => (int) ($counts['REJECTED'] ?? 0), 'alert' => false],
];
    $publicFormEnabled = ! isset($publicFormEnabled) || ! empty($publicFormEnabled);
    $unitsWithAccount  = is_array($unitsWithAccount ?? null) ? $unitsWithAccount : [];
    $canCreateAccount  = ! empty($canCreateAccount);
?>
<div class="mpz-page space-y-4">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Antrean Onboarding MPZ</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a
                href="<?= site_url('ajukan-akses') ?>"
                target="_blank"
                rel="noopener"
                hx-boost="false"
                class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight shadow-card transition-colors hover:bg-soft-blue hover:border-royal-blue/40 focus-visible:outline-2 focus-visible:outline-royal-blue sm:flex-none"
            >
                <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">open_in_new</span>
                <span><?= $publicFormEnabled ? 'Lihat Form Gabung MPZ' : 'Pratinjau Form Ditutup' ?></span>
            </a>
        </div>
    </header>

    <section
        class="flex flex-col gap-3 rounded-2xl border p-4 shadow-card sm:flex-row sm:items-center sm:justify-between sm:px-5 <?= $publicFormEnabled ? 'border-emerald-200 bg-emerald-50/70' : 'border-slate-300 bg-slate-100/80' ?>"
        aria-label="Pengaturan formulir publik Gabung MPZ"
    >
        <div class="flex min-w-0 items-start gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl <?= $publicFormEnabled ? 'bg-ok-bg text-ok-ink' : 'bg-white text-slate-600' ?>" aria-hidden="true">
                <span class="ms-icon ms-icon-sm"><?= $publicFormEnabled ? 'public' : 'public_off' ?></span>
            </span>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-sm font-bold text-midnight">Formulir Publik Gabung MPZ</h2>
                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[0.7rem] font-bold <?= $publicFormEnabled ? 'bg-ok-bg text-ok-ink' : 'bg-err-bg text-err-ink' ?>">
                        <?= $publicFormEnabled ? 'Aktif' : 'Nonaktif' ?>
                    </span>
                </div>
                <p class="mt-0.5 text-xs text-slate-700">
                    <?= $publicFormEnabled
                        ? 'Pengunjung dapat membuka halaman Gabung MPZ dan mengirim permohonan akses baru.'
                        : 'Tautan Gabung MPZ disembunyikan dari halaman masuk dan pengajuan baru ditutup sementara.' ?>
                </p>
            </div>
        </div>
        <form
            method="post"
            action="<?= site_url('akses/onboarding/pengaturan') ?>"
            hx-boost="false"
            class="shrink-0"
            data-confirm="<?= esc($publicFormEnabled ? 'Nonaktifkan formulir publik Gabung MPZ? Tautan di halaman masuk akan disembunyikan dan pengajuan baru ditutup sementara.' : 'Aktifkan kembali formulir publik Gabung MPZ?') ?>"
            data-confirm-btn="<?= $publicFormEnabled ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan' ?>"
            data-confirm-color="<?= $publicFormEnabled ? '#dc2626' : '#15803d' ?>"
        >
            <?= csrf_field() ?>
            <input type="hidden" name="enabled" value="<?= $publicFormEnabled ? '0' : '1' ?>">
            <button
                type="submit"
                class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 px-4 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-royal-blue sm:w-auto <?= $publicFormEnabled ? 'bg-err-bg text-err-ink hover:bg-red-200' : 'bg-ok-ink text-white hover:bg-emerald-800' ?>"
            >
                <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= $publicFormEnabled ? 'toggle_off' : 'toggle_on' ?></span>
                <span><?= $publicFormEnabled ? 'Nonaktifkan Gabung MPZ' : 'Aktifkan Gabung MPZ' ?></span>
            </button>
        </form>
    </section>

    <div class="overflow-x-auto pb-1">
        <nav class="inline-flex min-w-max items-center gap-1 rounded-xl bg-slate-200/70 p-1" aria-label="Filter status permohonan">
            <?php foreach ($tabs as $tab): ?>
                <?php
                $isActive = $statusFilter === $tab['key'];
                $tabUrl   = site_url('akses/onboarding' . ($tab['key'] !== '' ? '?status=' . $tab['key'] : ''));
                ?>
                <a
                    href="<?= esc($tabUrl) ?>"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-royal-blue <?= $isActive ? 'bg-white text-royal-blue shadow-card' : 'text-slate-700 hover:bg-white/60 hover:text-midnight' ?>"
                    <?= $isActive ? 'aria-current="page"' : '' ?>
                >
                    <span><?= esc($tab['label']) ?></span>
                    <span class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[0.68rem] font-bold tabular-nums <?= $isActive ? 'bg-soft-blue text-royal-blue' : ($tab['alert'] && $tab['count'] > 0 ? 'bg-warn-bg text-warn-ink' : 'bg-white/80 text-slate-700') ?>"><?= $tab['count'] ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>

    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5" aria-label="Filter antrean onboarding">
        <form
            method="get"
            action="<?= site_url('akses/onboarding') ?>"
            hx-get="<?= site_url('akses/onboarding') ?>"
            hx-target="#onboarding-results"
            hx-select="#onboarding-results"
            hx-swap="outerHTML"
            hx-push-url="true"
            hx-trigger="submit, change from:#onb_status, keyup changed delay:300ms from:#onb_q"
            hx-indicator="#htmx-progress"
        >
            <div class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,0.9fr)_auto]">
                <div class="sm:col-span-2 lg:col-span-1">
                    <label for="onb_q" class="mb-1 block text-xs font-semibold text-slate-700">Cari Permohonan</label>
                    <div class="relative flex items-center">
                        <input
                            type="search"
                            id="onb_q"
                            name="q"
                            class="min-h-11 w-full min-w-0 rounded-[10px] border border-slate-300 bg-white pl-3.5 pr-11 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors"
                            value="<?= esc($q) ?>"
                            placeholder="Cari kode, nama mitra, kota, nama PIC, atau email..."
                            data-shortcut-search="1"
                        >
                        <button type="submit" class="absolute right-0.5 inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[8px] border-0 bg-transparent text-slate-600 transition-colors hover:bg-soft-blue hover:text-royal-blue focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:-outline-offset-2" aria-label="Cari permohonan">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">search</span>
                        </button>
                    </div>
                </div>

                <div>
                    <label for="onb_status" class="mb-1 block text-xs font-semibold text-slate-700">Status</label>
                    <select id="onb_status" name="status" class="<?= $selectTw ?>">
                        <option value="">Semua Status</option>
                        <option value="SUBMITTED" <?= $statusFilter === 'SUBMITTED' ? 'selected' : '' ?>>Diajukan</option>
                        <option value="APPROVED" <?= $statusFilter === 'APPROVED' ? 'selected' : '' ?>>Disetujui</option>
                        <option value="REJECTED" <?= $statusFilter === 'REJECTED' ? 'selected' : '' ?>>Ditolak</option>
                    </select>
                </div>

                <div class="flex gap-2">
                    <a
                        href="<?= site_url('akses/onboarding') ?>"
                        class="inline-flex min-h-11 flex-1 items-center justify-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue hover:border-royal-blue/40 focus-visible:outline-2 focus-visible:outline-royal-blue lg:flex-none"
                    >Reset</a>
                </div>
            </div>
        </form>
    </section>

    <div id="onboarding-results" class="space-y-4">
        <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card" aria-label="Daftar permohonan Gabung MPZ">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray px-4 py-3 sm:px-5">
                <h2 class="text-sm font-bold text-midnight">Daftar Permohonan</h2>
                <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= count($requests) ?> permohonan</span>
            </div>

            <?php if (empty($requests)): ?>
                <div class="px-4 py-12 text-center">
                    <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-soft-blue text-royal-blue" aria-hidden="true">
                        <span class="ms-icon">how_to_reg</span>
                    </div>
                    <p class="text-sm font-bold text-midnight">Belum ada permohonan Gabung MPZ</p>
                    <p class="mt-1 text-xs text-slate-600">Permohonan yang dikirim mitra melalui halaman Gabung MPZ akan tampil di sini.</p>
                    <a
                        href="<?= site_url('ajukan-akses') ?>"
                        target="_blank"
                        rel="noopener"
                        hx-boost="false"
                        class="mt-4 inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue"
                    >
                        <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">open_in_new</span>
                        <span>Buka Form Gabung MPZ</span>
                    </a>
                </div>
            <?php else: ?>
                <div class="hidden overflow-x-auto lg:block">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead class="bg-table-head text-xs font-bold text-slate-600">
                            <tr>
                                <th class="px-4 py-3 sm:px-5">Kode &amp; Waktu</th>
                                <th class="px-4 py-3">Mitra &amp; Lokasi</th>
                                <th class="px-4 py-3">Kontak (PIC)</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right sm:px-5">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-cool-gray/80">
                            <?php foreach ($requests as $req): ?>
                                <?php
                                $reqId      = (int) $req['id'];
                                $unitTitle  = ! empty($req['existing_unit_name']) ? (string) $req['existing_unit_name'] : (string) ($req['proposed_unit_name'] ?? '');
                                $affType    = strtoupper((string) ($req['affiliation_type'] ?? ''));
                                $intType    = strtoupper((string) ($req['internal_type'] ?? ''));
                                $affBadgeTw = $affType === 'EXTERNAL'
                                    ? 'bg-ext-bg text-ext-ink'
                                    : ($intType === 'CABANG' ? 'bg-info-bg text-info-ink' : 'bg-ok-bg text-ok-ink');
                                $locText    = mpz_format_location($req);
                                $hasBank       = ! empty($req['bank_account_last4']);
                                $canDecide     = in_array($req['status'], ['SUBMITTED', 'REVISION_REQUESTED'], true);
                                $approvedUnit  = ($req['status'] ?? '') === 'APPROVED' && ! empty($req['unit_id']) ? (int) $req['unit_id'] : 0;
                                $hasMpzAccount = $approvedUnit > 0 && isset($unitsWithAccount[$approvedUnit]);
                                $needsAccount  = $approvedUnit > 0 && ! $hasMpzAccount;
                                ?>
                                <tr class="transition-colors hover:bg-row-hover">
                                    <td class="whitespace-nowrap px-4 py-3.5 align-top sm:px-5">
                                        <span class="inline-flex rounded-md bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-midnight"><?= esc($req['request_code']) ?></span>
                                        <div class="mt-1 text-xs tabular-nums text-slate-600"><?= esc(mpz_format_date($req['created_at'], true)) ?></div>
                                    </td>
                                    <td class="px-4 py-3.5 align-top">
                                        <div class="font-semibold text-midnight"><?= esc($unitTitle) ?></div>
                                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[0.68rem] font-bold <?= esc(mpz_category_badge_class((string) ($req['category_code'] ?? ''), (string) ($req['entity_group'] ?? ''))) ?>"><?= esc($req['category_name']) ?></span>
                                            <?php if ($affType !== ''): ?>
                                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[0.68rem] font-bold <?= $affBadgeTw ?>"><?= esc(mpz_affiliation_label($affType, $intType)) ?></span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[0.68rem] font-semibold text-slate-600">Afiliasi: Ditentukan LAZ</span>
                                            <?php endif; ?>
                                            <?php if ($hasBank): ?>
                                                <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 font-mono text-[0.68rem] font-semibold text-slate-800">
                                                    <span class="ms-icon text-[13px]" aria-hidden="true">account_balance_wallet</span>
                                                    <span><?= esc(trim((string) ($req['bank_name'] ?? '')) . ' ****' . (string) $req['bank_account_last4']) ?></span>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($locText !== ''): ?>
                                            <div class="mt-1 text-xs text-slate-600"><?= esc($locText) ?></div>
                                        <?php endif; ?>
                                        <?php if (! empty($req['region_name'])): ?>
                                            <div class="mt-0.5 text-xs text-slate-500">Wilayah lama: <?= esc($req['region_name']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5 align-top">
                                        <div class="font-medium text-midnight">
                                            <?= esc($req['applicant_name']) ?>
                                            <?php if (! empty($req['applicant_title'])): ?>
                                                <span class="text-xs font-normal text-slate-600">(<?= esc($req['applicant_title']) ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="mt-0.5 text-xs text-slate-600"><?= esc($req['applicant_email']) ?></div>
                                        <?php if (! empty($req['applicant_phone'])): ?>
                                            <div class="mt-0.5 text-xs tabular-nums text-slate-600"><?= esc($req['applicant_phone']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5 align-top">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <?= mpz_badge_html($req['status']) ?>
                                            <?php if ($approvedUnit > 0): ?>
                                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[0.68rem] font-bold <?= $hasMpzAccount ? 'bg-ok-bg text-ok-ink' : 'bg-warn-bg text-warn-ink' ?>">
                                                    <?= $hasMpzAccount ? 'Akun aktif' : 'Menunggu akun' ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (! empty($req['review_note'])): ?>
                                            <div class="mt-1 max-w-xs text-xs text-slate-600"><?= esc($req['review_note']) ?></div>
                                        <?php endif; ?>
                                        <?php if (! $canDecide && ! empty($req['reviewer_name'])): ?>
                                            <div class="mt-1 text-[0.72rem] text-slate-500">Oleh <?= esc($req['reviewer_name']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-right align-top sm:px-5">
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            <?php if ($needsAccount && $canCreateAccount): ?>
                                                <a
                                                    href="<?= site_url('akses/pengguna?tab=mpz&create_unit=' . $approvedUnit) ?>"
                                                    class="inline-flex min-h-10 items-center gap-1.5 rounded-[10px] bg-royal-blue px-3.5 text-xs font-semibold text-white transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue"
                                                >
                                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">person_add</span>
                                                    <span>Buat Akun</span>
                                                </a>
                                            <?php endif; ?>
                                            <button
                                                type="button"
                                                data-dialog-open="onb-dialog-<?= $reqId ?>"
                                                class="inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-[10px] border-0 px-3.5 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-royal-blue <?= $canDecide ? 'bg-soft-blue text-royal-blue hover:bg-info-bg' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>"
                                            >
                                                <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= $canDecide ? 'fact_check' : 'visibility' ?></span>
                                                <span><?= $canDecide ? 'Detail &amp; Proses' : 'Detail' ?></span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile & Tablet Cards -->
                <div class="divide-y divide-cool-gray lg:hidden">
                    <?php foreach ($requests as $req): ?>
                        <?php
                        $reqId      = (int) $req['id'];
                        $unitTitle  = ! empty($req['existing_unit_name']) ? (string) $req['existing_unit_name'] : (string) ($req['proposed_unit_name'] ?? '');
                        $affType    = strtoupper((string) ($req['affiliation_type'] ?? ''));
                        $intType    = strtoupper((string) ($req['internal_type'] ?? ''));
                        $affBadgeTw = $affType === 'EXTERNAL'
                            ? 'bg-ext-bg text-ext-ink'
                            : ($intType === 'CABANG' ? 'bg-info-bg text-info-ink' : 'bg-ok-bg text-ok-ink');
                        $locText    = mpz_format_location($req);
                        $hasBank       = ! empty($req['bank_account_last4']);
                        $canDecide     = in_array($req['status'], ['SUBMITTED', 'REVISION_REQUESTED'], true);
                        $approvedUnit  = ($req['status'] ?? '') === 'APPROVED' && ! empty($req['unit_id']) ? (int) $req['unit_id'] : 0;
                        $hasMpzAccount = $approvedUnit > 0 && isset($unitsWithAccount[$approvedUnit]);
                        $needsAccount  = $approvedUnit > 0 && ! $hasMpzAccount;
                        ?>
                        <article class="space-y-2.5 p-4">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <span class="inline-flex rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[0.72rem] font-semibold text-midnight"><?= esc($req['request_code']) ?></span>
                                    <h3 class="mt-1 text-sm font-bold text-midnight"><?= esc($unitTitle) ?></h3>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <?= mpz_badge_html($req['status']) ?>
                                    <?php if ($approvedUnit > 0): ?>
                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[0.66rem] font-bold <?= $hasMpzAccount ? 'bg-ok-bg text-ok-ink' : 'bg-warn-bg text-warn-ink' ?>">
                                            <?= $hasMpzAccount ? 'Akun aktif' : 'Menunggu akun' ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="rounded-full px-2 py-0.5 text-[0.68rem] font-bold <?= esc(mpz_category_badge_class((string) ($req['category_code'] ?? ''), (string) ($req['entity_group'] ?? ''))) ?>"><?= esc($req['category_name']) ?></span>
                                <?php if ($affType !== ''): ?>
                                    <span class="rounded-full px-2 py-0.5 text-[0.68rem] font-bold <?= $affBadgeTw ?>"><?= esc(mpz_affiliation_label($affType, $intType)) ?></span>
                                <?php else: ?>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[0.68rem] font-semibold text-slate-600">Afiliasi: Ditentukan LAZ</span>
                                <?php endif; ?>
                                <?php if ($hasBank): ?>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 font-mono text-[0.68rem] font-semibold text-slate-800"><?= esc(trim((string) ($req['bank_name'] ?? '')) . ' ****' . (string) $req['bank_account_last4']) ?></span>
                                <?php endif; ?>
                            </div>

                            <?php if ($locText !== ''): ?>
                                <p class="text-xs text-slate-600"><?= esc($locText) ?></p>
                            <?php endif; ?>

                            <div class="text-xs text-slate-700">
                                <strong><?= esc($req['applicant_name']) ?></strong> · <?= esc($req['applicant_email']) ?>
                                <?php if (! empty($req['applicant_phone'])): ?>
                                    · <?= esc($req['applicant_phone']) ?>
                                <?php endif; ?>
                            </div>

                            <div class="flex flex-wrap gap-2 pt-1">
                                <?php if ($needsAccount && $canCreateAccount): ?>
                                    <a
                                        href="<?= site_url('akses/pengguna?tab=mpz&create_unit=' . $approvedUnit) ?>"
                                        class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-[10px] bg-royal-blue px-4 text-xs font-semibold text-white transition-colors hover:bg-royal-blue-hover"
                                    >
                                        <span class="ms-icon ms-icon-sm" aria-hidden="true">person_add</span>
                                        <span>Buat Akun</span>
                                    </a>
                                <?php endif; ?>
                                <button
                                    type="button"
                                    data-dialog-open="onb-dialog-<?= $reqId ?>"
                                    class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 px-4 text-xs font-semibold <?= $canDecide ? 'bg-soft-blue text-royal-blue' : 'bg-slate-100 text-slate-700' ?>"
                                >
                                    <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= $canDecide ? 'fact_check' : 'visibility' ?></span>
                                    <span><?= $canDecide ? 'Detail &amp; Proses' : 'Lihat Detail' ?></span>
                                </button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- Detail & Decision Dialogs -->
        <?php foreach ($requests as $req): ?>
            <?php
            $reqId     = (int) $req['id'];
            $unitTitle = ! empty($req['existing_unit_name']) ? (string) $req['existing_unit_name'] : (string) ($req['proposed_unit_name'] ?? '');
            $affType   = strtoupper((string) ($req['affiliation_type'] ?? ''));
            $intType   = strtoupper((string) ($req['internal_type'] ?? ''));
            $locText   = mpz_format_location($req);
            $hasBank       = ! empty($req['bank_account_last4']);
            $canDecide     = in_array($req['status'], ['SUBMITTED', 'REVISION_REQUESTED'], true);
            $approvedUnit  = ($req['status'] ?? '') === 'APPROVED' && ! empty($req['unit_id']) ? (int) $req['unit_id'] : 0;
            $hasMpzAccount = $approvedUnit > 0 && isset($unitsWithAccount[$approvedUnit]);
            $needsAccount  = $approvedUnit > 0 && ! $hasMpzAccount;
            ?>
            <dialog id="onb-dialog-<?= $reqId ?>" class="app-dialog mpz-quick-dialog w-[min(94vw,38rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="onb-title-<?= $reqId ?>">
                <div class="flex shrink-0 items-center justify-between gap-3 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
                    <div class="min-w-0">
                        <h2 id="onb-title-<?= $reqId ?>" class="truncate text-base font-bold text-midnight"><?= esc($unitTitle) ?></h2>
                        <p class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-600">
                            <span class="font-mono font-semibold text-midnight"><?= esc($req['request_code']) ?></span>
                            <span>· <?= esc(mpz_format_date($req['created_at'], true)) ?></span>
                        </p>
                    </div>
                    <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
                        <span class="ms-icon" aria-hidden="true">close</span>
                    </button>
                </div>

                <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5">
                    <dl class="grid grid-cols-1 gap-x-5 gap-y-3 rounded-xl border border-cool-gray bg-cloud-white/70 p-4 text-xs sm:grid-cols-2">
                        <div>
                            <dt class="font-semibold text-slate-500">Kategori</dt>
                            <dd class="mt-0.5 font-semibold text-midnight"><?= esc($req['category_name']) ?></dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-slate-500">Afiliasi</dt>
                            <dd class="mt-0.5 font-semibold text-midnight"><?= $affType !== '' ? esc(mpz_affiliation_label($affType, $intType)) : 'Ditentukan oleh Pihak LAZ saat persetujuan' ?></dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="font-semibold text-slate-500">Alamat</dt>
                            <dd class="mt-0.5 text-midnight"><?= ! empty($req['address']) ? esc((string) $req['address']) : '<span class="text-slate-400">Belum diisi</span>' ?></dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-slate-500">Kodepos</dt>
                            <dd class="mt-0.5 tabular-nums text-midnight"><?= ! empty($req['postal_code']) ? esc((string) $req['postal_code']) : '-' ?></dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-slate-500">Provinsi / Kota / Kec. / Kel.</dt>
                            <dd class="mt-0.5 text-midnight"><?= $locText !== '' ? esc($locText) : '-' ?></dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-slate-500">Nama Kontak (PIC)</dt>
                            <dd class="mt-0.5 font-semibold text-midnight">
                                <?= esc($req['applicant_name']) ?>
                                <?php if (! empty($req['applicant_title'])): ?>
                                    <span class="font-normal text-slate-600">(<?= esc($req['applicant_title']) ?>)</span>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-slate-500">Telepon / Email</dt>
                            <dd class="mt-0.5 break-all text-midnight">
                                <?= esc($req['applicant_email']) ?>
                                <?php if (! empty($req['applicant_phone'])): ?>
                                    <br><span class="tabular-nums text-slate-700"><?= esc($req['applicant_phone']) ?></span>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <?php if ($hasBank): ?>
                            <div class="sm:col-span-2">
                                <dt class="font-semibold text-slate-500">Rekening Pengembalian</dt>
                                <dd class="mt-0.5 font-medium text-midnight">
                                    <?= esc((string) ($req['bank_name'] ?? '')) ?> ·
                                    <span class="font-mono font-bold">****<?= esc((string) $req['bank_account_last4']) ?></span>
                                    a.n. <?= esc((string) ($req['bank_account_holder'] ?? '-')) ?>
                                    <span class="ml-1 rounded-full bg-warn-bg px-2 py-0.5 text-[0.65rem] font-semibold text-warn-ink">Menunggu verifikasi</span>
                                </dd>
                            </div>
                        <?php endif; ?>
                        <?php if (! empty($req['notes'])): ?>
                            <div class="sm:col-span-2">
                                <dt class="font-semibold text-slate-500">Catatan Tambahan</dt>
                                <dd class="mt-0.5 text-midnight"><?= esc((string) $req['notes']) ?></dd>
                            </div>
                        <?php endif; ?>
                    </dl>

                    <?php if ($canDecide): ?>
                        <?php
                        $isNewUnit      = empty($req['unit_id']);
                        $reqCatMeta     = mpz_primary_category_meta((string) ($req['category_code'] ?? ''), (string) ($req['entity_group'] ?? ''));
                        $forcesExternal = in_array($reqCatMeta['group'], ['YAYASAN', 'KOMUNITAS'], true);
                        ?>
                        <form method="post" action="<?= site_url('akses/onboarding/' . $reqId . '/putusan') ?>" hx-boost="false" class="space-y-3 border-t border-cool-gray pt-4" data-onb-decision-form="1">
                            <?= csrf_field() ?>
                            <div>
                                <label for="decision-<?= $reqId ?>" class="mb-1 block text-sm font-semibold text-midnight">Keputusan *</label>
                                <select id="decision-<?= $reqId ?>" name="decision" class="<?= $selectTw ?>" data-onb-decision-select="1" required>
                                    <option value="APPROVED">Setujui &amp; buat unit Data MPZ (akun dibuat menyusul)</option>
                                    <option value="REJECTED">Tolak permohonan</option>
                                </select>
                            </div>

                            <?php if ($isNewUnit): ?>
                                <div class="space-y-2.5 rounded-xl border border-info-bg bg-soft-blue/50 p-3.5" data-onb-aff-box="1">
                                    <p class="text-xs font-bold text-midnight">Penentuan Afiliasi oleh Pihak LAZ</p>
                                    <?php if ($forcesExternal): ?>
                                        <input type="hidden" name="affiliation_type" value="EXTERNAL">
                                        <p class="inline-flex items-center gap-1.5 rounded-full bg-ext-bg px-2.5 py-1 text-xs font-bold text-ext-ink">Eksternal</p>
                                        <p class="text-xs text-slate-600">Kategori Yayasan dan Komunitas otomatis berstatus Eksternal.</p>
                                    <?php else: ?>
                                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            <div>
                                                <label for="onb-aff-<?= $reqId ?>" class="mb-1 block text-xs font-semibold text-midnight">Afiliasi *</label>
                                                <select id="onb-aff-<?= $reqId ?>" name="affiliation_type" class="<?= $selectTw ?>" data-onb-aff-select="1" required>
                                                    <option value="INTERNAL" <?= $affType !== 'EXTERNAL' ? 'selected' : '' ?>>Internal</option>
                                                    <option value="EXTERNAL" <?= $affType === 'EXTERNAL' ? 'selected' : '' ?>>Eksternal</option>
                                                </select>
                                            </div>
                                            <div data-onb-internal-wrap="1" <?= $affType === 'EXTERNAL' ? 'hidden' : '' ?>>
                                                <label for="onb-int-<?= $reqId ?>" class="mb-1 block text-xs font-semibold text-midnight">Status Internal *</label>
                                                <select id="onb-int-<?= $reqId ?>" name="internal_type" class="<?= $selectTw ?>" data-onb-internal-select="1" <?= $affType === 'EXTERNAL' ? 'disabled' : 'required' ?>>
                                                    <option value="">Pilih Mitra / Cabang</option>
                                                    <option value="MITRA" <?= $intType === 'MITRA' ? 'selected' : '' ?>>Mitra</option>
                                                    <option value="CABANG" <?= $intType === 'CABANG' ? 'selected' : '' ?>>Cabang</option>
                                                </select>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <div>
                                <label for="note-<?= $reqId ?>" class="mb-1 block text-sm font-semibold text-midnight">Catatan Alasan</label>
                                <textarea id="note-<?= $reqId ?>" name="review_note" class="<?= $inputTw ?>" rows="2" placeholder="Wajib diisi jika menolak permohonan."></textarea>
                            </div>
                            <div class="flex justify-end gap-2 pt-1">
                                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Keputusan</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-cool-gray pt-3 text-xs text-slate-600">
                            <span class="flex flex-wrap items-center gap-1.5">
                                <span>Status:</span>
                                <?= mpz_badge_html($req['status']) ?>
                                <?php if ($approvedUnit > 0): ?>
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[0.68rem] font-bold <?= $hasMpzAccount ? 'bg-ok-bg text-ok-ink' : 'bg-warn-bg text-warn-ink' ?>">
                                        <?= $hasMpzAccount ? 'Akun aktif' : 'Menunggu akun' ?>
                                    </span>
                                <?php endif; ?>
                                <span>· Diputus oleh <strong><?= esc($req['reviewer_name'] ?? 'Sistem') ?></strong></span>
                            </span>
                            <div class="flex items-center gap-2">
                                <?php if ($needsAccount && $canCreateAccount): ?>
                                    <a
                                        href="<?= site_url('akses/pengguna?tab=mpz&create_unit=' . $approvedUnit) ?>"
                                        class="inline-flex min-h-10 items-center gap-1.5 rounded-[10px] bg-royal-blue px-3.5 text-xs font-semibold text-white transition-colors hover:bg-royal-blue-hover"
                                    >
                                        <span class="ms-icon ms-icon-sm" aria-hidden="true">person_add</span>
                                        <span>Buat Akun</span>
                                    </a>
                                <?php endif; ?>
                                <button type="button" class="inline-flex min-h-10 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-xs font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Tutup</button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </dialog>
        <?php endforeach; ?>
    </div>
</div>
<?= $this->endSection() ?>
