<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$inputTw  = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$selectTw = 'h-11 w-full rounded-[10px] border border-slate-300 bg-white pl-3 pr-8 text-sm text-midnight truncate hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';

$groupBadge = static function (string $group): string {
    return match ($group) {
        'YPI Al Azhar'     => 'bg-emerald-100 text-emerald-900',
        'Perlu konfirmasi' => 'bg-warn-bg text-warn-ink',
        default            => 'bg-sky-100 text-sky-900',
    };
};

$levelBadge = static function (string $level): string {
    return match ($level) {
        'TK'    => 'bg-amber-100 text-amber-900',
        'SD'    => 'bg-blue-100 text-blue-900',
        'SMP'   => 'bg-violet-100 text-violet-900',
        'SMA'   => 'bg-teal-100 text-teal-900',
        default => 'bg-slate-100 text-slate-700',
    };
};

$emailTypeBadge = static function (string $type): string {
    return match ($type) {
        'Sekolah' => 'bg-ok-bg text-ok-ink',
        'Bersama' => 'bg-info-bg text-info-ink',
        'Rujukan' => 'bg-warn-bg text-warn-ink',
        default   => 'bg-slate-100 text-slate-700',
    };
};

$canManage = ! empty($canManage);
$resetUrl  = site_url('sekolah-al-azhar');
?>
<div class="mpz-page space-y-4">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Sekolah Al Azhar</h1>
            <p class="mt-0.5 text-sm text-slate-600">
                Direktori sekolah jaringan Al Azhar. Pilih sekolah untuk dijadikan Mitra MPZ tanpa mengetik ulang data.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($canManage): ?>
                <button
                    type="button"
                    data-dialog-open="add-school-dialog"
                    class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card hover:bg-royal-blue-hover"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                    <span>Tambah Sekolah</span>
                </button>
            <?php endif; ?>
            <a
                href="<?= site_url('mpz') ?>"
                class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue hover:border-royal-blue/40 focus-visible:outline-2 focus-visible:outline-royal-blue"
            >
                <span class="ms-icon ms-icon-sm" aria-hidden="true">account_balance</span>
                <span>Lihat Data MPZ</span>
            </a>
        </div>
    </header>

    <!-- Summary KPI Strip -->
    <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6" aria-label="Ringkasan direktori sekolah">
        <article class="rounded-2xl border border-cool-gray bg-white p-3.5 shadow-card">
            <div class="text-[0.72rem] font-semibold text-slate-600">Total Sekolah</div>
            <div class="mt-1 text-xl font-bold tabular-nums text-midnight"><?= number_format((int) ($summary['total'] ?? 0), 0, ',', '.') ?></div>
        </article>
        <article class="rounded-2xl border border-emerald-200 bg-emerald-50/50 p-3.5 shadow-card">
            <div class="text-[0.72rem] font-semibold text-emerald-900">YPI Al Azhar</div>
            <div class="mt-1 text-xl font-bold tabular-nums text-emerald-900"><?= number_format((int) ($summary['ypi'] ?? 0), 0, ',', '.') ?></div>
        </article>
        <article class="rounded-2xl border border-sky-200 bg-sky-50/50 p-3.5 shadow-card">
            <div class="text-[0.72rem] font-semibold text-sky-900">Indikasi Mitra</div>
            <div class="mt-1 text-xl font-bold tabular-nums text-sky-900"><?= number_format((int) ($summary['indikasi'] ?? 0), 0, ',', '.') ?></div>
        </article>
        <article class="rounded-2xl border border-amber-200 bg-amber-50/60 p-3.5 shadow-card">
            <div class="text-[0.72rem] font-semibold text-warn-ink">Perlu Konfirmasi</div>
            <div class="mt-1 text-xl font-bold tabular-nums text-warn-ink"><?= number_format((int) ($summary['konfirmasi'] ?? 0), 0, ',', '.') ?></div>
        </article>
        <article class="rounded-2xl border border-blue-200 bg-soft-blue p-3.5 shadow-card">
            <div class="text-[0.72rem] font-semibold text-royal-blue">Sudah Mitra</div>
            <div class="mt-1 text-xl font-bold tabular-nums text-royal-blue"><?= number_format((int) ($summary['mitra'] ?? 0), 0, ',', '.') ?></div>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-3.5 shadow-card">
            <div class="text-[0.72rem] font-semibold text-slate-600">Belum Mitra</div>
            <div class="mt-1 text-xl font-bold tabular-nums text-midnight"><?= number_format((int) ($summary['belum_mitra'] ?? 0), 0, ',', '.') ?></div>
        </article>
    </section>

    <!-- Filters -->
    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5" aria-label="Filter sekolah">
        <form
            id="schools-filter-form"
            method="get"
            action="<?= site_url('sekolah-al-azhar') ?>"
            hx-get="<?= site_url('sekolah-al-azhar') ?>"
            hx-target="#schools-results"
            hx-select="#schools-results"
            hx-swap="outerHTML"
            hx-push-url="true"
            hx-trigger="submit, change from:#sch_level, change from:#sch_group, change from:#sch_province, change from:#sch_status, change from:#sch_per_page, keyup changed delay:300ms from:#sch_q"
            hx-indicator="#htmx-progress"
        >
            <div class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.5fr)_0.65fr_0.95fr_1fr_0.95fr_0.6fr_auto]">
                <div class="sm:col-span-2 lg:col-span-1">
                    <label for="sch_q" class="mb-1 block text-xs font-semibold text-slate-700">Cari Sekolah</label>
                    <div class="relative flex items-center">
                        <input
                            type="search"
                            id="sch_q"
                            name="q"
                            class="min-h-11 w-full min-w-0 rounded-[10px] border border-slate-300 bg-white pl-3.5 pr-11 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors"
                            value="<?= esc($filters['q']) ?>"
                            placeholder="Nama sekolah, NPSN, kota, email..."
                            data-shortcut-search="1"
                        >
                        <button type="submit" class="absolute right-0.5 inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[8px] border-0 bg-transparent text-slate-600 transition-colors hover:bg-soft-blue hover:text-royal-blue" aria-label="Cari sekolah">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">search</span>
                        </button>
                    </div>
                </div>

                <div>
                    <label for="sch_level" class="mb-1 block text-xs font-semibold text-slate-700">Jenjang</label>
                    <select id="sch_level" name="level" class="<?= $selectTw ?>">
                        <option value="">Semua</option>
                        <?php foreach (['TK', 'SD', 'SMP', 'SMA'] as $lv): ?>
                            <option value="<?= $lv ?>" <?= $filters['level'] === $lv ? 'selected' : '' ?>><?= $lv ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="sch_group" class="mb-1 block text-xs font-semibold text-slate-700">Kelompok</label>
                    <select id="sch_group" name="source_group" class="<?= $selectTw ?>">
                        <option value="">Semua</option>
                        <?php foreach (['YPI Al Azhar', 'Indikasi mitra', 'Perlu konfirmasi'] as $gr): ?>
                            <option value="<?= esc($gr) ?>" <?= $filters['source_group'] === $gr ? 'selected' : '' ?>><?= esc($gr) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="sch_province" class="mb-1 block text-xs font-semibold text-slate-700">Provinsi</label>
                    <select id="sch_province" name="province" class="<?= $selectTw ?>">
                        <option value="">Semua Provinsi</option>
                        <?php foreach ($provinces as $pv): ?>
                            <option value="<?= esc($pv) ?>" <?= $filters['province'] === $pv ? 'selected' : '' ?>><?= esc($pv) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="sch_status" class="mb-1 block text-xs font-semibold text-slate-700">Status Mitra</label>
                    <select id="sch_status" name="partner_status" class="<?= $selectTw ?>">
                        <option value="">Semua</option>
                        <option value="BELUM_MITRA" <?= $filters['partner_status'] === 'BELUM_MITRA' ? 'selected' : '' ?>>Belum Mitra</option>
                        <option value="MITRA" <?= $filters['partner_status'] === 'MITRA' ? 'selected' : '' ?>>Sudah Mitra</option>
                        <option value="MITRA_NONAKTIF" <?= $filters['partner_status'] === 'MITRA_NONAKTIF' ? 'selected' : '' ?>>Mitra Nonaktif</option>
                    </select>
                </div>

                <div>
                    <label for="sch_per_page" class="mb-1 block text-xs font-semibold text-slate-700">Baris</label>
                    <select id="sch_per_page" name="per_page" class="<?= $selectTw ?>">
                        <?php foreach ([25, 50, 100] as $pp): ?>
                            <option value="<?= $pp ?>" <?= (int) $filters['per_page'] === $pp ? 'selected' : '' ?>><?= $pp ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex gap-2">
                    <a
                        href="<?= esc($resetUrl) ?>"
                        class="inline-flex min-h-11 flex-1 items-center justify-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue lg:flex-none"
                    >Reset</a>
                </div>
            </div>
        </form>
    </section>

    <div id="schools-results" class="space-y-3" data-school-results="1">
        <?php if ($canManage): ?>
            <div id="school-bulk-bar" class="hidden flex flex-wrap items-center justify-between gap-3 rounded-xl border border-royal-blue/30 bg-soft-blue px-4 py-3 shadow-card">
                <div class="flex items-center gap-2 text-sm font-semibold text-midnight">
                    <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">check_box</span>
                    <span><span id="school-bulk-count" class="tabular-nums">0</span> sekolah dipilih</span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" data-school-bulk-clear="1" class="inline-flex min-h-10 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50">Batal Pilih</button>
                    <button type="button" data-school-bulk-open="1" class="inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-xs font-semibold text-white hover:bg-royal-blue-hover">
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">handshake</span>
                        <span>Jadikan Mitra Massal</span>
                    </button>
                </div>
            </div>
        <?php endif; ?>

        <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card" aria-label="Daftar sekolah Al Azhar">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray px-4 py-3 sm:px-5">
                <h2 class="text-sm font-bold text-midnight">Direktori Sekolah</h2>
                <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue">
                    <?= number_format((int) ($pager ? $pager->getTotal() : count($schools)), 0, ',', '.') ?> sekolah
                </span>
            </div>

            <?php if ($schools === []): ?>
                <div class="px-4 py-12 text-center">
                    <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-soft-blue text-royal-blue" aria-hidden="true">
                        <span class="ms-icon">school</span>
                    </div>
                    <p class="text-sm font-bold text-midnight">Tidak ada sekolah yang cocok</p>
                    <p class="mt-1 text-xs text-slate-600">Coba ubah kata kunci pencarian atau reset filter.</p>
                </div>
            <?php else: ?>
                <div class="hidden overflow-x-auto lg:block">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead class="bg-table-head text-xs font-bold text-slate-600">
                            <tr>
                                <?php if ($canManage): ?>
                                    <th class="w-10 px-4 py-3">
                                        <input type="checkbox" data-school-check-all="1" class="h-4 w-4 cursor-pointer accent-royal-blue" aria-label="Pilih semua sekolah belum mitra di halaman ini">
                                    </th>
                                <?php endif; ?>
                                <th class="px-4 py-3">Sekolah</th>
                                <th class="px-4 py-3">Jenjang</th>
                                <th class="px-4 py-3">Kelompok</th>
                                <th class="px-4 py-3">Lokasi</th>
                                <th class="px-4 py-3">Kontak</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-cool-gray/80">
                            <?php foreach ($schools as $sc): ?>
                                <?php
                                $sid          = (int) $sc['id'];
                                $state        = (string) ($sc['partner_state'] ?? 'BELUM_MITRA');
                                $isBelumMitra = $state === 'BELUM_MITRA';
                                $dup          = $sc['duplicate_unit'] ?? null;
                                $detailJson   = json_encode([
                                    'id'              => $sid,
                                    'name'            => (string) $sc['name'],
                                    'level'           => (string) $sc['level'],
                                    'npsn'            => (string) ($sc['npsn'] ?? ''),
                                    'source_group'    => (string) ($sc['source_group'] ?? ''),
                                    'city'            => (string) ($sc['city'] ?? ''),
                                    'province'        => (string) ($sc['province'] ?? ''),
                                    'address'         => (string) ($sc['address'] ?? ''),
                                    'phone_primary'   => (string) ($sc['phone_primary'] ?? ''),
                                    'phone_secondary' => (string) ($sc['phone_secondary'] ?? ''),
                                    'email'           => (string) ($sc['email'] ?? ''),
                                    'email_type'      => (string) ($sc['email_type'] ?? ''),
                                    'referral_email'  => (string) ($sc['referral_email'] ?? ''),
                                    'referral_owner'  => (string) ($sc['referral_owner'] ?? ''),
                                    'phone_source'    => (string) ($sc['phone_source'] ?? ''),
                                    'email_source'    => (string) ($sc['email_source'] ?? ''),
                                    'maps_url'        => (string) ($sc['maps_url'] ?? ''),
                                    'profile_url'     => (string) ($sc['profile_url'] ?? ''),
                                    'notes'           => (string) ($sc['notes'] ?? ''),
                                    'mpz_unit_id'     => $isBelumMitra ? null : (int) $sc['mpz_unit_id'],
                                    'mpz_unit_name'   => (string) ($sc['mpz_unit_name'] ?? ''),
                                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                                ?>
                                <tr class="transition-colors hover:bg-row-hover">
                                    <?php if ($canManage): ?>
                                        <td class="px-4 py-3.5 align-top">
                                            <?php if ($isBelumMitra): ?>
                                                <input type="checkbox" value="<?= $sid ?>" data-school-check="1" class="mt-0.5 h-4 w-4 cursor-pointer accent-royal-blue" aria-label="Pilih <?= esc($sc['name']) ?>">
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                    <td class="px-4 py-3.5 align-top">
                                        <div class="font-semibold text-midnight"><?= esc($sc['name']) ?></div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-600">
                                            <?php if (! empty($sc['npsn'])): ?>
                                                <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[0.7rem] text-slate-800">NPSN <?= esc($sc['npsn']) ?></span>
                                            <?php else: ?>
                                                <span class="text-[0.7rem] text-slate-400">NPSN belum tercatat</span>
                                            <?php endif; ?>
                                            <?php if ($dup !== null): ?>
                                                <span class="inline-flex items-center gap-0.5 rounded-full bg-warn-bg px-2 py-0.5 text-[0.68rem] font-semibold text-warn-ink" title="Mirip unit MPZ yang sudah ada">
                                                    <span class="ms-icon" style="font-size:13px" aria-hidden="true">link</span>
                                                    <span>Ada MPZ mirip</span>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (! empty($sc['notes']) && ($sc['source_group'] ?? '') === 'Perlu konfirmasi'): ?>
                                            <p class="mt-1 text-[0.72rem] text-warn-ink"><?= esc($sc['notes']) ?></p>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5 align-top">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold <?= esc($levelBadge((string) $sc['level'])) ?>"><?= esc($sc['level']) ?></span>
                                    </td>
                                    <td class="px-4 py-3.5 align-top">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold <?= esc($groupBadge((string) $sc['source_group'])) ?>"><?= esc($sc['source_group']) ?></span>
                                    </td>
                                    <td class="px-4 py-3.5 align-top text-xs text-slate-700">
                                        <div class="font-medium text-midnight"><?= esc($sc['city'] ?: '-') ?></div>
                                        <div class="text-slate-600"><?= esc($sc['province'] ?: '-') ?></div>
                                        <?php if (! empty($sc['region_name'])): ?>
                                            <div class="mt-0.5 inline-flex rounded-full bg-soft-blue px-2 py-0.5 text-[0.65rem] font-semibold text-royal-blue"><?= esc($sc['region_name']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5 align-top text-xs">
                                        <?php if (! empty($sc['phone_primary'])): ?>
                                            <div class="font-mono text-slate-800"><?= esc($sc['phone_primary']) ?></div>
                                        <?php endif; ?>
                                        <?php if (! empty($sc['email'])): ?>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1">
                                                <span class="max-w-[12rem] truncate text-slate-700" title="<?= esc($sc['email']) ?>"><?= esc($sc['email']) ?></span>
                                                <?php if (! empty($sc['email_type'])): ?>
                                                    <span class="rounded px-1.5 py-0.5 text-[0.65rem] font-semibold <?= esc($emailTypeBadge((string) $sc['email_type'])) ?>"><?= esc($sc['email_type']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php elseif (! empty($sc['referral_email'])): ?>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1">
                                                <span class="rounded px-1.5 py-0.5 text-[0.65rem] font-semibold bg-warn-bg text-warn-ink">Rujukan</span>
                                                <span class="max-w-[12rem] truncate text-slate-600" title="<?= esc($sc['referral_owner'] . ' — ' . $sc['referral_email']) ?>"><?= esc($sc['referral_email']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5 align-top">
                                        <?php if ($state === 'MITRA'): ?>
                                            <a href="<?= site_url('mpz/' . (int) $sc['mpz_unit_id']) ?>" class="inline-flex items-center gap-1 rounded-full bg-ok-bg px-2.5 py-0.5 text-xs font-semibold text-ok-ink hover:underline">
                                                <span>Mitra</span>
                                            </a>
                                        <?php elseif ($state === 'MITRA_NONAKTIF'): ?>
                                            <a href="<?= site_url('mpz/' . (int) $sc['mpz_unit_id']) ?>" class="inline-flex items-center gap-1 rounded-full bg-err-bg px-2.5 py-0.5 text-xs font-semibold text-err-ink hover:underline">
                                                <span>Mitra Nonaktif</span>
                                            </a>
                                        <?php else: ?>
                                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">Belum Mitra</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5 align-top text-right">
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            <button
                                                type="button"
                                                class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border border-slate-200 bg-white text-slate-700 transition-colors hover:bg-soft-blue hover:text-royal-blue"
                                                title="Detail kontak & sumber"
                                                aria-label="Lihat detail <?= esc($sc['name']) ?>"
                                                data-school-detail-open="1"
                                                data-school="<?= esc($detailJson) ?>"
                                            >
                                                <span class="ms-icon ms-icon-sm" aria-hidden="true">info</span>
                                            </button>
                                            <?php if ($canManage): ?>
                                                <button
                                                    type="button"
                                                    data-dialog-open="edit-school-<?= $sid ?>"
                                                    class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-warn-bg text-warn-ink hover:bg-amber-200"
                                                    title="Edit sekolah"
                                                    aria-label="Edit <?= esc($sc['name']) ?>"
                                                >
                                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">edit</span>
                                                </button>
                                                <?php if ($isBelumMitra): ?>
                                                    <form method="post" action="<?= site_url('sekolah-al-azhar/' . $sid . '/hapus') ?>" class="inline" data-confirm="<?= esc('Hapus data sekolah ' . $sc['name'] . '?') ?>" data-confirm-btn="Ya, Hapus">
                                                        <?= csrf_field() ?>
                                                        <button type="submit" class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-err-bg text-err-ink hover:bg-red-200" title="Hapus sekolah" aria-label="Hapus <?= esc($sc['name']) ?>">
                                                            <span class="ms-icon ms-icon-sm" aria-hidden="true">delete</span>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php endif; ?>

                                            <?php if ($isBelumMitra && $canManage): ?>
                                                <button
                                                    type="button"
                                                    class="inline-flex min-h-10 cursor-pointer items-center gap-1 rounded-[10px] border-0 bg-royal-blue px-3 text-xs font-semibold text-white transition-colors hover:bg-royal-blue-hover"
                                                    data-school-partner-open="1"
                                                    data-partner-url="<?= esc(site_url('sekolah-al-azhar/' . $sid . '/jadikan-mitra')) ?>"
                                                    data-school-name="<?= esc($sc['name']) ?>"
                                                    data-school-level="<?= esc($sc['level']) ?>"
                                                    data-school-npsn="<?= esc((string) ($sc['npsn'] ?? '')) ?>"
                                                    data-school-group="<?= esc((string) $sc['source_group']) ?>"
                                                    data-school-region-id="<?= (int) ($sc['region_id'] ?? 0) ?>"
                                                    data-school-location="<?= esc(trim($sc['city'] . ', ' . $sc['province'], ', ')) ?>"
                                                    data-school-email-type="<?= esc((string) ($sc['email_type'] ?? '')) ?>"
                                                    data-school-notes="<?= esc((string) ($sc['notes'] ?? '')) ?>"
                                                    data-duplicate-unit-id="<?= $dup ? (int) $dup['id'] : '' ?>"
                                                    data-duplicate-unit-name="<?= $dup ? esc($dup['name']) : '' ?>"
                                                >
                                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">handshake</span>
                                                    <span>Jadikan Mitra</span>
                                                </button>
                                            <?php elseif (! $isBelumMitra): ?>
                                                <a
                                                    href="<?= site_url('mpz/' . (int) $sc['mpz_unit_id']) ?>"
                                                    class="inline-flex min-h-10 items-center gap-1 rounded-[10px] border border-slate-300 bg-white px-3 text-xs font-semibold text-midnight transition-colors hover:bg-soft-blue"
                                                >
                                                    <span>Lihat MPZ</span>
                                                </a>
                                                <?php if ($canManage): ?>
                                                    <form
                                                        method="post"
                                                        action="<?= site_url('sekolah-al-azhar/' . $sid . '/lepas-tautan') ?>"
                                                        hx-boost="false"
                                                        class="inline"
                                                        data-confirm="<?= esc('Lepas tautan direktori ' . $sc['name'] . ' dari unit MPZ? Data unit MPZ tidak akan dihapus.') ?>"
                                                        data-confirm-btn="Ya, Lepas Tautan"
                                                        data-confirm-color="#b45309"
                                                    >
                                                        <?= csrf_field() ?>
                                                        <button type="submit" class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-warn-bg text-warn-ink hover:bg-amber-200" title="Lepas tautan MPZ" aria-label="Lepas tautan <?= esc($sc['name']) ?>">
                                                            <span class="ms-icon ms-icon-sm" aria-hidden="true">link_off</span>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile & Tablet Cards -->
                <div class="divide-y divide-cool-gray lg:hidden">
                    <?php foreach ($schools as $sc): ?>
                        <?php
                        $sid          = (int) $sc['id'];
                        $state        = (string) ($sc['partner_state'] ?? 'BELUM_MITRA');
                        $isBelumMitra = $state === 'BELUM_MITRA';
                        $dup          = $sc['duplicate_unit'] ?? null;
                        $detailJson   = json_encode([
                            'id'              => $sid,
                            'name'            => (string) $sc['name'],
                            'level'           => (string) $sc['level'],
                            'npsn'            => (string) ($sc['npsn'] ?? ''),
                            'source_group'    => (string) ($sc['source_group'] ?? ''),
                            'city'            => (string) ($sc['city'] ?? ''),
                            'province'        => (string) ($sc['province'] ?? ''),
                            'address'         => (string) ($sc['address'] ?? ''),
                            'phone_primary'   => (string) ($sc['phone_primary'] ?? ''),
                            'phone_secondary' => (string) ($sc['phone_secondary'] ?? ''),
                            'email'           => (string) ($sc['email'] ?? ''),
                            'email_type'      => (string) ($sc['email_type'] ?? ''),
                            'referral_email'  => (string) ($sc['referral_email'] ?? ''),
                            'referral_owner'  => (string) ($sc['referral_owner'] ?? ''),
                            'phone_source'    => (string) ($sc['phone_source'] ?? ''),
                            'email_source'    => (string) ($sc['email_source'] ?? ''),
                            'maps_url'        => (string) ($sc['maps_url'] ?? ''),
                            'profile_url'     => (string) ($sc['profile_url'] ?? ''),
                            'notes'           => (string) ($sc['notes'] ?? ''),
                            'mpz_unit_id'     => $isBelumMitra ? null : (int) $sc['mpz_unit_id'],
                            'mpz_unit_name'   => (string) ($sc['mpz_unit_name'] ?? ''),
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        ?>
                        <article class="space-y-2.5 p-4">
                            <div class="flex items-start gap-2.5">
                                <?php if ($canManage && $isBelumMitra): ?>
                                    <input type="checkbox" value="<?= $sid ?>" data-school-check="1" class="mt-1 h-4 w-4 shrink-0 accent-royal-blue" aria-label="Pilih <?= esc($sc['name']) ?>">
                                <?php endif; ?>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="rounded-full px-2 py-0.5 text-[0.68rem] font-bold <?= esc($levelBadge((string) $sc['level'])) ?>"><?= esc($sc['level']) ?></span>
                                        <span class="rounded-full px-2 py-0.5 text-[0.68rem] font-semibold <?= esc($groupBadge((string) $sc['source_group'])) ?>"><?= esc($sc['source_group']) ?></span>
                                        <?php if ($state === 'MITRA'): ?>
                                            <span class="rounded-full bg-ok-bg px-2 py-0.5 text-[0.68rem] font-semibold text-ok-ink">Mitra</span>
                                        <?php elseif ($state === 'MITRA_NONAKTIF'): ?>
                                            <span class="rounded-full bg-err-bg px-2 py-0.5 text-[0.68rem] font-semibold text-err-ink">Mitra Nonaktif</span>
                                        <?php else: ?>
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[0.68rem] font-semibold text-slate-700">Belum Mitra</span>
                                        <?php endif; ?>
                                    </div>
                                    <h3 class="mt-1 text-sm font-bold text-midnight"><?= esc($sc['name']) ?></h3>
                                    <p class="mt-0.5 text-xs text-slate-600"><?= esc(trim($sc['city'] . ' · ' . $sc['province'], ' · ')) ?></p>
                                    <?php if (! empty($sc['phone_primary'])): ?>
                                        <p class="mt-0.5 font-mono text-xs text-slate-700"><?= esc($sc['phone_primary']) ?></p>
                                    <?php endif; ?>
                                    <?php if (! empty($sc['email'])): ?>
                                        <p class="mt-0.5 truncate text-xs text-slate-700"><?= esc($sc['email']) ?> <?= ! empty($sc['email_type']) ? '(' . esc($sc['email_type']) . ')' : '' ?></p>
                                    <?php elseif (! empty($sc['referral_email'])): ?>
                                        <p class="mt-0.5 truncate text-xs text-warn-ink">Rujukan: <?= esc($sc['referral_email']) ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-3 text-xs font-semibold text-midnight"
                                    data-school-detail-open="1"
                                    data-school="<?= esc($detailJson) ?>"
                                >
                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">info</span>
                                    <span>Detail</span>
                                </button>
                                <?php if ($isBelumMitra && $canManage): ?>
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-3 text-xs font-semibold text-white"
                                        data-school-partner-open="1"
                                        data-partner-url="<?= esc(site_url('sekolah-al-azhar/' . $sid . '/jadikan-mitra')) ?>"
                                        data-school-name="<?= esc($sc['name']) ?>"
                                        data-school-level="<?= esc($sc['level']) ?>"
                                        data-school-npsn="<?= esc((string) ($sc['npsn'] ?? '')) ?>"
                                        data-school-group="<?= esc((string) $sc['source_group']) ?>"
                                        data-school-region-id="<?= (int) ($sc['region_id'] ?? 0) ?>"
                                        data-school-location="<?= esc(trim($sc['city'] . ', ' . $sc['province'], ', ')) ?>"
                                        data-school-email-type="<?= esc((string) ($sc['email_type'] ?? '')) ?>"
                                        data-school-notes="<?= esc((string) ($sc['notes'] ?? '')) ?>"
                                        data-duplicate-unit-id="<?= $dup ? (int) $dup['id'] : '' ?>"
                                        data-duplicate-unit-name="<?= $dup ? esc($dup['name']) : '' ?>"
                                    >
                                        <span class="ms-icon ms-icon-sm" aria-hidden="true">handshake</span>
                                        <span>Jadikan Mitra</span>
                                    </button>
                                <?php elseif (! $isBelumMitra): ?>
                                    <a href="<?= site_url('mpz/' . (int) $sc['mpz_unit_id']) ?>" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-[10px] border border-royal-blue/30 bg-soft-blue px-3 text-xs font-semibold text-royal-blue">
                                        <span>Lihat MPZ</span>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($pager): ?>
            <?= $this->include('partials/pagination', ['pager' => $pager]) ?>
        <?php endif; ?>
    </div>
</div>

<!-- Single School Detail Dialog -->
<dialog id="school-detail-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,38rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="sch-detail-title">
    <div class="flex shrink-0 items-center justify-between gap-3 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
        <div class="min-w-0">
            <h2 id="sch-detail-title" class="truncate text-base font-bold text-midnight" data-sd-name>Detail Sekolah</h2>
            <p class="mt-0.5 text-xs text-slate-600" data-sd-subtitle></p>
        </div>
        <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
            <span class="ms-icon" aria-hidden="true">close</span>
        </button>
    </div>
    <div class="min-h-0 flex-1 space-y-3 overflow-y-auto p-5 text-sm">
        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
                <dt class="text-xs font-semibold text-slate-500">Jenjang &amp; NPSN</dt>
                <dd class="mt-0.5 font-medium text-midnight" data-sd-level-npsn></dd>
            </div>
            <div>
                <dt class="text-xs font-semibold text-slate-500">Kelompok Sumber</dt>
                <dd class="mt-0.5 font-medium text-midnight" data-sd-group></dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs font-semibold text-slate-500">Alamat Lengkap</dt>
                <dd class="mt-0.5 text-midnight" data-sd-address></dd>
            </div>
            <div>
                <dt class="text-xs font-semibold text-slate-500">Telepon Utama</dt>
                <dd class="mt-0.5 font-mono text-midnight" data-sd-phone1></dd>
            </div>
            <div>
                <dt class="text-xs font-semibold text-slate-500">Telepon Lain</dt>
                <dd class="mt-0.5 font-mono text-midnight" data-sd-phone2></dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs font-semibold text-slate-500">Email Unit / Bersama</dt>
                <dd class="mt-0.5 text-midnight" data-sd-email></dd>
            </div>
            <div class="sm:col-span-2 hidden" data-sd-referral-wrap>
                <dt class="text-xs font-semibold text-warn-ink">Email Rujukan (untuk meminta kontak unit)</dt>
                <dd class="mt-0.5 text-midnight" data-sd-referral></dd>
            </div>
            <div class="sm:col-span-2 hidden" data-sd-notes-wrap>
                <dt class="text-xs font-semibold text-slate-500">Catatan</dt>
                <dd class="mt-0.5 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-950" data-sd-notes></dd>
            </div>
        </dl>
        <div class="flex flex-wrap gap-2 border-t border-cool-gray pt-3">
            <a href="#" target="_blank" rel="noopener noreferrer" data-sd-maps class="hidden inline-flex min-h-10 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-3 text-xs font-semibold text-midnight hover:bg-soft-blue">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">pin_drop</span>
                <span>Buka Google Maps</span>
            </a>
            <a href="#" target="_blank" rel="noopener noreferrer" data-sd-profile class="hidden inline-flex min-h-10 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-3 text-xs font-semibold text-midnight hover:bg-soft-blue">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">open_in_new</span>
                <span>Lihat Profil Sumber</span>
            </a>
        </div>
    </div>
    <div class="flex shrink-0 justify-end rounded-b-2xl border-t border-cool-gray bg-cloud-white px-5 py-3.5">
        <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Tutup</button>
    </div>
</dialog>

<?php if ($canManage): ?>
    <!-- Single School Partnering Dialog -->
    <dialog id="partner-school-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,36rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="partner-sch-title">
        <div class="flex shrink-0 items-center justify-between gap-3 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
            <div class="min-w-0">
                <h2 id="partner-sch-title" class="truncate text-base font-bold text-midnight">Jadikan Mitra MPZ</h2>
                <p class="mt-0.5 truncate text-xs text-slate-600" data-ps-subtitle></p>
            </div>
            <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
                <span class="ms-icon" aria-hidden="true">close</span>
            </button>
        </div>

        <form id="partner-school-form" method="post" action="" hx-boost="false" class="flex min-h-0 flex-1 flex-col">
            <?= csrf_field() ?>
            <input type="hidden" name="link_unit_id" value="" data-ps-dup-id>

            <div class="min-h-0 flex-1 space-y-3.5 overflow-y-auto p-5">
                <div class="rounded-xl border border-cool-gray bg-cloud-white px-3.5 py-3">
                    <p class="text-sm font-bold text-midnight" data-ps-name></p>
                    <p class="mt-0.5 text-xs text-slate-600" data-ps-meta></p>
                </div>

                <div class="hidden rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-950" data-ps-confirm-warn>
                    <strong class="block">Perlu Konfirmasi</strong>
                    <span data-ps-confirm-notes></span>
                </div>

                <div class="hidden rounded-xl border border-sky-200 bg-sky-50 px-3.5 py-2.5 text-xs text-sky-950" data-ps-email-warn></div>

                <!-- Duplicate unit choice -->
                <div class="hidden space-y-2 rounded-xl border border-amber-200 bg-amber-50/70 p-3.5" data-ps-dup-box>
                    <p class="text-xs font-semibold text-amber-950">
                        Ditemukan unit MPZ serupa: <span data-ps-dup-name class="font-bold"></span>.
                    </p>
                    <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-midnight">
                        <input type="radio" name="partner_mode" value="link" class="h-4 w-4 accent-royal-blue" data-ps-mode-radio>
                        <span>Tautkan ke unit MPZ yang sudah ada (disarankan, mencegah duplikat)</span>
                    </label>
                    <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-midnight">
                        <input type="radio" name="partner_mode" value="create" class="h-4 w-4 accent-royal-blue" data-ps-mode-radio checked>
                        <span>Tetap buat unit MPZ baru dari data sekolah ini</span>
                    </label>
                </div>

                <?php
                $schIntChannels = [];
                $schExtChannels = [];
                foreach (($channels ?? []) as $ch) {
                    if (strtoupper((string) ($ch['parent_type'] ?? 'INTERNAL')) === 'EXTERNAL') {
                        $schExtChannels[] = $ch;
                    } else {
                        $schIntChannels[] = $ch;
                    }
                }
                ?>
                <div class="space-y-3" data-ps-create-fields>
                    <div>
                        <label for="ps_channel_id" class="mb-1 block text-sm font-semibold text-midnight">Kanal Kemitraan *</label>
                        <select id="ps_channel_id" name="channel_id" class="<?= $selectTw ?>" required>
                            <option value="">Pilih kanal kemitraan...</option>
                            <?php if ($schIntChannels !== []): ?>
                                <optgroup label="Internal">
                                    <?php foreach ($schIntChannels as $ch): ?>
                                        <option value="<?= (int) $ch['id'] ?>" data-code="<?= esc((string) ($ch['code'] ?? '')) ?>" data-parent-type="INTERNAL"><?= esc($ch['name']) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                            <?php if ($schExtChannels !== []): ?>
                                <optgroup label="Eksternal">
                                    <?php foreach ($schExtChannels as $ch): ?>
                                        <option value="<?= (int) $ch['id'] ?>" data-code="<?= esc((string) ($ch['code'] ?? '')) ?>" data-parent-type="EXTERNAL"><?= esc($ch['name']) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                        </select>
                    </div>
                    <p class="text-xs text-slate-500">Penetapan Regional unit dilakukan di menu <strong>Master Data → Data Regional</strong>.</p>
                </div>

                <p class="text-xs text-slate-600">
                    Akun login tidak dibuat otomatis. Setelah menjadi Mitra MPZ, sekolah ini akan muncul pada daftar <strong>Unit MPZ Belum Punya Akun</strong> di Manajemen Pengguna.
                </p>
            </div>

            <div class="flex shrink-0 items-center justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white px-5 py-3.5">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Konfirmasi &amp; Simpan</button>
            </div>
        </form>
    </dialog>

    <!-- Bulk School Partnering Dialog -->
    <dialog id="bulk-partner-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,34rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="bulk-sch-title">
        <div class="flex shrink-0 items-center justify-between gap-3 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
            <div class="min-w-0">
                <h2 id="bulk-sch-title" class="text-base font-bold text-midnight">Jadikan Mitra Massal</h2>
                <p class="mt-0.5 text-xs text-slate-600"><span id="bulk-partner-count" class="font-bold">0</span> sekolah terpilih akan diproses.</p>
            </div>
            <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
                <span class="ms-icon" aria-hidden="true">close</span>
            </button>
        </div>

        <form id="bulk-partner-form" method="post" action="<?= site_url('sekolah-al-azhar/jadikan-mitra-massal') ?>" hx-boost="false" class="flex min-h-0 flex-1 flex-col">
            <?= csrf_field() ?>
            <div data-bulk-hidden-ids="1"></div>

            <div class="min-h-0 flex-1 space-y-3.5 overflow-y-auto p-5">
                <div>
                    <label for="bulk_ps_channel_id" class="mb-1 block text-sm font-semibold text-midnight">Kanal Kemitraan *</label>
                    <select id="bulk_ps_channel_id" name="channel_id" class="<?= $selectTw ?>" required>
                        <option value="">Pilih kanal kemitraan...</option>
                        <?php if ($schIntChannels !== []): ?>
                            <optgroup label="Internal">
                                <?php foreach ($schIntChannels as $ch): ?>
                                    <option value="<?= (int) $ch['id'] ?>"><?= esc($ch['name']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <?php if ($schExtChannels !== []): ?>
                            <optgroup label="Eksternal">
                                <?php foreach ($schExtChannels as $ch): ?>
                                    <option value="<?= (int) $ch['id'] ?>"><?= esc($ch['name']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                </div>

                <p class="text-xs text-slate-600">
                    Sekolah yang sudah bermitra atau terdeteksi duplikat akan otomatis dilewati dan dilaporkan.
                </p>
            </div>

            <div class="flex shrink-0 items-center justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white px-5 py-3.5">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Proses Sekolah Terpilih</button>
            </div>
        </form>
    </dialog>

    <!-- Add School Dialog -->
    <dialog id="add-school-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,38rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog">
        <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
            <h2 class="text-base font-bold text-midnight">Tambah Data Sekolah</h2>
            <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1"><span class="ms-icon">close</span></button>
        </div>
        <form method="post" action="<?= site_url('sekolah-al-azhar') ?>" class="space-y-4 p-5">
            <?= csrf_field() ?>
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-midnight">Nama Sekolah *</label>
                    <input type="text" name="name" class="<?= $inputTw ?>" maxlength="200" placeholder="SD Islam Al Azhar ..." required>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Jenjang *</label>
                    <select name="level" class="<?= $selectTw ?>" required>
                        <?php foreach (['TK', 'SD', 'SMP', 'SMA'] as $lv): ?>
                            <option value="<?= $lv ?>"><?= $lv ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">NPSN</label>
                    <input type="text" name="npsn" class="<?= $inputTw ?> font-mono" maxlength="20" placeholder="Opsional">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Kelompok *</label>
                    <select name="source_group" class="<?= $selectTw ?>" required>
                        <option value="YPI Al Azhar">YPI Al Azhar</option>
                        <option value="Indikasi mitra">Indikasi mitra</option>
                        <option value="Perlu konfirmasi">Perlu konfirmasi</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Regional</label>
                    <select name="region_id" class="<?= $selectTw ?>">
                        <option value="0">Otomatis / Opsional</option>
                        <?php foreach (($regions ?? []) as $rg): ?>
                            <option value="<?= (int) $rg['id'] ?>"><?= esc($rg['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Provinsi *</label>
                    <input type="text" name="province" class="<?= $inputTw ?>" maxlength="100" required>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Kota / Kab *</label>
                    <input type="text" name="city" class="<?= $inputTw ?>" maxlength="100" required>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Telepon</label>
                    <input type="text" name="phone_primary" class="<?= $inputTw ?>" maxlength="40">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Email</label>
                    <input type="email" name="email" class="<?= $inputTw ?>" maxlength="191">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-midnight">Alamat</label>
                    <textarea name="address" rows="2" class="<?= $inputTw ?>"></textarea>
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Sekolah</button>
            </div>
        </form>
    </dialog>

    <?php foreach ($schools as $sc): ?>
        <?php $sid = (int) $sc['id']; ?>
        <dialog id="edit-school-<?= $sid ?>" class="app-dialog mpz-quick-dialog w-[min(94vw,38rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog">
            <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
                <h2 class="text-base font-bold text-midnight">Edit Data Sekolah</h2>
                <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1"><span class="ms-icon">close</span></button>
            </div>
            <form method="post" action="<?= site_url('sekolah-al-azhar/' . $sid . '/update') ?>" class="space-y-4 p-5">
                <?= csrf_field() ?>
                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Nama Sekolah *</label>
                        <input type="text" name="name" class="<?= $inputTw ?>" value="<?= esc($sc['name']) ?>" maxlength="200" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Jenjang *</label>
                        <select name="level" class="<?= $selectTw ?>" required>
                            <?php foreach (['TK', 'SD', 'SMP', 'SMA'] as $lv): ?>
                                <option value="<?= $lv ?>" <?= ($sc['level'] ?? '') === $lv ? 'selected' : '' ?>><?= $lv ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">NPSN</label>
                        <input type="text" name="npsn" class="<?= $inputTw ?> font-mono" value="<?= esc((string) ($sc['npsn'] ?? '')) ?>" maxlength="20">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Kelompok *</label>
                        <select name="source_group" class="<?= $selectTw ?>" required>
                            <?php foreach (['YPI Al Azhar', 'Indikasi mitra', 'Perlu konfirmasi'] as $gr): ?>
                                <option value="<?= esc($gr) ?>" <?= ($sc['source_group'] ?? '') === $gr ? 'selected' : '' ?>><?= esc($gr) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Regional</label>
                        <select name="region_id" class="<?= $selectTw ?>">
                            <option value="0">Belum ditetapkan</option>
                            <?php foreach (($regions ?? []) as $rg): ?>
                                <option value="<?= (int) $rg['id'] ?>" <?= (int) ($sc['region_id'] ?? 0) === (int) $rg['id'] ? 'selected' : '' ?>><?= esc($rg['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Provinsi *</label>
                        <input type="text" name="province" class="<?= $inputTw ?>" value="<?= esc((string) ($sc['province'] ?? '')) ?>" maxlength="100" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Kota / Kab *</label>
                        <input type="text" name="city" class="<?= $inputTw ?>" value="<?= esc((string) ($sc['city'] ?? '')) ?>" maxlength="100" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Telepon</label>
                        <input type="text" name="phone_primary" class="<?= $inputTw ?>" value="<?= esc((string) ($sc['phone_primary'] ?? '')) ?>" maxlength="40">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Email</label>
                        <input type="email" name="email" class="<?= $inputTw ?>" value="<?= esc((string) ($sc['email'] ?? '')) ?>" maxlength="191">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Alamat</label>
                        <textarea name="address" rows="2" class="<?= $inputTw ?>"><?= esc((string) ($sc['address'] ?? '')) ?></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                    <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Perubahan</button>
                </div>
            </form>
        </dialog>
    <?php endforeach; ?>
<?php endif; ?>
<?= $this->endSection() ?>
