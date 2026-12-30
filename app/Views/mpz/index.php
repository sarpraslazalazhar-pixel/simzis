<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$canManage      = in_array('mpz.manage', $currentUser['permissions'] ?? [], true);
$canManageUsers = ! empty(array_intersect(['users.manage', 'mpz_users.manage'], $currentUser['permissions'] ?? []));
$hasKpw         = in_array($filters['is_kpw'], ['0', '1'], true);
$hasAdvancedFilters = $filters['affiliation'] !== '' || ($filters['bank_status'] ?? '') !== '' || $filters['entity_group'] !== '' || ($filters['pic_status'] ?? '') !== '' || $filters['province'] !== '' || $filters['status'] !== '' || (int) $filters['per_page'] !== 25;
$hasFilters         = $hasAdvancedFilters || $filters['q'] !== '' || $filters['unit_id'] > 0 || $filters['category_id'] > 0 || $filters['region_id'] > 0 || ($filters['channel_id'] ?? 0) > 0 || ($filters['quick'] ?? '') !== '' || $hasKpw;

$qCounts = $quickCounts ?? ['all' => (int) $pager->getTotal(), 'no_pic' => 0, 'no_bank' => 0, 'incomplete' => 0, 'inactive' => 0];

$buildQueryUrl = static function (string $basePath, array $overrides = []) use ($filters, $hasKpw): string {
    $merged = array_merge([
        'q'            => $filters['q'],
        'entity_group' => $filters['entity_group'],
        'category_id'  => $filters['category_id'] > 0 ? $filters['category_id'] : '',
        'unit_id'      => $filters['unit_id'] > 0 ? $filters['unit_id'] : '',
        'region_id'    => $filters['region_id'] > 0 ? $filters['region_id'] : '',
        'channel_id'   => ($filters['channel_id'] ?? 0) > 0 ? $filters['channel_id'] : '',
        'affiliation'  => $filters['affiliation'],
        'pic_status'   => $filters['pic_status'] ?? '',
        'bank_status'  => $filters['bank_status'] ?? '',
        'quick'        => $filters['quick'] ?? '',
        'province'     => $filters['province'],
        'status'       => $filters['status'],
        'is_kpw'       => $hasKpw ? $filters['is_kpw'] : '',
        'sort'         => $filters['sort'] !== 'name' ? $filters['sort'] : '',
        'dir'          => $filters['dir'] !== 'asc' ? $filters['dir'] : '',
        'per_page'     => (int) $filters['per_page'] !== 25 ? (int) $filters['per_page'] : '',
    ], $overrides);

    $clean = array_filter($merged, static fn ($v) => $v !== '' && $v !== null && $v !== 0);

    return site_url($basePath) . ($clean !== [] ? '?' . http_build_query($clean) : '');
};

$exportUrl = $buildQueryUrl('mpz/ekspor');

$buildSortUrl = static function (string $column) use ($filters, $buildQueryUrl): string {
    $isCurrent = $filters['sort'] === $column;
    $nextDir   = ($isCurrent && $filters['dir'] === 'asc') ? 'desc' : 'asc';

    return $buildQueryUrl('mpz', ['sort' => $column, 'dir' => $nextDir]);
};

$sortIcon = static function (string $column) use ($filters): string {
    if ($filters['sort'] !== $column) {
        return 'unfold_more';
    }

    return $filters['dir'] === 'desc' ? 'arrow_downward' : 'arrow_upward';
};

$activeQuick = (string) ($filters['quick'] ?? '');

$quickPills = [
    ['key' => '', 'label' => 'Semua', 'count' => (int) ($qCounts['all'] ?? 0), 'alert' => false],
    ['key' => 'no_pic', 'label' => 'Belum Punya Akun', 'count' => (int) ($qCounts['no_pic'] ?? 0), 'alert' => true],
    ['key' => 'no_bank', 'label' => 'Belum Ada Rekening', 'count' => (int) ($qCounts['no_bank'] ?? 0), 'alert' => true],
    ['key' => 'incomplete', 'label' => 'Data Belum Lengkap', 'count' => (int) ($qCounts['incomplete'] ?? 0), 'alert' => false],
    ['key' => 'inactive', 'label' => 'Nonaktif', 'count' => (int) ($qCounts['inactive'] ?? 0), 'alert' => false],
];

$nativeSelectTw = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
?>
<div class="mpz-page space-y-4">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-3xl">Database MPZ</h1>
            <p class="mt-1 text-sm text-slate-600">Kelola data mitra, afiliasi internal/eksternal, lokasi, dan kontak. Akun login PIC dikelola terpusat di Manajemen Pengguna.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a
                id="mpz-export-btn"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight shadow-card transition-colors hover:bg-soft-blue hover:border-royal-blue/40 focus-visible:outline-2 focus-visible:outline-royal-blue"
                href="<?= esc($exportUrl) ?>"
                hx-boost="false"
            >
                <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">download</span>
                <span>Export CSV</span>
            </a>
            <?php if ($canManage): ?>
                <button
                    type="button"
                    class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2"
                    data-dialog-open="add-mpz-dialog"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                    <span>Tambah Data</span>
                </button>
            <?php endif; ?>
        </div>
    </header>

    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5" aria-label="Filter Database MPZ">
        <form
            id="mpz-filter-form"
            method="get"
            action="<?= site_url('mpz') ?>"
            hx-get="<?= site_url('mpz') ?>"
            hx-target="#mpz-results"
            hx-select="#mpz-results"
            hx-swap="outerHTML"
            hx-push-url="true"
            hx-trigger="submit, change from:#filter_category_id, change from:#filter_pic_status, change from:#filter_province, change from:#filter_region_id, change from:#filter_channel_id, change from:#filter_affiliation, change from:#filter_bank_status, change from:#filter_status, change from:#filter_per_page, keyup changed delay:300ms from:#q"
            hx-indicator="#mpz-filter-indicator"
        >
            <input type="hidden" name="sort" value="<?= esc($filters['sort']) ?>">
            <input type="hidden" name="dir" value="<?= esc($filters['dir']) ?>">
            <input type="hidden" name="quick" value="<?= esc($activeQuick) ?>">
            <?php if ($hasKpw): ?>
                <input type="hidden" name="is_kpw" value="<?= esc($filters['is_kpw']) ?>">
            <?php endif; ?>

            <div class="grid grid-cols-1 items-end gap-3 md:grid-cols-2 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,0.95fr)_minmax(0,0.95fr)_minmax(0,0.95fr)_auto]">
                <div class="md:col-span-2 xl:col-span-1">
                    <label for="q" class="mb-1 block text-xs font-semibold text-slate-600">Search</label>
                    <div class="flex items-stretch">
                        <input
                            type="search"
                            id="q"
                            name="q"
                            class="min-h-11 min-w-0 flex-1 rounded-l-[10px] border border-r-0 border-slate-300 bg-white px-3.5 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15"
                            value="<?= esc($filters['q']) ?>"
                            placeholder="Cari nama mitra, lokasi, PIC, telepon..."
                            data-shortcut-search="1"
                        >
                        <button type="submit" class="inline-flex min-h-11 w-11 shrink-0 cursor-pointer items-center justify-center rounded-r-[10px] border-0 bg-royal-blue text-white transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2" aria-label="Cari Data MPZ">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">search</span>
                        </button>
                    </div>
                </div>

                <div>
                    <label for="filter_category_id" class="mb-1 block text-xs font-semibold text-slate-600">Kategori</label>
                    <select id="filter_category_id" name="category_id" class="tw-select w-full" data-tom-select="1" data-placeholder="Semua Kategori">
                        <option value="0">Semua Kategori</option>
                        <?= view('mpz/category_options', [
                            'categories'         => $categories,
                            'selectedCategoryId' => $filters['category_id'],
                        ]) ?>
                    </select>
                </div>

                <div>
                    <label for="filter_region_id" class="mb-1 block text-xs font-semibold text-slate-600">Regional</label>
                    <select id="filter_region_id" name="region_id" class="tw-select w-full" data-tom-select="1" data-placeholder="Semua Regional">
                        <option value="0">Semua Regional</option>
                        <?php foreach (($regions ?? []) as $rg): ?>
                            <option value="<?= (int) $rg['id'] ?>" <?= (int) ($filters['region_id'] ?? 0) === (int) $rg['id'] ? 'selected' : '' ?>><?= esc($rg['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="filter_channel_id" class="mb-1 block text-xs font-semibold text-slate-600">Kanal</label>
                    <select id="filter_channel_id" name="channel_id" class="tw-select w-full" data-tom-select="1" data-placeholder="Semua Kanal">
                        <option value="0">Semua Kanal</option>
                        <?php foreach (($channels ?? []) as $ch): ?>
                            <option value="<?= (int) $ch['id'] ?>" <?= (int) ($filters['channel_id'] ?? 0) === (int) $ch['id'] ? 'selected' : '' ?>><?= esc($ch['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <a
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue hover:border-royal-blue/40 focus-visible:outline-2 focus-visible:outline-royal-blue xl:w-auto"
                        href="<?= site_url('mpz') ?>"
                        hx-target="#app-main"
                        hx-select="#app-main"
                        hx-swap="outerHTML show:window:top"
                        hx-push-url="true"
                    >Reset</a>
                </div>
            </div>

            <details class="mt-3" <?= $hasAdvancedFilters ? 'open' : '' ?>>
                <summary class="w-fit cursor-pointer rounded-md py-1 text-xs font-semibold text-royal-blue hover:text-info-ink focus-visible:outline-2 focus-visible:outline-royal-blue">Filter lainnya (Akun PIC, Provinsi, Afiliasi, Status Rekening, Status Kemitraan, Baris per halaman)</summary>
                <div class="mt-2.5 grid grid-cols-1 gap-3 border-t border-cool-gray/70 pt-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label for="filter_pic_status" class="mb-1 block text-xs font-semibold text-slate-600">Akun PIC</label>
                        <select id="filter_pic_status" name="pic_status" class="tw-select w-full" data-tom-select="1" data-placeholder="Semua Akun PIC">
                            <option value="">Semua Akun PIC</option>
                            <option value="has_pic" <?= ($filters['pic_status'] ?? '') === 'has_pic' ? 'selected' : '' ?>>Sudah Punya Akun</option>
                            <option value="no_pic" <?= ($filters['pic_status'] ?? '') === 'no_pic' ? 'selected' : '' ?>>Belum Punya Akun</option>
                        </select>
                    </div>

                    <div>
                        <label for="filter_province" class="mb-1 block text-xs font-semibold text-slate-600">Provinsi</label>
                        <select id="filter_province" name="province" class="tw-select w-full" data-tom-select="1" data-placeholder="Semua Provinsi">
                            <option value="">Semua Provinsi</option>
                            <?php foreach ($provinces as $prov): ?>
                                <option value="<?= esc($prov) ?>" <?= $filters['province'] === $prov ? 'selected' : '' ?>><?= esc($prov) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="filter_affiliation" class="mb-1 block text-xs font-semibold text-slate-600">Afiliasi</label>
                        <select id="filter_affiliation" name="affiliation" class="tw-select w-full" data-tom-select="1" data-placeholder="Semua Afiliasi">
                            <option value="">Semua Afiliasi</option>
                            <option value="INTERNAL" <?= $filters['affiliation'] === 'INTERNAL' ? 'selected' : '' ?>>Internal (Semua)</option>
                            <option value="INTERNAL_MITRA" <?= $filters['affiliation'] === 'INTERNAL_MITRA' ? 'selected' : '' ?>>Internal · Mitra</option>
                            <option value="INTERNAL_CABANG" <?= $filters['affiliation'] === 'INTERNAL_CABANG' ? 'selected' : '' ?>>Internal · Cabang</option>
                            <option value="EXTERNAL" <?= $filters['affiliation'] === 'EXTERNAL' ? 'selected' : '' ?>>Eksternal</option>
                        </select>
                    </div>

                    <div>
                        <label for="filter_bank_status" class="mb-1 block text-xs font-semibold text-slate-600">Status rekening</label>
                        <select id="filter_bank_status" name="bank_status" class="<?= $nativeSelectTw ?>">
                            <option value="">Semua rekening</option>
                            <option value="verified" <?= ($filters['bank_status'] ?? '') === 'verified' ? 'selected' : '' ?>>Terverifikasi</option>
                            <option value="pending" <?= ($filters['bank_status'] ?? '') === 'pending' ? 'selected' : '' ?>>Menunggu verifikasi</option>
                            <option value="none" <?= ($filters['bank_status'] ?? '') === 'none' ? 'selected' : '' ?>>Belum ada rekening</option>
                            <option value="rejected" <?= ($filters['bank_status'] ?? '') === 'rejected' ? 'selected' : '' ?>>Ditolak</option>
                        </select>
                    </div>

                    <div>
                        <label for="filter_status" class="mb-1 block text-xs font-semibold text-slate-600">Status kemitraan</label>
                        <select id="filter_status" name="status" class="<?= $nativeSelectTw ?>">
                            <option value="">Semua status</option>
                            <?php foreach (mpz_partnership_statuses() as $key => $meta): ?>
                                <option value="<?= esc($key) ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>><?= esc($meta['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="filter_per_page" class="mb-1 block text-xs font-semibold text-slate-600">Baris per halaman</label>
                        <select id="filter_per_page" name="per_page" class="<?= $nativeSelectTw ?>">
                            <?php foreach ([25, 50, 100] as $opt): ?>
                                <option value="<?= $opt ?>" <?= (int) $filters['per_page'] === $opt ? 'selected' : '' ?>><?= $opt ?> baris</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </details>

            <div id="mpz-filter-indicator" class="inline-indicator mt-2" role="status">
                <span class="spinner-dot" aria-hidden="true"></span>
                <span class="text-xs text-slate-600">Menyaring daftar MPZ...</span>
            </div>
        </form>
    </section>

    <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card" aria-labelledby="mpz-list-title">
        <div
            id="mpz-results"
            class="results-region"
            data-active-quick="<?= esc($activeQuick) ?>"
            data-export-url="<?= esc($exportUrl) ?>"
        >
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-cool-gray px-4 py-3 sm:px-5">
                <nav class="inline-flex flex-wrap items-center gap-1 rounded-xl bg-slate-100 p-1" aria-label="Filter cepat operasional MPZ">
                    <?php foreach ($quickPills as $pill): ?>
                        <?php
                        $isActivePill = $activeQuick === $pill['key'];
                        $pillUrl      = $buildQueryUrl('mpz', ['quick' => $pill['key']]);
                        $hasAlert     = ! empty($pill['alert']) && (int) $pill['count'] > 0;
                        ?>
                        <a
                            href="<?= esc($pillUrl) ?>"
                            class="mpz-aff-pill <?= $isActivePill ? 'is-active' : '' ?> <?= $hasAlert ? 'has-alert' : '' ?>"
                            hx-get="<?= esc($pillUrl) ?>"
                            hx-target="#mpz-results"
                            hx-select="#mpz-results"
                            hx-swap="outerHTML"
                            hx-push-url="true"
                            <?= $isActivePill ? 'aria-current="true"' : '' ?>
                        >
                            <span><?= esc($pill['label']) ?></span>
                            <span class="mpz-aff-count tabular-nums"><?= number_format($pill['count'], 0, ',', '.') ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <div>
                    <h2 id="mpz-list-title" class="sr-only">Daftar MPZ</h2>
                    <p id="mpz-result-summary" class="text-sm font-medium tabular-nums text-slate-600"><?= number_format($pager->getTotal(), 0, ',', '.') ?> MPZ <?= $hasFilters ? 'ditemukan' : 'terdaftar' ?></p>
                </div>
            </div>

            <?php if ($units === []): ?>
                <div class="flex flex-col items-center justify-center px-6 py-12 text-center">
                    <div class="mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-soft-blue text-royal-blue" aria-hidden="true">
                        <span class="ms-icon ms-icon-lg"><?= $hasFilters ? 'search' : 'account_balance' ?></span>
                    </div>
                    <?php if ($hasFilters): ?>
                        <h3 class="text-base font-bold text-midnight">Tidak ada MPZ yang cocok</h3>
                        <p class="mt-1 max-w-md text-sm text-slate-600">Ubah kata kunci, filter kategori/afiliasi, atau pilih Reset untuk melihat seluruh unit.</p>
                        <a class="mt-4 inline-flex min-h-11 items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue focus-visible:outline-2 focus-visible:outline-royal-blue" href="<?= site_url('mpz') ?>">Reset filter</a>
                    <?php else: ?>
                        <h3 class="text-base font-bold text-midnight">Belum ada unit MPZ</h3>
                        <p class="mt-1 max-w-md text-sm text-slate-600"><?= $canManage ? 'Pilih Tambah Data untuk mendaftarkan unit mitra pertama.' : 'Belum ada unit mitra dalam cakupan akses Anda.' ?></p>
                        <?php if ($canManage): ?>
                            <button type="button" class="mt-4 inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover" data-dialog-open="add-mpz-dialog">
                                <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                                <span>Tambah Data</span>
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto" role="region" aria-label="Tabel Database MPZ" tabindex="0">
                    <table class="mpz-tw-table w-full border-collapse lg:min-w-[58rem]" role="table" aria-labelledby="mpz-list-title">
                        <thead class="max-lg:sr-only" role="rowgroup">
                            <tr class="border-b border-cool-gray bg-table-head" role="row">
                                <th scope="col" role="columnheader" class="w-[6.25rem] bg-table-head px-3 py-3.5 text-center text-[0.7rem] font-bold uppercase tracking-wider text-slate-600">
                                    <a class="inline-flex items-center justify-center gap-0.5 text-slate-600 hover:text-royal-blue focus-visible:outline-2 focus-visible:outline-royal-blue" href="<?= esc($buildSortUrl('category')) ?>" hx-get="<?= esc($buildSortUrl('category')) ?>" hx-target="#mpz-results" hx-select="#mpz-results" hx-swap="outerHTML" hx-push-url="true">
                                        <span>KATEGORI</span>
                                        <span class="ms-icon text-sm" aria-hidden="true"><?= $sortIcon('category') ?></span>
                                    </a>
                                </th>
                                <th scope="col" role="columnheader" class="w-[21%] bg-table-head px-3 py-3.5 text-left text-[0.7rem] font-bold uppercase tracking-wider text-slate-600">
                                    <a class="inline-flex items-center gap-0.5 text-slate-600 hover:text-royal-blue focus-visible:outline-2 focus-visible:outline-royal-blue" href="<?= esc($buildSortUrl('name')) ?>" hx-get="<?= esc($buildSortUrl('name')) ?>" hx-target="#mpz-results" hx-select="#mpz-results" hx-swap="outerHTML" hx-push-url="true">
                                        <span>NAMA MITRA</span>
                                        <span class="ms-icon text-sm" aria-hidden="true"><?= $sortIcon('name') ?></span>
                                    </a>
                                </th>
                                <th scope="col" role="columnheader" class="w-[10.5rem] bg-table-head px-3 py-3.5 text-left text-[0.7rem] font-bold uppercase tracking-wider text-slate-600">
                                    <a class="inline-flex items-center gap-0.5 text-slate-600 hover:text-royal-blue focus-visible:outline-2 focus-visible:outline-royal-blue" href="<?= esc($buildSortUrl('affiliation')) ?>" hx-get="<?= esc($buildSortUrl('affiliation')) ?>" hx-target="#mpz-results" hx-select="#mpz-results" hx-swap="outerHTML" hx-push-url="true">
                                        <span>KANAL &amp; REGIONAL</span>
                                        <span class="ms-icon text-sm" aria-hidden="true"><?= $sortIcon('affiliation') ?></span>
                                    </a>
                                </th>
                                <th scope="col" role="columnheader" class="w-[19%] bg-table-head px-3 py-3.5 text-left text-[0.7rem] font-bold uppercase tracking-wider text-slate-600">
                                    <a class="inline-flex items-center gap-0.5 text-slate-600 hover:text-royal-blue focus-visible:outline-2 focus-visible:outline-royal-blue" href="<?= esc($buildSortUrl('province')) ?>" hx-get="<?= esc($buildSortUrl('province')) ?>" hx-target="#mpz-results" hx-select="#mpz-results" hx-swap="outerHTML" hx-push-url="true">
                                        <span>LOKASI</span>
                                        <span class="ms-icon text-sm" aria-hidden="true"><?= $sortIcon('province') ?></span>
                                    </a>
                                </th>
                                <th scope="col" role="columnheader" class="w-[19%] bg-table-head px-3 py-3.5 text-left text-[0.7rem] font-bold uppercase tracking-wider text-slate-600">KONTAK</th>
                                <th scope="col" role="columnheader" class="w-[9.5rem] bg-table-head px-3 py-3.5 text-left text-[0.7rem] font-bold uppercase tracking-wider text-slate-600">AKUN PIC</th>
                                <?php if ($canManage): ?>
                                    <th scope="col" role="columnheader" class="w-[6.5rem] bg-table-head px-3 py-3.5 text-center text-[0.7rem] font-bold uppercase tracking-wider text-slate-600">AKSI</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-cool-gray bg-white" role="rowgroup">
                            <?php foreach ($units as $unit): ?>
                                <?php
                                $unitUrl           = site_url('mpz/' . $unit['id']);
                                $picCount          = (int) ($unit['active_pic_count'] ?? 0);
                                $verifiedBankCount = (int) ($unit['verified_bank_count'] ?? 0);
                                $primaryUser       = trim((string) ($unit['primary_pic_username'] ?? ''));
                                $affType     = strtoupper((string) ($unit['affiliation_type'] ?? 'INTERNAL'));
                                $intType     = strtoupper((string) ($unit['internal_type'] ?? ''));
                                $affLabel    = mpz_affiliation_label($affType, $intType);
                                $channelDisp = trim((string) ($unit['channel_name'] ?? '')) !== '' ? (string) $unit['channel_name'] : $affLabel;
                                $affBadgeTw  = $affType === 'EXTERNAL'
                                    ? 'bg-ext-bg text-ext-ink'
                                    : ($intType === 'CABANG' ? 'bg-info-bg text-info-ink' : 'bg-ok-bg text-ok-ink');
                                $locSummary  = mpz_format_location($unit);
                                $editAttrs   = sprintf(
                                    'data-edit-url="%s" data-unit-id="%d" data-category-id="%d" data-channel-id="%d" data-region-id="%d" data-name="%s" data-affiliation="%s" data-internal-type="%s" data-pic-name="%s" data-phone="%s" data-email="%s" data-province="%s" data-city="%s" data-district="%s" data-subdistrict="%s" data-postal-code="%s" data-address="%s" data-username="%s" data-active-pics="%d" data-bank-name="%s" data-bank-last4="%s"',
                                    esc(site_url('mpz/' . $unit['id'] . '/update')),
                                    (int) $unit['id'],
                                    (int) $unit['category_id'],
                                    (int) ($unit['channel_id'] ?? 0),
                                    (int) ($unit['region_id'] ?? 0),
                                    esc((string) $unit['name']),
                                    esc($affType),
                                    esc($intType),
                                    esc((string) ($unit['pic_name'] ?? '')),
                                    esc((string) ($unit['phone'] ?? '')),
                                    esc((string) ($unit['email'] ?? '')),
                                    esc((string) ($unit['province'] ?? '')),
                                    esc((string) ($unit['city'] ?? '')),
                                    esc((string) ($unit['district'] ?? '')),
                                    esc((string) ($unit['subdistrict'] ?? '')),
                                    esc((string) ($unit['postal_code'] ?? '')),
                                    esc((string) ($unit['address'] ?? '')),
                                    esc($primaryUser),
                                    $picCount,
                                    esc((string) ($unit['primary_bank_name'] ?? '')),
                                    esc((string) ($unit['primary_bank_last4'] ?? ''))
                                );
                                ?>
                                <tr class="transition-colors duration-150 hover:bg-row-hover max-lg:grid max-lg:grid-cols-2 max-lg:gap-3 max-lg:p-4" role="row">
                                    <td role="cell" class="mpz-td-cat align-middle px-3 py-3 text-center max-lg:col-span-1 max-lg:p-0 max-lg:text-left" data-label="Kategori">
                                        <span class="inline-flex items-center justify-center rounded-full px-2.5 py-1 text-[0.7rem] font-bold tracking-wide <?= esc(mpz_category_badge_class((string) $unit['category_code'], (string) $unit['entity_group'])) ?>" title="<?= esc($unit['category_name']) ?>"><?= esc($unit['category_code']) ?></span>
                                    </td>
                                    <td role="cell" class="mpz-td-name align-middle break-words px-3 py-3 text-sm text-midnight max-lg:col-span-2 max-lg:p-0" data-label="Nama Mitra">
                                        <a class="font-bold text-midnight hover:text-royal-blue hover:underline focus-visible:outline-2 focus-visible:outline-royal-blue" href="<?= $unitUrl ?>"><?= esc($unit['name']) ?></a>
                                        <?php if (strtoupper((string) $unit['partnership_status']) !== 'ACTIVE' || $verifiedBankCount === 0): ?>
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                                <?php if (strtoupper((string) $unit['partnership_status']) !== 'ACTIVE'): ?>
                                                    <?= mpz_badge_html($unit['partnership_status']) ?>
                                                <?php endif; ?>
                                                <?php if ($verifiedBankCount === 0): ?>
                                                    <a class="inline-flex items-center gap-0.5 rounded-full bg-warn-bg px-2 py-0.5 text-[0.68rem] font-semibold text-warn-ink hover:underline focus-visible:outline-2 focus-visible:outline-royal-blue" href="<?= $unitUrl ?>#rekening-pengembalian">
                                                        <span>Belum ada rekening</span>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td role="cell" class="align-middle px-3 py-3 text-sm max-lg:p-0" data-label="Kanal &amp; Regional">
                                        <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[0.7rem] font-bold whitespace-nowrap <?= $affBadgeTw ?>">
                                            <?= esc($channelDisp) ?>
                                        </span>
                                        <?php if (! empty($unit['region_name'])): ?>
                                            <div class="mt-0.5 text-xs text-slate-600"><?= esc($unit['region_name']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td role="cell" class="align-middle break-words px-3 py-3 text-sm text-midnight max-lg:col-span-2 max-lg:p-0" data-label="Lokasi">
                                        <?php if ($locSummary !== ''): ?>
                                            <div class="text-xs font-medium text-midnight"><?= esc($locSummary) ?></div>
                                        <?php endif; ?>
                                        <?php if (! empty($unit['address'])): ?>
                                            <div class="mt-0.5 line-clamp-2 text-xs text-slate-600"><?= esc($unit['address']) ?></div>
                                        <?php endif; ?>
                                        <?php if ($locSummary === '' && empty($unit['address'])): ?>
                                            <span class="text-xs text-slate-500">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td role="cell" class="align-middle break-words px-3 py-3 text-sm max-lg:col-span-2 max-lg:p-0" data-label="Kontak">
                                        <?php if (! empty($unit['pic_name'])): ?>
                                            <div class="text-xs font-semibold text-midnight"><?= esc($unit['pic_name']) ?></div>
                                        <?php endif; ?>
                                        <?php if (! empty($unit['phone'])): ?>
                                            <div class="mt-0.5 text-xs tabular-nums text-slate-600"><?= esc($unit['phone']) ?></div>
                                        <?php endif; ?>
                                        <?php if (! empty($unit['email'])): ?>
                                            <div class="mt-0.5 break-all text-xs text-slate-600"><?= esc($unit['email']) ?></div>
                                        <?php endif; ?>
                                        <?php if (empty($unit['pic_name']) && empty($unit['phone']) && empty($unit['email'])): ?>
                                            <span class="text-xs text-slate-500">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td role="cell" class="align-middle px-3 py-3 text-sm max-lg:col-span-1 max-lg:p-0" data-label="Akun PIC">
                                        <?php if ($picCount > 0 && $primaryUser !== ''): ?>
                                            <a class="inline-block font-mono text-xs font-semibold text-royal-blue hover:text-info-ink hover:underline focus-visible:outline-2 focus-visible:outline-royal-blue" href="<?= $unitUrl ?>#mpz-pic-access-heading" title="Lihat akun PIC"><?= esc(strtoupper($primaryUser)) ?></a>
                                            <?php if ($picCount > 1): ?>
                                                <div class="mt-0.5 text-xs text-slate-600"><?= $picCount ?> akun PIC aktif</div>
                                            <?php endif; ?>
                                            <?php if ($canManageUsers): ?>
                                                <div class="mt-0.5">
                                                    <a
                                                        href="<?= site_url('akses/pengguna?tab=mpz&unit_id=' . (int) $unit['id']) ?>"
                                                        class="text-xs font-semibold text-royal-blue underline hover:text-midnight focus-visible:outline-2 focus-visible:outline-royal-blue"
                                                    >Kelola</a>
                                                </div>
                                            <?php endif; ?>
                                        <?php elseif ($canManageUsers): ?>
                                            <a
                                                href="<?= site_url('akses/pengguna?tab=mpz&create_unit=' . (int) $unit['id']) ?>"
                                                class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-dashed border-slate-300 bg-white px-2.5 py-1 text-xs font-semibold text-royal-blue transition-colors hover:border-royal-blue hover:bg-soft-blue focus-visible:outline-2 focus-visible:outline-royal-blue"
                                                aria-label="Buat akun PIC <?= esc($unit['name']) ?> di Manajemen Pengguna"
                                            >
                                                <span class="ms-icon text-sm" aria-hidden="true">person_add</span>
                                                <span>Buat akun</span>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-xs text-slate-500">Belum ada</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($canManage): ?>
                                        <?php
                                        $isUnitActive   = strtoupper((string) ($unit['partnership_status'] ?? 'ACTIVE')) === 'ACTIVE';
                                        $nextStatus     = $isUnitActive ? 'INACTIVE' : 'ACTIVE';
                                        $toggleLabel    = $isUnitActive ? 'Nonaktifkan' : 'Aktifkan';
                                        $toggleIcon     = $isUnitActive ? 'block' : 'check_circle';
                                        $toggleClass    = $isUnitActive
                                            ? 'bg-err-bg text-err-ink hover:bg-red-200 focus-visible:outline-err-ink'
                                            : 'bg-ok-bg text-ok-ink hover:bg-emerald-200 focus-visible:outline-ok-ink';
                                        ?>
                                        <td role="cell" class="mpz-td-action align-middle px-3 py-3 text-center max-lg:col-span-1 max-lg:justify-self-end max-lg:p-0" data-label="Aksi">
                                            <div class="inline-flex items-center justify-center gap-1.5">
                                                <button
                                                    type="button"
                                                    class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-warn-bg text-warn-ink transition-colors hover:bg-amber-200 focus-visible:outline-2 focus-visible:outline-royal-blue"
                                                    data-mpz-edit-open="1"
                                                    <?= $editAttrs ?>
                                                    title="Edit <?= esc($unit['name']) ?>"
                                                    aria-label="Edit <?= esc($unit['name']) ?>"
                                                >
                                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">edit_square</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 transition-colors focus-visible:outline-2 <?= $toggleClass ?>"
                                                    data-mpz-toggle-status="1"
                                                    data-status-url="<?= site_url('mpz/' . $unit['id'] . '/status') ?>"
                                                    data-unit-name="<?= esc($unit['name']) ?>"
                                                    data-target-status="<?= $nextStatus ?>"
                                                    data-return-list="1"
                                                    data-fallback-dialog="toggle-mpz-status-dialog"
                                                    title="<?= $toggleLabel ?> <?= esc($unit['name']) ?>"
                                                    aria-label="<?= $toggleLabel ?> <?= esc($unit['name']) ?>"
                                                >
                                                    <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= $toggleIcon ?></span>
                                                </button>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-cool-gray px-4 py-3 sm:px-5">
                    <?= $this->include('partials/pagination') ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($canManage): ?>
        <?= view('mpz/quick_dialog', [
            'mode'               => 'create',
            'categories'         => $activeCategories ?? $categories,
            'channels'           => $channels ?? [],
            'regions'            => $regions ?? [],
            'unpartneredSchools' => $unpartneredSchools ?? [],
            'categoryMeta'       => $createCategoryMeta ?? [],
            'provinces'          => $provinces ?? [],
        ]) ?>

        <?= view('mpz/quick_dialog', [
            'mode'               => 'edit',
            'categories'         => $categories,
            'channels'           => $channels ?? [],
            'regions'            => $regions ?? [],
            'unpartneredSchools' => [],
            'categoryMeta'       => $editCategoryMeta ?? [],
            'provinces'          => $provinces ?? [],
        ]) ?>

        <dialog id="toggle-mpz-status-dialog" class="app-dialog w-[min(30rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl border border-cool-gray bg-white p-0 shadow-dialog" aria-labelledby="toggle-mpz-status-title">
            <div class="flex items-center justify-between gap-4 border-b border-cool-gray bg-white px-5 py-4 text-midnight">
                <h2 id="toggle-mpz-status-title" class="m-0 text-base font-bold text-midnight" data-mpz-toggle-title>Ubah Status MPZ</h2>
                <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100 hover:text-midnight focus-visible:outline-2 focus-visible:outline-royal-blue" data-dialog-close="1" aria-label="Tutup dialog">
                    <span class="ms-icon" aria-hidden="true">close</span>
                </button>
            </div>
            <div class="p-5">
                <p class="mb-4 text-sm text-slate-600" data-mpz-toggle-desc>Status unit MPZ akan diperbarui. Data dan akun PIC tetap tersimpan utuh.</p>
                <form id="toggle-mpz-status-form" method="post" action="" hx-boost="false">
                    <?= csrf_field() ?>
                    <input type="hidden" name="partnership_status" value="" data-mpz-toggle-status-input>
                    <input type="hidden" name="return_to" value="/mpz" data-mpz-toggle-return-input>
                    <div>
                        <label for="toggle_mpz_reason" class="mb-1 block text-sm font-semibold text-midnight">Catatan (opsional)</label>
                        <input
                            type="text"
                            id="toggle_mpz_reason"
                            name="reason"
                            class="<?= $nativeSelectTw ?>"
                            maxlength="500"
                            placeholder="Contoh: Kemitraan jeda sementara atau aktif kembali"
                        >
                    </div>
                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                        <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:opacity-90" data-mpz-toggle-submit>Simpan</button>
                    </div>
                </form>
            </div>
        </dialog>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
