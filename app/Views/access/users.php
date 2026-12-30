<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$oldAdd          = session()->getFlashdata('user_form_old');
$oldAdd          = is_array($oldAdd) ? $oldAdd : [];
$addGroup        = ($canManageAdmins && in_array($oldAdd['user_group'] ?? $activeTab, ['mpz', 'admin'], true))
    ? (string) ($oldAdd['user_group'] ?? $activeTab)
    : 'mpz';
$addSendEmail    = ! empty($oldAdd['send_email']);
$prefillUnitId   = (int) ($prefillUnitId ?? 0);
$selectedUnitIds = [];
if (isset($oldAdd['unit_ids']) && is_array($oldAdd['unit_ids'])) {
    $selectedUnitIds = array_values(array_unique(array_filter(array_map('intval', $oldAdd['unit_ids']), static fn (int $v): bool => $v > 0)));
} elseif (! empty($oldAdd['unit_id'])) {
    $selectedUnitIds = [(int) $oldAdd['unit_id']];
} elseif ($prefillUnitId > 0) {
    $selectedUnitIds = [$prefillUnitId];
}

$unitIdsByUser       = is_array($unitIdsByUser ?? null) ? $unitIdsByUser : [];
$directUnitByKoord   = is_array($directUnitByKoord ?? null) ? $directUnitByKoord : [];
$regionIdsByUser     = is_array($regionIdsByUser ?? null) ? $regionIdsByUser : [];
$regionNameMap       = is_array($regionNameMap ?? null) ? $regionNameMap : [];
$regions             = is_array($regions ?? null) ? $regions : [];
$unitAccountCount    = is_array($unitAccountCount ?? null) ? $unitAccountCount : [];
$provinceUnitMap     = is_array($provinceUnitMap ?? null) ? $provinceUnitMap : [];
$menuModules         = is_array($menuModules ?? null) ? $menuModules : [];
$roleDefaultModes    = is_array($roleDefaultModes ?? null) ? $roleDefaultModes : [];
$roleScopeModes      = is_array($roleScopeModes ?? null) ? $roleScopeModes : [];
$primaryRoleByUser   = is_array($primaryRoleByUser ?? null) ? $primaryRoleByUser : [];
$menuModesByUser     = is_array($menuModesByUser ?? null) ? $menuModesByUser : [];
$accessSummaryByUser = is_array($accessSummaryByUser ?? null) ? $accessSummaryByUser : [];

$adminRoles = is_array($adminRoles ?? null) ? $adminRoles : [];
$defaultAddRoleId   = (int) ($oldAdd['role_id'] ?? 0);
$defaultAddRoleCode = '';
if ($defaultAddRoleId > 0) {
    foreach ($adminRoles as $r) {
        if ((int) $r['id'] === $defaultAddRoleId) {
            $defaultAddRoleCode = (string) $r['code'];
            break;
        }
    }
}
if ($defaultAddRoleId === 0 && $adminRoles !== []) {
    foreach ($adminRoles as $r) {
        if (($r['code'] ?? '') === 'admin_laz') {
            $defaultAddRoleId   = (int) $r['id'];
            $defaultAddRoleCode = 'admin_laz';
            break;
        }
    }
    if ($defaultAddRoleId === 0) {
        $defaultAddRoleId   = (int) $adminRoles[0]['id'];
        $defaultAddRoleCode = (string) $adminRoles[0]['code'];
    }
}

$initialAddModes = ! empty($oldAdd['menu_modes']) && is_array($oldAdd['menu_modes'])
    ? $oldAdd['menu_modes']
    : ($roleDefaultModes[$defaultAddRoleCode] ?? []);

$unitMetaMap = [];
foreach ($units as $un) {
    $uidKey    = (int) $un['id'];
    $metaParts = array_values(array_filter([
        trim((string) ($un['region_name'] ?? '')),
        trim((string) ($un['category_code'] ?? '')),
        trim((string) ($un['city'] ?? $un['province'] ?? '')),
    ]));
    $keywords = trim(implode(' ', array_filter([
        (string) ($un['name'] ?? ''),
        (string) ($un['code'] ?? ''),
        (string) ($un['category_name'] ?? ''),
        (string) ($un['category_code'] ?? ''),
        (string) ($un['city'] ?? ''),
        (string) ($un['province'] ?? ''),
        (string) ($un['district'] ?? ''),
        (string) ($un['pic_name'] ?? ''),
        (string) ($un['email'] ?? ''),
    ])));
    $unitMetaMap[$uidKey] = [
        'meta'          => implode(' · ', $metaParts),
        'keywords'      => $keywords,
        'account_count' => (int) ($unitAccountCount[$uidKey] ?? 0),
    ];
}

$roleBadgeClass = static function (string $code): string {
    return match ($code) {
        'super_admin'          => 'bg-violet-100 text-violet-900',
        'koordinator_regional' => 'bg-emerald-100 text-emerald-900',
        'mpz'                  => 'bg-sky-100 text-sky-900',
        default                => 'bg-blue-100 text-blue-900',
    };
};

$renderMenuAccessTable = static function (string $prefix, array $modules, array $initialModes): void {
    $lastGroup = '';
    ?>
    <div data-menu-matrix="1" class="space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <p class="text-sm font-semibold text-midnight">Hak Akses Menu</p>
                <p class="text-xs text-slate-600">Pilih tingkat akses per menu untuk akun ini.</p>
            </div>
            <button
                type="button"
                data-reset-role-modes="1"
                class="inline-flex min-h-9 cursor-pointer items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-semibold text-slate-700 transition-colors hover:bg-soft-blue hover:text-royal-blue focus-visible:outline-2 focus-visible:outline-royal-blue"
            >
                <span class="ms-icon ms-icon-sm" aria-hidden="true">restart_alt</span>
                <span>Reset Default Role</span>
            </button>
        </div>

        <div class="overflow-hidden rounded-xl border border-cool-gray bg-white">
            <div class="hidden grid-cols-[minmax(0,1fr)_auto] items-center gap-3 border-b border-cool-gray bg-table-head px-3.5 py-2 text-[0.72rem] font-bold uppercase tracking-wide text-slate-600 sm:grid">
                <span>Menu</span>
                <span class="grid w-[14.25rem] grid-cols-3 text-center">
                    <span>Tidak Ada</span>
                    <span>Baca</span>
                    <span>Kelola</span>
                </span>
            </div>
            <div class="divide-y divide-cool-gray/70">
                <?php foreach ($modules as $mod): ?>
                    <?php
                    $mKey          = (string) $mod['key'];
                    $hasRead       = ! empty($mod['read_perms']);
                    $hasManage     = ! empty($mod['manage_perms']);
                    $koordAllowed  = ! empty($mod['koord_allowed']);
                    $superOnly     = ! empty($mod['superadmin_only']);
                    $selectedMode  = strtolower((string) ($initialModes[$mKey] ?? 'none'));
                    if (! in_array($selectedMode, ['none', 'read', 'manage'], true)) {
                        $selectedMode = 'none';
                    }
                    if ($selectedMode === 'read' && ! $hasRead) {
                        $selectedMode = 'none';
                    }
                    if ($selectedMode === 'manage' && ! $hasManage) {
                        $selectedMode = $hasRead ? 'read' : 'none';
                    }
                    $groupName = (string) ($mod['group'] ?? '');
                    ?>
                    <?php if ($groupName !== '' && $groupName !== $lastGroup): ?>
                        <?php $lastGroup = $groupName; ?>
                        <div class="bg-slate-50 px-3.5 py-1.5 text-[0.68rem] font-bold uppercase tracking-wider text-slate-500">
                            <?= esc($groupName) ?>
                        </div>
                    <?php endif; ?>
                    <div
                        class="flex flex-col gap-2 px-3.5 py-2.5 sm:grid sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center sm:gap-3"
                        data-menu-row="<?= esc($mKey) ?>"
                        data-koord-allowed="<?= $koordAllowed ? '1' : '0' ?>"
                        data-superadmin-only="<?= $superOnly ? '1' : '0' ?>"
                        data-has-read="<?= $hasRead ? '1' : '0' ?>"
                        data-has-manage="<?= $hasManage ? '1' : '0' ?>"
                    >
                        <div class="flex min-w-0 items-center gap-2">
                            <span class="ms-icon ms-icon-sm shrink-0 text-slate-500" aria-hidden="true"><?= esc((string) $mod['icon']) ?></span>
                            <div class="min-w-0">
                                <span class="block truncate text-sm font-medium text-midnight"><?= esc((string) $mod['label']) ?></span>
                                <?php if ($superOnly): ?>
                                    <span class="block text-[0.68rem] font-semibold text-violet-700" data-row-lock-note="super">Khusus Superadmin</span>
                                <?php elseif (! $koordAllowed): ?>
                                    <span class="hidden text-[0.68rem] font-medium text-slate-500" data-row-lock-note="koord">Tidak tersedia untuk Koordinator</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="grid w-full grid-cols-3 gap-1 sm:w-[14.25rem]" role="radiogroup" aria-label="Akses <?= esc((string) $mod['label']) ?>">
                            <label class="relative flex min-h-9 cursor-pointer items-center justify-center">
                                <input
                                    type="radio"
                                    name="menu_modes[<?= esc($mKey) ?>]"
                                    value="none"
                                    class="peer sr-only"
                                    data-mode-radio="none"
                                    <?= $selectedMode === 'none' ? 'checked' : '' ?>
                                >
                                <span class="inline-flex h-9 w-full items-center justify-center rounded-lg border border-slate-200 bg-slate-50 px-1.5 text-[0.72rem] font-semibold text-slate-600 transition-colors hover:bg-slate-100 hover:text-midnight peer-checked:border-slate-700 peer-checked:bg-slate-700 peer-checked:text-white peer-checked:hover:border-slate-800 peer-checked:hover:bg-slate-800 peer-checked:hover:text-white peer-focus-visible:outline-2 peer-focus-visible:outline-royal-blue peer-disabled:cursor-not-allowed peer-disabled:opacity-35 peer-disabled:hover:bg-slate-50 peer-disabled:hover:text-slate-600">Tidak Ada</span>
                            </label>

                            <?php if ($hasRead): ?>
                                <label class="relative flex min-h-9 cursor-pointer items-center justify-center">
                                    <input
                                        type="radio"
                                        name="menu_modes[<?= esc($mKey) ?>]"
                                        value="read"
                                        class="peer sr-only"
                                        data-mode-radio="read"
                                        <?= $selectedMode === 'read' ? 'checked' : '' ?>
                                    >
                                    <span class="inline-flex h-9 w-full items-center justify-center rounded-lg border border-slate-200 bg-slate-50 px-1.5 text-[0.72rem] font-semibold text-slate-600 transition-colors hover:bg-sky-50 hover:text-sky-900 peer-checked:border-sky-700 peer-checked:bg-sky-700 peer-checked:text-white peer-checked:hover:border-sky-800 peer-checked:hover:bg-sky-800 peer-checked:hover:text-white peer-focus-visible:outline-2 peer-focus-visible:outline-royal-blue peer-disabled:cursor-not-allowed peer-disabled:opacity-35 peer-disabled:hover:bg-slate-50 peer-disabled:hover:text-slate-600">Baca</span>
                                </label>
                            <?php else: ?>
                                <span class="inline-flex h-9 items-center justify-center text-xs text-slate-300" aria-hidden="true">—</span>
                            <?php endif; ?>

                            <?php if ($hasManage): ?>
                                <label class="relative flex min-h-9 cursor-pointer items-center justify-center">
                                    <input
                                        type="radio"
                                        name="menu_modes[<?= esc($mKey) ?>]"
                                        value="manage"
                                        class="peer sr-only"
                                        data-mode-radio="manage"
                                        <?= $selectedMode === 'manage' ? 'checked' : '' ?>
                                    >
                                    <span class="inline-flex h-9 w-full items-center justify-center rounded-lg border border-slate-200 bg-slate-50 px-1.5 text-[0.72rem] font-semibold text-slate-600 transition-colors hover:bg-soft-blue hover:text-royal-blue peer-checked:border-royal-blue peer-checked:bg-royal-blue peer-checked:text-white peer-checked:hover:border-royal-blue-hover peer-checked:hover:bg-royal-blue-hover peer-checked:hover:text-white peer-focus-visible:outline-2 peer-focus-visible:outline-royal-blue peer-disabled:cursor-not-allowed peer-disabled:opacity-35 peer-disabled:hover:bg-slate-50 peer-disabled:hover:text-slate-600">Kelola</span>
                                </label>
                            <?php else: ?>
                                <span class="inline-flex h-9 items-center justify-center text-xs text-slate-300" aria-hidden="true">—</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php
};

$renderKoordUnitsPicker = static function (string $prefix, array $regions, array $units, array $unitMetaMap, array $provinceUnitMap, array $selectedRegionIds = [], array $selectedIds = []): void {
    $wrapId      = $prefix . '_koord_units_wrap';
    $regionSelId = $prefix . '_koord_regions';
    $selectId    = $prefix . '_koord_units';
    $provSelId   = $prefix . '_koord_prov_quick';
    ?>
    <div id="<?= esc($wrapId) ?>" data-koord-units-wrap="1" class="hidden space-y-3 rounded-xl border border-emerald-200 bg-emerald-50/70 p-3.5 sm:col-span-2">
        <div>
            <label for="<?= esc($regionSelId) ?>" class="block text-sm font-semibold text-emerald-950">Regional Binaan *</label>
            <p class="text-xs text-emerald-900/80">Pilih Regional yang dipimpin. Seluruh MPZ yang diset ke Regional tersebut otomatis masuk cakupan (read-only) koordinator ini.</p>
        </div>

        <div>
            <select
                id="<?= esc($regionSelId) ?>"
                name="scope_region_ids[]"
                multiple
                class="tw-select w-full"
                data-tom-select="1"
                data-tom-multi="1"
                data-koord-region-select="1"
                data-placeholder="Pilih satu atau lebih Regional..."
            >
                <?php foreach ($regions as $rg): ?>
                    <?php $rgId = (int) $rg['id']; ?>
                    <option value="<?= $rgId ?>" <?= in_array($rgId, $selectedRegionIds, true) ? 'selected' : '' ?>>
                        <?= esc($rg['name']) ?> (<?= (int) ($rg['unit_count'] ?? 0) ?> MPZ)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <details class="rounded-lg border border-emerald-200/90 bg-white/80 px-3 py-2">
            <summary class="cursor-pointer text-xs font-semibold text-emerald-900">Tambahan opsional: pilih unit MPZ tertentu secara manual</summary>
            <div class="mt-2.5 space-y-2">
                <?php if ($provinceUnitMap !== []): ?>
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <div class="min-w-0 flex-1">
                            <select id="<?= esc($provSelId) ?>" class="tw-select w-full" data-tom-select="1" data-placeholder="Cari atau pilih provinsi...">
                                <option value="">Pilih semua MPZ di Provinsi...</option>
                                <?php foreach ($provinceUnitMap as $provName => $provUnitIds): ?>
                                    <option value="<?= esc($provName) ?>"><?= esc($provName) ?> (<?= count($provUnitIds) ?> unit)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button
                            type="button"
                            data-province-quick-add="1"
                            data-source-select="<?= esc($provSelId) ?>"
                            data-target-select="<?= esc($selectId) ?>"
                            class="inline-flex min-h-10 shrink-0 cursor-pointer items-center justify-center gap-1 rounded-[10px] border border-emerald-400 bg-white px-3 text-xs font-semibold text-emerald-900 transition-colors hover:bg-emerald-100"
                        >
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">playlist_add</span>
                            <span>Tambahkan</span>
                        </button>
                    </div>
                <?php endif; ?>

                <select
                    id="<?= esc($selectId) ?>"
                    name="scope_unit_ids[]"
                    multiple
                    class="tw-select w-full"
                    data-tom-select="1"
                    data-tom-multi="1"
                    data-mpz-unit-picker="1"
                    data-koord-unit-select="1"
                    data-placeholder="Opsional: ketik nama MPZ..."
                >
                    <?php foreach ($units as $un): ?>
                        <?php
                        $uidKey = (int) $un['id'];
                        $meta   = $unitMetaMap[$uidKey];
                        ?>
                        <option
                            value="<?= $uidKey ?>"
                            data-meta="<?= esc($meta['meta']) ?>"
                            data-keywords="<?= esc($meta['keywords']) ?>"
                            data-account-count="<?= (int) $meta['account_count'] ?>"
                            <?= in_array($uidKey, $selectedIds, true) ? 'selected' : '' ?>
                        ><?= esc($un['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <p data-unit-error="1" class="mt-1 hidden text-xs font-medium text-err-ink" role="alert"></p>
            </div>
        </details>
    </div>
    <?php
};

$inputTw     = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$selectTw    = 'h-11 w-full rounded-[10px] border border-slate-300 bg-white pl-3 pr-8 text-sm text-midnight truncate hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$resetUrl    = site_url('akses/pengguna?tab=' . $activeTab);
$statusLabel = [
    'ACTIVE'    => ['Aktif', 'bg-ok-bg text-ok-ink'],
    'SUSPENDED' => ['Ditangguhkan', 'bg-warn-bg text-warn-ink'],
    'REVOKED'   => ['Dicabut', 'bg-err-bg text-err-ink'],
];
?>
<div class="mpz-page space-y-4">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Manajemen Pengguna</h1>
            <p class="mt-0.5 text-sm text-slate-600">
                <?= $canManageAdmins
                    ? 'Buat dan kelola akun login Mitra MPZ, Admin LAZ beserta hak akses menunya, dan Koordinator Regional beserta MPZ binaannya.'
                    : 'Buat dan kelola akun login Mitra MPZ dengan mudah.' ?>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                data-dialog-open="add-user-dialog"
                class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2 sm:flex-none"
            >
                <span class="ms-icon ms-icon-sm" aria-hidden="true">person_add</span>
                <span><?= $activeTab === 'admin' ? 'Tambah Admin' : 'Tambah Pengguna MPZ' ?></span>
            </button>
        </div>
    </header>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <nav class="inline-flex flex-wrap items-center gap-1 rounded-xl bg-slate-200/70 p-1" aria-label="Kategori pengguna">
            <a
                href="<?= site_url('akses/pengguna?tab=mpz') ?>"
                class="inline-flex min-h-11 items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-royal-blue <?= $activeTab === 'mpz' ? 'bg-white text-royal-blue shadow-card' : 'text-slate-700 hover:bg-white/60 hover:text-midnight' ?>"
                <?= $activeTab === 'mpz' ? 'aria-current="page"' : '' ?>
            >
                <span class="ms-icon ms-icon-sm" aria-hidden="true">storefront</span>
                <span>Pengguna MPZ</span>
                <span class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[0.7rem] font-bold tabular-nums <?= $activeTab === 'mpz' ? 'bg-soft-blue text-royal-blue' : 'bg-white/80 text-slate-700' ?>"><?= (int) ($counts['mpz'] ?? 0) ?></span>
            </a>
            <?php if ($canManageAdmins): ?>
                <a
                    href="<?= site_url('akses/pengguna?tab=admin') ?>"
                    class="inline-flex min-h-11 items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-royal-blue <?= $activeTab === 'admin' ? 'bg-white text-royal-blue shadow-card' : 'text-slate-700 hover:bg-white/60 hover:text-midnight' ?>"
                    <?= $activeTab === 'admin' ? 'aria-current="page"' : '' ?>
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">admin_panel_settings</span>
                    <span>Pengguna Admin</span>
                    <span class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[0.7rem] font-bold tabular-nums <?= $activeTab === 'admin' ? 'bg-soft-blue text-royal-blue' : 'bg-white/80 text-slate-700' ?>"><?= (int) ($counts['admin'] ?? 0) ?></span>
                </a>
            <?php endif; ?>
        </nav>

        <?php if (! $canManageAdmins): ?>
            <p class="inline-flex items-center gap-1.5 rounded-lg border border-info-bg bg-soft-blue px-3 py-1.5 text-xs font-medium text-info-ink">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">shield</span>
                <span>Admin LAZ hanya dapat mengelola akun Mitra MPZ.</span>
            </p>
        <?php endif; ?>
    </div>

    <?php if ($activeTab === 'mpz' && ! empty($unitsWithoutAccount)): ?>
        <details class="mpz-collapse overflow-hidden rounded-xl border border-amber-200 bg-amber-50/70 shadow-card">
            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-4 py-2.5 text-sm transition-colors hover:bg-amber-100/60 focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:-outline-offset-2 sm:px-5">
                <span class="flex min-w-0 items-center gap-2">
                    <span class="ms-icon ms-icon-sm shrink-0 text-warn-ink" aria-hidden="true">person_alert</span>
                    <span class="truncate font-bold text-midnight">Unit MPZ Belum Punya Akun</span>
                    <span class="shrink-0 rounded-full bg-warn-bg px-2.5 py-0.5 text-xs font-bold tabular-nums text-warn-ink"><?= count($unitsWithoutAccount) ?> unit</span>
                </span>
                <span class="flex shrink-0 items-center gap-1 text-xs font-semibold text-warn-ink">
                    <span class="mpz-collapse-label-closed">Lihat daftar</span>
                    <span class="mpz-collapse-label-open">Tutup</span>
                    <span class="ms-icon ms-icon-sm mpz-collapse-chevron transition-transform" aria-hidden="true">expand_more</span>
                </span>
            </summary>
            <ul class="divide-y divide-amber-200/70 border-t border-amber-200/80 bg-white">
                <?php foreach ($unitsWithoutAccount as $un): ?>
                    <?php $locText = mpz_format_location($un); ?>
                    <li class="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="<?= site_url('mpz/' . (int) $un['id']) ?>" class="text-sm font-bold text-midnight hover:text-royal-blue hover:underline"><?= esc($un['name']) ?></a>
                                <?php if (! empty($un['category_code'])): ?>
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[0.68rem] font-bold <?= esc(mpz_category_badge_class((string) $un['category_code'], (string) ($un['entity_group'] ?? ''))) ?>"><?= esc($un['category_code']) ?></span>
                                <?php endif; ?>
                            </div>
                            <p class="text-xs text-slate-700">
                                <?php if ($locText !== ''): ?>
                                    <span><?= esc($locText) ?></span>
                                <?php endif; ?>
                                <?php if (! empty($un['pic_name'])): ?>
                                    <span><?= $locText !== '' ? ' · ' : '' ?>PIC: <?= esc($un['pic_name']) ?></span>
                                <?php endif; ?>
                                <?php if (! empty($un['email'])): ?>
                                    <span> · <?= esc($un['email']) ?></span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <button
                            type="button"
                            class="inline-flex min-h-11 shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue"
                            data-user-add-unit="1"
                            data-unit-id="<?= (int) $un['id'] ?>"
                            data-pic-name="<?= esc((string) ($un['pic_name'] ?? '')) ?>"
                            data-email="<?= esc((string) ($un['email'] ?? '')) ?>"
                        >
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">person_add</span>
                            <span>Buat Akun</span>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5" aria-label="Filter pengguna">
        <form
            id="users-filter-form"
            method="get"
            action="<?= site_url('akses/pengguna') ?>"
            hx-get="<?= site_url('akses/pengguna') ?>"
            hx-target="#users-results"
            hx-select="#users-results"
            hx-swap="outerHTML"
            hx-push-url="true"
            hx-trigger="submit, change from:<?= $activeTab === 'mpz' ? '#usr_unit_id' : '#usr_role_code' ?>, change from:#usr_status, keyup changed delay:300ms from:#usr_q"
            hx-indicator="#htmx-progress"
        >
            <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
            <div class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1.1fr)_minmax(0,0.85fr)_auto]">
                <div class="sm:col-span-2 lg:col-span-1">
                    <label for="usr_q" class="mb-1 block text-xs font-semibold text-slate-700">Cari Pengguna</label>
                    <div class="relative flex items-center">
                        <input
                            type="search"
                            id="usr_q"
                            name="q"
                            class="min-h-11 w-full min-w-0 rounded-[10px] border border-slate-300 bg-white pl-3.5 pr-11 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors"
                            value="<?= esc($filters['q']) ?>"
                            placeholder="<?= $activeTab === 'mpz' ? 'Cari nama, username, email, atau unit MPZ...' : 'Cari nama, username, email, atau role...' ?>"
                            data-shortcut-search="1"
                        >
                        <button type="submit" class="absolute right-0.5 inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[8px] border-0 bg-transparent text-slate-600 transition-colors hover:bg-soft-blue hover:text-royal-blue focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:-outline-offset-2" aria-label="Cari pengguna">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">search</span>
                        </button>
                    </div>
                </div>

                <?php if ($activeTab === 'mpz'): ?>
                    <div>
                        <label for="usr_unit_id" class="mb-1 block text-xs font-semibold text-slate-700">Unit MPZ</label>
                        <select id="usr_unit_id" name="unit_id" class="tw-select w-full" data-tom-select="1" data-mpz-unit-picker="1" data-placeholder="Semua Unit (ketik untuk cari)">
                            <option value="">Semua Unit</option>
                            <?php foreach ($units as $un): ?>
                                <?php
                                $uidKey = (int) $un['id'];
                                $meta   = $unitMetaMap[$uidKey];
                                ?>
                                <option
                                    value="<?= $uidKey ?>"
                                    data-meta="<?= esc($meta['meta']) ?>"
                                    data-keywords="<?= esc($meta['keywords']) ?>"
                                    data-account-count="<?= (int) $meta['account_count'] ?>"
                                    <?= (int) $filters['unit_id'] === $uidKey ? 'selected' : '' ?>
                                ><?= esc($un['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else: ?>
                    <div>
                        <label for="usr_role_code" class="mb-1 block text-xs font-semibold text-slate-700">Role</label>
                        <select id="usr_role_code" name="role_code" class="tw-select w-full" data-tom-select="1" data-placeholder="Semua Role">
                            <option value="">Semua Role</option>
                            <?php foreach ($adminRoles as $r): ?>
                                <option value="<?= esc($r['code']) ?>" <?= $filters['role_code'] === $r['code'] ? 'selected' : '' ?>><?= esc($r['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div>
                    <label for="usr_status" class="mb-1 block text-xs font-semibold text-slate-700">Status</label>
                    <select id="usr_status" name="status" class="tw-select w-full" data-tom-select="1" data-placeholder="Semua Status">
                        <option value="">Semua</option>
                        <option value="ACTIVE" <?= $filters['status'] === 'ACTIVE' ? 'selected' : '' ?>>Aktif</option>
                        <option value="SUSPENDED" <?= $filters['status'] === 'SUSPENDED' ? 'selected' : '' ?>>Ditangguhkan</option>
                        <option value="REVOKED" <?= $filters['status'] === 'REVOKED' ? 'selected' : '' ?>>Dicabut</option>
                        <option value="LOCKED" <?= $filters['status'] === 'LOCKED' ? 'selected' : '' ?>>Terkunci</option>
                    </select>
                </div>

                <div class="flex gap-2">
                    <a
                        href="<?= esc($resetUrl) ?>"
                        class="inline-flex min-h-11 flex-1 items-center justify-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue hover:border-royal-blue/40 focus-visible:outline-2 focus-visible:outline-royal-blue lg:flex-none"
                    >Reset</a>
                </div>
            </div>
        </form>
    </section>

    <div id="users-results" class="space-y-4">
        <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card" aria-label="Daftar pengguna">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray px-4 py-3 sm:px-5">
                <h2 class="text-sm font-bold text-midnight">
                    <?= $activeTab === 'admin' ? 'Daftar Pengguna Admin' : 'Daftar Pengguna MPZ' ?>
                </h2>
                <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= count($users) ?> akun</span>
            </div>

            <?php if ($users === []): ?>
                <div class="px-4 py-12 text-center">
                    <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-soft-blue text-royal-blue" aria-hidden="true">
                        <span class="ms-icon">group_off</span>
                    </div>
                    <p class="text-sm font-bold text-midnight">Belum ada pengguna yang cocok</p>
                    <p class="mt-1 text-xs text-slate-600">Ubah kata kunci pencarian atau tambahkan akun baru.</p>
                    <button
                        type="button"
                        data-dialog-open="add-user-dialog"
                        class="mt-4 inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue"
                    >
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">person_add</span>
                        <span><?= $activeTab === 'admin' ? 'Tambah Admin' : 'Tambah Pengguna MPZ' ?></span>
                    </button>
                </div>
            <?php else: ?>
                <div class="hidden overflow-x-auto lg:block">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead class="bg-table-head text-xs font-bold text-slate-600">
                            <tr>
                                <th class="px-4 py-3 sm:px-5">Pengguna</th>
                                <th class="px-4 py-3"><?= $activeTab === 'admin' ? 'Role & Akses Modul' : 'Unit MPZ' ?></th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Login Terakhir</th>
                                <th class="px-4 py-3 text-right sm:px-5">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-cool-gray/80">
                            <?php foreach ($users as $u): ?>
                                <?php
                                $uid          = (int) $u['id'];
                                $assigns      = $assignmentsByUser[$uid] ?? [];
                                $primary      = $assigns[0] ?? null;
                                $rCode        = (string) ($primaryRoleByUser[$uid] ?? ($primary['role_code'] ?? ''));
                                $rId          = (int) ($primary['role_id'] ?? 0);
                                $rName        = (string) ($primary['role_name'] ?? 'Belum Ada Role');
                                $userUnitIds     = $unitIdsByUser[$uid] ?? [];
                                $userDirectUnits = $directUnitByKoord[$uid] ?? [];
                                $userRegionIds   = $regionIdsByUser[$uid] ?? [];
                                $userRegNames    = array_values(array_filter(array_map(static fn (int $rid): string => $regionNameMap[$rid] ?? '', $userRegionIds)));
                                $rScope          = (string) ($roleScopeModes[$rCode] ?? 'GLOBAL');
                                $userModes    = $menuModesByUser[$uid] ?? [];
                                $accessChips  = $accessSummaryByUser[$uid] ?? [];
                                $st           = $statusLabel[$u['status']] ?? [$u['status'], 'bg-slate-100 text-slate-700'];
                                $isSelf       = $uid === (int) $currentUser['id'];
                                $isLocked     = ! empty($u['is_locked']);
                                $mustChange   = (int) ($u['must_change_password'] ?? 0) === 1;
                                $nextStatus   = $u['status'] === 'ACTIVE' ? 'SUSPENDED' : 'ACTIVE';
                                $toggleLabel  = $u['status'] === 'ACTIVE' ? 'Nonaktifkan' : 'Aktifkan';
                                ?>
                                <tr class="transition-colors hover:bg-row-hover">
                                    <td class="px-4 py-3.5 sm:px-5">
                                        <div class="font-semibold text-midnight">
                                            <?= esc($u['full_name']) ?>
                                            <?php if ($isSelf): ?>
                                                <span class="ml-1.5 rounded-full bg-soft-blue px-2 py-0.5 text-[0.68rem] font-semibold text-royal-blue">Anda</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-slate-600">
                                            <?php if (! empty($u['username'])): ?>
                                                <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[0.72rem] text-slate-800"><?= esc($u['username']) ?></span>
                                            <?php endif; ?>
                                            <span><?= esc($u['email']) ?></span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <?php if ($activeTab === 'mpz'): ?>
                                            <?php if ($assigns === []): ?>
                                                <span class="text-xs text-slate-500">Belum ada unit MPZ</span>
                                            <?php else: ?>
                                                <div class="flex flex-wrap gap-1.5">
                                                    <?php foreach ($assigns as $a): ?>
                                                        <span class="inline-flex items-center gap-1 rounded-full bg-sky-100 px-2.5 py-1 text-xs font-semibold text-sky-900">
                                                            <?php if (! empty($a['scope_unit_id'])): ?>
                                                                <a href="<?= site_url('mpz/' . (int) $a['scope_unit_id']) ?>" class="text-inherit hover:underline"><?= esc($a['unit_name'] ?? 'Unit #' . $a['scope_unit_id']) ?></a>
                                                            <?php else: ?>
                                                                <span><?= esc($a['role_name']) ?></span>
                                                            <?php endif; ?>
                                                        </span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <div class="space-y-1.5">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold <?= esc($roleBadgeClass($rCode)) ?>"><?= esc($rName) ?></span>
                                                    <?php if ($rScope === 'REGIONAL'): ?>
                                                        <?php if ($userRegNames !== []): ?>
                                                            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[0.7rem] font-semibold text-emerald-800 ring-1 ring-inset ring-emerald-200">
                                                                <span class="ms-icon ms-icon-sm" style="font-size:14px" aria-hidden="true">public</span>
                                                                <span><?= esc(implode(', ', $userRegNames)) ?></span>
                                                            </span>
                                                        <?php endif; ?>
                                                        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[0.7rem] font-semibold <?= count($userUnitIds) > 0 ? 'bg-emerald-50 text-emerald-800 ring-1 ring-inset ring-emerald-200' : 'bg-warn-bg text-warn-ink' ?>">
                                                            <span class="ms-icon ms-icon-sm" style="font-size:14px" aria-hidden="true">storefront</span>
                                                            <span><?= count($userUnitIds) ?> MPZ binaan</span>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($rCode !== 'super_admin' && $accessChips !== []): ?>
                                                    <div class="flex flex-wrap gap-1">
                                                        <?php foreach (array_slice($accessChips, 0, 5) as $chip): ?>
                                                            <span class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[0.68rem] font-medium <?= $chip['mode'] === 'manage' ? 'bg-soft-blue text-royal-blue' : 'bg-slate-100 text-slate-700' ?>">
                                                                <span><?= esc($chip['label']) ?></span>
                                                                <span class="opacity-70">· <?= $chip['mode'] === 'manage' ? 'Kelola' : 'Baca' ?></span>
                                                            </span>
                                                        <?php endforeach; ?>
                                                        <?php if (count($accessChips) > 5): ?>
                                                            <span class="inline-flex items-center rounded-md bg-slate-100 px-1.5 py-0.5 text-[0.68rem] font-semibold text-slate-600">+<?= count($accessChips) - 5 ?> menu</span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif ($rCode === 'super_admin'): ?>
                                                    <p class="text-[0.7rem] font-medium text-violet-800">Akses penuh ke seluruh modul</p>
                                                <?php elseif ($rCode !== ''): ?>
                                                    <p class="text-[0.7rem] text-warn-ink">Belum ada menu diaktifkan</p>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold <?= esc($st[1]) ?>"><?= esc($st[0]) ?></span>
                                            <?php if ($isLocked): ?>
                                                <span class="inline-flex items-center rounded-full bg-err-bg px-2.5 py-0.5 text-xs font-semibold text-err-ink">Terkunci</span>
                                            <?php endif; ?>
                                            <?php if ($mustChange): ?>
                                                <span class="inline-flex items-center rounded-full bg-warn-bg px-2.5 py-0.5 text-xs font-semibold text-warn-ink">Wajib ganti sandi</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5 text-xs tabular-nums text-slate-600">
                                        <?= ! empty($u['last_login_at']) ? esc(mpz_format_date($u['last_login_at'], true)) : 'Belum pernah' ?>
                                    </td>
                                    <td class="px-4 py-3.5 text-right sm:px-5">
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            <button
                                                type="button"
                                                class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-warn-bg text-warn-ink transition-colors hover:bg-amber-200 focus-visible:outline-2 focus-visible:outline-royal-blue"
                                                title="<?= $activeTab === 'mpz' ? 'Edit akun & unit MPZ' : 'Edit akun, role & akses menu' ?>"
                                                aria-label="Edit <?= esc($u['full_name']) ?>"
                                                data-user-edit-open="1"
                                                data-edit-url="<?= esc(site_url('akses/pengguna/' . $uid . '/update')) ?>"
                                                data-full-name="<?= esc($u['full_name']) ?>"
                                                data-username="<?= esc($u['username'] ?? '') ?>"
                                                data-email="<?= esc($u['email']) ?>"
                                                data-role-id="<?= $rId ?>"
                                                data-role-code="<?= esc($rCode) ?>"
                                                data-is-self="<?= $isSelf ? '1' : '0' ?>"
                                                data-menu-modes="<?= esc(json_encode($userModes)) ?>"
                                                data-unit-ids="<?= esc(json_encode($activeTab === 'mpz' ? $userUnitIds : $userDirectUnits)) ?>"
                                                data-region-ids="<?= esc(json_encode($userRegionIds)) ?>"
                                            >
                                                <span class="ms-icon ms-icon-sm" aria-hidden="true">edit</span>
                                            </button>

                                            <?php if (! $isSelf): ?>
                                                <form
                                                    method="post"
                                                    action="<?= site_url('akses/pengguna/' . $uid . '/kirim-ulang') ?>"
                                                    hx-boost="false"
                                                    class="inline"
                                                    data-confirm="<?= esc('Buat password sementara baru dan kirim info login ke ' . $u['email'] . '? Password lama tidak akan berlaku.') ?>"
                                                    data-confirm-btn="Ya, Reset &amp; Kirim"
                                                    data-confirm-color="#2563eb"
                                                >
                                                    <?= csrf_field() ?>
                                                    <button
                                                        type="submit"
                                                        class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-sky-100 text-sky-900 transition-colors hover:bg-sky-200 focus-visible:outline-2 focus-visible:outline-royal-blue"
                                                        title="Reset & Kirim Email"
                                                        aria-label="Reset password dan kirim email ke <?= esc($u['full_name']) ?>"
                                                    >
                                                        <span class="ms-icon ms-icon-sm" aria-hidden="true">forward_to_inbox</span>
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($isLocked): ?>
                                                <form method="post" action="<?= site_url('akses/pengguna/' . $uid . '/unlock') ?>" class="inline">
                                                    <?= csrf_field() ?>
                                                    <button
                                                        type="submit"
                                                        class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-ok-bg text-ok-ink transition-colors hover:bg-emerald-200 focus-visible:outline-2 focus-visible:outline-royal-blue"
                                                        title="Buka kunci akun"
                                                        aria-label="Buka kunci <?= esc($u['full_name']) ?>"
                                                    >
                                                        <span class="ms-icon ms-icon-sm" aria-hidden="true">lock_open</span>
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if (! $isSelf): ?>
                                                <form
                                                    method="post"
                                                    action="<?= site_url('akses/pengguna/' . $uid . '/status') ?>"
                                                    hx-boost="false"
                                                    class="inline"
                                                    data-confirm="<?= esc($toggleLabel . ' akun ' . $u['full_name'] . '?') ?>"
                                                    data-confirm-btn="<?= esc('Ya, ' . $toggleLabel) ?>"
                                                    data-confirm-color="<?= $u['status'] === 'ACTIVE' ? '#dc2626' : '#15803d' ?>"
                                                >
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="status" value="<?= esc($nextStatus) ?>">
                                                    <button
                                                        type="submit"
                                                        class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 transition-colors focus-visible:outline-2 focus-visible:outline-royal-blue <?= $u['status'] === 'ACTIVE' ? 'bg-err-bg text-err-ink hover:bg-red-200' : 'bg-ok-bg text-ok-ink hover:bg-emerald-200' ?>"
                                                        title="<?= esc($toggleLabel) ?>"
                                                        aria-label="<?= esc($toggleLabel . ' ' . $u['full_name']) ?>"
                                                    >
                                                        <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= $u['status'] === 'ACTIVE' ? 'block' : 'check_circle' ?></span>
                                                    </button>
                                                </form>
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
                    <?php foreach ($users as $u): ?>
                        <?php
                        $uid         = (int) $u['id'];
                        $assigns     = $assignmentsByUser[$uid] ?? [];
                        $primary     = $assigns[0] ?? null;
                        $rCode       = (string) ($primaryRoleByUser[$uid] ?? ($primary['role_code'] ?? ''));
                        $rId         = (int) ($primary['role_id'] ?? 0);
                        $rName       = (string) ($primary['role_name'] ?? 'Belum Ada Role');
                        $userUnitIds     = $unitIdsByUser[$uid] ?? [];
                        $userDirectUnits = $directUnitByKoord[$uid] ?? [];
                        $userRegionIds   = $regionIdsByUser[$uid] ?? [];
                        $rScope          = (string) ($roleScopeModes[$rCode] ?? 'GLOBAL');
                        $userModes   = $menuModesByUser[$uid] ?? [];
                        $accessChips = $accessSummaryByUser[$uid] ?? [];
                        $st          = $statusLabel[$u['status']] ?? [$u['status'], 'bg-slate-100 text-slate-700'];
                        $isSelf      = $uid === (int) $currentUser['id'];
                        $isLocked    = ! empty($u['is_locked']);
                        $mustChange  = (int) ($u['must_change_password'] ?? 0) === 1;
                        $nextStatus  = $u['status'] === 'ACTIVE' ? 'SUSPENDED' : 'ACTIVE';
                        $toggleLabel = $u['status'] === 'ACTIVE' ? 'Nonaktifkan' : 'Aktifkan';
                        ?>
                        <article class="space-y-3 p-4">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="truncate text-sm font-bold text-midnight">
                                        <?= esc($u['full_name']) ?>
                                        <?php if ($isSelf): ?>
                                            <span class="ml-1 rounded-full bg-soft-blue px-2 py-0.5 text-[0.65rem] font-semibold text-royal-blue">Anda</span>
                                        <?php endif; ?>
                                    </h3>
                                    <p class="mt-0.5 truncate text-xs text-slate-600"><?= esc($u['email']) ?></p>
                                    <?php if (! empty($u['username'])): ?>
                                        <p class="mt-0.5 font-mono text-xs text-slate-700">@<?= esc($u['username']) ?></p>
                                    <?php endif; ?>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <span class="rounded-full px-2.5 py-0.5 text-[0.7rem] font-semibold <?= esc($st[1]) ?>"><?= esc($st[0]) ?></span>
                                    <?php if ($isLocked): ?>
                                        <span class="rounded-full bg-err-bg px-2.5 py-0.5 text-[0.7rem] font-semibold text-err-ink">Terkunci</span>
                                    <?php endif; ?>
                                    <?php if ($mustChange): ?>
                                        <span class="rounded-full bg-warn-bg px-2.5 py-0.5 text-[0.7rem] font-semibold text-warn-ink">Wajib ganti sandi</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php if ($activeTab === 'mpz' && $assigns !== []): ?>
                                <div class="flex flex-wrap gap-1.5">
                                    <?php foreach ($assigns as $a): ?>
                                        <span class="rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-medium text-sky-900">
                                            <?= esc($a['unit_name'] ?? '-') ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php elseif ($activeTab === 'admin'): ?>
                                <div class="space-y-1.5">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="rounded-full px-2.5 py-0.5 text-xs font-bold <?= esc($roleBadgeClass($rCode)) ?>"><?= esc($rName) ?></span>
                                        <?php if ($rCode === 'koordinator_regional'): ?>
                                            <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[0.7rem] font-semibold text-emerald-800"><?= count($userUnitIds) ?> MPZ binaan</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($rCode !== 'super_admin' && $accessChips !== []): ?>
                                        <div class="flex flex-wrap gap-1">
                                            <?php foreach (array_slice($accessChips, 0, 4) as $chip): ?>
                                                <span class="rounded-md px-1.5 py-0.5 text-[0.68rem] font-medium <?= $chip['mode'] === 'manage' ? 'bg-soft-blue text-royal-blue' : 'bg-slate-100 text-slate-700' ?>">
                                                    <?= esc($chip['label']) ?> · <?= $chip['mode'] === 'manage' ? 'Kelola' : 'Baca' ?>
                                                </span>
                                            <?php endforeach; ?>
                                            <?php if (count($accessChips) > 4): ?>
                                                <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[0.68rem] font-semibold text-slate-600">+<?= count($accessChips) - 4 ?> menu</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <div class="text-xs text-slate-600">
                                Login terakhir: <?= ! empty($u['last_login_at']) ? esc(mpz_format_date($u['last_login_at'], true)) : 'Belum pernah' ?>
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    class="col-span-2 inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-warn-bg px-3 text-xs font-semibold text-warn-ink"
                                    data-user-edit-open="1"
                                    data-edit-url="<?= esc(site_url('akses/pengguna/' . $uid . '/update')) ?>"
                                    data-full-name="<?= esc($u['full_name']) ?>"
                                    data-username="<?= esc($u['username'] ?? '') ?>"
                                    data-email="<?= esc($u['email']) ?>"
                                    data-role-id="<?= $rId ?>"
                                    data-role-code="<?= esc($rCode) ?>"
                                    data-is-self="<?= $isSelf ? '1' : '0' ?>"
                                    data-menu-modes="<?= esc(json_encode($userModes)) ?>"
                                    data-unit-ids="<?= esc(json_encode($activeTab === 'mpz' ? $userUnitIds : $userDirectUnits)) ?>"
                                    data-region-ids="<?= esc(json_encode($userRegionIds)) ?>"
                                >
                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">edit</span>
                                    <span><?= $activeTab === 'mpz' ? 'Edit Akun & Unit' : 'Edit Akun, Role & Akses' ?></span>
                                </button>
                                <?php if (! $isSelf): ?>
                                    <form
                                        method="post"
                                        action="<?= site_url('akses/pengguna/' . $uid . '/kirim-ulang') ?>"
                                        hx-boost="false"
                                        class="col-span-2"
                                        data-confirm="<?= esc('Buat password sementara baru dan kirim info login ke ' . $u['email'] . '? Password lama tidak akan berlaku.') ?>"
                                        data-confirm-btn="Ya, Reset &amp; Kirim"
                                        data-confirm-color="#2563eb"
                                    >
                                        <?= csrf_field() ?>
                                        <button type="submit" class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-sky-100 px-3 text-xs font-semibold text-sky-900">
                                            <span class="ms-icon ms-icon-sm" aria-hidden="true">forward_to_inbox</span>
                                            <span>Reset &amp; Kirim Email</span>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($isLocked): ?>
                                    <form method="post" action="<?= site_url('akses/pengguna/' . $uid . '/unlock') ?>" class="col-span-2">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-ok-bg px-3 text-xs font-semibold text-ok-ink">
                                            <span class="ms-icon ms-icon-sm" aria-hidden="true">lock_open</span>
                                            <span>Buka Kunci Akun</span>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if (! $isSelf): ?>
                                    <form
                                        method="post"
                                        action="<?= site_url('akses/pengguna/' . $uid . '/status') ?>"
                                        hx-boost="false"
                                        class="col-span-2"
                                        data-confirm="<?= esc($toggleLabel . ' akun ' . $u['full_name'] . '?') ?>"
                                        data-confirm-btn="<?= esc('Ya, ' . $toggleLabel) ?>"
                                        data-confirm-color="<?= $u['status'] === 'ACTIVE' ? '#dc2626' : '#15803d' ?>"
                                    >
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="status" value="<?= esc($nextStatus) ?>">
                                        <button type="submit" class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 px-3 text-xs font-semibold <?= $u['status'] === 'ACTIVE' ? 'bg-err-bg text-err-ink' : 'bg-ok-bg text-ok-ink' ?>">
                                            <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= $u['status'] === 'ACTIVE' ? 'block' : 'check_circle' ?></span>
                                            <span><?= esc($toggleLabel) ?> Akun</span>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<!-- Add User Dialog -->
<dialog
    id="add-user-dialog"
    class="app-dialog mpz-quick-dialog <?= $addGroup === 'admin' ? 'w-[min(96vw,48rem)]' : 'w-[min(94vw,40rem)]' ?> rounded-2xl border-0 bg-white p-0 shadow-dialog"
    aria-labelledby="add-user-title"
    <?= $reopenDialog === 'add-user-dialog' ? 'data-dialog-reopen="1"' : '' ?>
    <?= ($prefillUnitId > 0 && $reopenDialog === '') ? 'data-auto-open-unit="' . $prefillUnitId . '"' : '' ?>
>
    <div class="flex shrink-0 items-center justify-between gap-4 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
        <div class="flex min-w-0 items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-soft-blue text-royal-blue" aria-hidden="true">
                <span class="ms-icon ms-icon-sm">person_add</span>
            </span>
            <div class="min-w-0">
                <h2 id="add-user-title" class="text-base font-bold text-midnight">
                    <?= $addGroup === 'admin' ? 'Tambah Pengguna Admin' : 'Tambah Pengguna MPZ' ?>
                </h2>
                <p class="mt-0.5 truncate text-xs text-slate-600">
                    <?= $addGroup === 'admin'
                        ? 'Atur peran, hak akses menu per akun, dan (jika Koordinator) unit MPZ binaannya.'
                        : 'Akun langsung aktif dan bisa dipakai login.' ?>
                </p>
            </div>
        </div>
        <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
            <span class="ms-icon" aria-hidden="true">close</span>
        </button>
    </div>

    <form
        id="add-user-form"
        method="post"
        action="<?= site_url('akses/pengguna') ?>"
        hx-boost="false"
        class="flex min-h-0 flex-1 flex-col"
        <?php if ($addGroup === 'admin'): ?>
            data-role-access-form="add"
            data-role-defaults="<?= esc(json_encode($roleDefaultModes)) ?>"
            data-province-units="<?= esc(json_encode($provinceUnitMap)) ?>"
        <?php endif; ?>
    >
        <?= csrf_field() ?>
        <input type="hidden" name="user_group" value="<?= esc($addGroup) ?>">

        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5">
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <?php if ($addGroup === 'mpz'): ?>
                    <div class="sm:col-span-2">
                        <label for="add_usr_unit" class="mb-1 block text-sm font-semibold text-midnight">Unit MPZ *</label>
                        <select
                            id="add_usr_unit"
                            name="scope_unit_ids[]"
                            multiple
                            class="tw-select w-full"
                            data-tom-select="1"
                            data-tom-multi="1"
                            data-mpz-unit-picker="1"
                            data-placeholder="Ketik nama, kota, atau kategori MPZ..."
                            required
                        >
                            <?php foreach ($units as $un): ?>
                                <?php
                                $uidKey = (int) $un['id'];
                                $meta   = $unitMetaMap[$uidKey];
                                ?>
                                <option
                                    value="<?= $uidKey ?>"
                                    data-pic-name="<?= esc((string) ($un['pic_name'] ?? '')) ?>"
                                    data-email="<?= esc((string) ($un['email'] ?? '')) ?>"
                                    data-meta="<?= esc($meta['meta']) ?>"
                                    data-keywords="<?= esc($meta['keywords']) ?>"
                                    data-account-count="<?= (int) $meta['account_count'] ?>"
                                    <?= in_array($uidKey, $selectedUnitIds, true) ? 'selected' : '' ?>
                                ><?= esc($un['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p data-unit-error="1" class="mt-1 hidden text-xs font-medium text-err-ink" role="alert"></p>
                        <p class="mt-1 text-xs text-slate-600">Bisa pilih 1 atau beberapa unit. Memilih unit pertama otomatis mengisi Nama &amp; Email dari data PIC bila kosong.</p>
                    </div>
                <?php else: ?>
                    <div class="sm:col-span-2">
                        <label for="add_usr_role" class="mb-1 block text-sm font-semibold text-midnight">Peran Utama *</label>
                        <select id="add_usr_role" name="role_id" class="tw-select w-full" data-tom-select="1" data-placeholder="Cari atau pilih peran" data-role-select="1" required>
                            <?php foreach ($adminRoles as $r): ?>
                                <option
                                    value="<?= (int) $r['id'] ?>"
                                    data-role-code="<?= esc((string) $r['code']) ?>"
                                    data-role-scope="<?= esc((string) ($roleScopeModes[$r['code']] ?? 'GLOBAL')) ?>"
                                    <?= $defaultAddRoleId === (int) $r['id'] ? 'selected' : '' ?>
                                ><?= esc($r['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="mt-1 text-xs text-slate-600">Memilih peran otomatis mengisi rekomendasi akses menu yang bisa Anda sesuaikan per akun.</p>
                    </div>
                <?php endif; ?>

                <div>
                    <label for="add_usr_name" class="mb-1 block text-sm font-semibold text-midnight">Nama Lengkap *</label>
                    <input type="text" id="add_usr_name" name="full_name" class="<?= $inputTw ?>" value="<?= esc($oldAdd['full_name'] ?? '') ?>" maxlength="150" placeholder="Nama pengguna" required>
                </div>
                <div>
                    <label for="add_usr_email" class="mb-1 block text-sm font-semibold text-midnight">Email *</label>
                    <input type="email" id="add_usr_email" name="email" class="<?= $inputTw ?>" value="<?= esc($oldAdd['email'] ?? '') ?>" maxlength="191" placeholder="nama@lembaga.org" required>
                </div>
                <div>
                    <label for="add_usr_username" class="mb-1 flex min-h-8 items-center text-sm font-semibold text-midnight">Username (Opsional)</label>
                    <input type="text" id="add_usr_username" name="username" class="<?= $inputTw ?> font-mono" value="<?= esc($oldAdd['username'] ?? '') ?>" maxlength="64" autocapitalize="none" spellcheck="false" placeholder="Otomatis jika dikosongkan">
                </div>
                <div>
                    <div class="mb-1 flex min-h-8 items-center justify-between gap-2">
                        <label for="add_usr_password" class="block text-sm font-semibold text-midnight">Password *</label>
                        <button
                            type="button"
                            class="inline-flex min-h-8 cursor-pointer items-center gap-1 rounded-md border-0 bg-transparent px-2 text-xs font-semibold text-royal-blue hover:bg-soft-blue focus-visible:outline-2 focus-visible:outline-royal-blue"
                            data-generate-password="add_usr_password"
                        >
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">casino</span>
                            <span>Acak</span>
                        </button>
                    </div>
                    <div class="relative flex items-center">
                        <input type="password" id="add_usr_password" name="password" class="<?= $inputTw ?> pr-10" minlength="8" maxlength="128" autocomplete="new-password" placeholder="Minimal 8 karakter" required>
                        <button type="button" class="absolute right-1.5 inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-slate-600 hover:bg-soft-blue hover:text-royal-blue" data-toggle-password="add_usr_password" aria-pressed="false" aria-label="Lihat password">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">visibility</span>
                        </button>
                    </div>
                </div>

                <?php if ($addGroup === 'admin'): ?>
                    <?php $renderKoordUnitsPicker('add', $regions, $units, $unitMetaMap, $provinceUnitMap, [], $selectedUnitIds); ?>
                <?php endif; ?>
            </div>

            <?php if ($addGroup === 'admin'): ?>
                <div data-super-banner="1" class="hidden flex items-start gap-2.5 rounded-xl border border-violet-200 bg-violet-50 px-3.5 py-3 text-xs text-violet-950">
                    <span class="ms-icon ms-icon-sm mt-0.5 shrink-0 text-violet-700" aria-hidden="true">verified_user</span>
                    <p><strong>Superadmin</strong> otomatis memiliki akses penuh ke seluruh modul, manajemen pengguna, dan jejak audit (tidak dapat dibatasi).</p>
                </div>

                <div data-koord-banner="1" class="hidden flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-xs text-emerald-950">
                    <span class="ms-icon ms-icon-sm mt-0.5 shrink-0 text-emerald-700" aria-hidden="true">visibility</span>
                    <p><strong>Koordinator Regional</strong> dikunci <strong>hanya baca (read-only)</strong> dan hanya dapat melihat MPZ binaan yang dipilih di atas.</p>
                </div>

                <?php $renderMenuAccessTable('add', $menuModules, $initialAddModes); ?>
            <?php endif; ?>

            <label class="flex min-h-11 cursor-pointer items-start gap-2.5 rounded-xl border border-cool-gray bg-cloud-white px-3.5 py-2.5 text-sm text-midnight transition-colors hover:border-royal-blue/40 hover:bg-soft-blue/40">
                <input type="hidden" name="send_email" value="0">
                <input type="checkbox" id="add_usr_send_email" name="send_email" value="1" class="mt-0.5 h-4 w-4 shrink-0 accent-royal-blue" <?= $addSendEmail ? 'checked' : '' ?>>
                <span>
                    <strong class="block text-sm font-semibold text-midnight">Kirim info akun ke email pengguna</strong>
                    <span class="block text-xs text-slate-600">Opsional. Jika SMTP belum aktif, info login tampil sekali untuk disalin manual.</span>
                </span>
            </label>
        </div>

        <div class="flex shrink-0 items-center justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white px-5 py-3.5">
            <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Akun</button>
        </div>
    </form>
</dialog>

<!-- Reusable Edit Dialog (MPZ: unit picker; Admin: unified role + menu access + MPZ binaan) -->
<dialog id="edit-user-dialog" class="app-dialog mpz-quick-dialog <?= $activeTab === 'admin' ? 'w-[min(96vw,48rem)]' : 'w-[min(94vw,38rem)]' ?> rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="edit-user-title">
    <div class="flex shrink-0 items-center justify-between gap-4 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
        <div class="flex min-w-0 items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-warn-bg text-warn-ink" aria-hidden="true">
                <span class="ms-icon ms-icon-sm">manage_accounts</span>
            </span>
            <div class="min-w-0">
                <h2 id="edit-user-title" class="text-base font-bold text-midnight"><?= $activeTab === 'mpz' ? 'Edit Akun & Unit MPZ' : 'Edit Akun, Role & Akses Menu' ?></h2>
                <p class="mt-0.5 truncate text-xs text-slate-600">Kosongkan kolom Password jika tidak ingin mengubah kata sandi.</p>
            </div>
        </div>
        <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
            <span class="ms-icon" aria-hidden="true">close</span>
        </button>
    </div>

    <form
        id="edit-user-form"
        method="post"
        action=""
        hx-boost="false"
        class="flex min-h-0 flex-1 flex-col"
        <?php if ($activeTab === 'admin'): ?>
            data-role-access-form="edit"
            data-role-defaults="<?= esc(json_encode($roleDefaultModes)) ?>"
            data-province-units="<?= esc(json_encode($provinceUnitMap)) ?>"
        <?php endif; ?>
    >
        <?= csrf_field() ?>
        <?php if ($activeTab === 'mpz'): ?>
            <input type="hidden" name="unit_ids_submitted" value="1">
        <?php else: ?>
            <input type="hidden" name="admin_access_submitted" value="1">
            <input type="hidden" name="" value="" data-role-id-hidden="1">
        <?php endif; ?>

        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5">
            <?php if ($activeTab === 'mpz'): ?>
                <div>
                    <label for="edit_usr_units" class="mb-1 block text-sm font-semibold text-midnight">Unit MPZ *</label>
                    <select
                        id="edit_usr_units"
                        name="scope_unit_ids[]"
                        multiple
                        class="tw-select w-full"
                        data-tom-select="1"
                        data-tom-multi="1"
                        data-mpz-unit-picker="1"
                        data-placeholder="Ketik nama, kota, atau kategori MPZ..."
                        required
                    >
                        <?php foreach ($units as $un): ?>
                            <?php
                            $uidKey = (int) $un['id'];
                            $meta   = $unitMetaMap[$uidKey];
                            ?>
                            <option
                                value="<?= $uidKey ?>"
                                data-meta="<?= esc($meta['meta']) ?>"
                                data-keywords="<?= esc($meta['keywords']) ?>"
                                data-account-count="<?= (int) $meta['account_count'] ?>"
                            ><?= esc($un['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p data-unit-error="1" class="mt-1 hidden text-xs font-medium text-err-ink" role="alert"></p>
                    <p class="mt-1 text-xs text-slate-600">Tambah atau hapus unit MPZ langsung dari sini.</p>
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <?php if ($activeTab === 'admin'): ?>
                    <div class="sm:col-span-2">
                        <label for="edit_usr_role" class="mb-1 block text-sm font-semibold text-midnight">Peran Utama *</label>
                        <select id="edit_usr_role" name="role_id" class="tw-select w-full" data-tom-select="1" data-placeholder="Cari atau pilih peran" data-role-select="1" required>
                            <?php foreach ($adminRoles as $r): ?>
                                <option
                                    value="<?= (int) $r['id'] ?>"
                                    data-role-code="<?= esc((string) $r['code']) ?>"
                                    data-role-scope="<?= esc((string) ($roleScopeModes[$r['code']] ?? 'GLOBAL')) ?>"
                                ><?= esc($r['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p data-self-super-note="1" class="mt-1.5 hidden rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-xs font-medium text-warn-ink">
                            Anda tidak dapat menurunkan peran Superadmin Anda sendiri.
                        </p>
                    </div>
                <?php endif; ?>

                <div>
                    <label for="edit_usr_name" class="mb-1 block text-sm font-semibold text-midnight">Nama Lengkap *</label>
                    <input type="text" id="edit_usr_name" name="full_name" class="<?= $inputTw ?>" maxlength="150" required>
                </div>
                <div>
                    <label for="edit_usr_username" class="mb-1 block text-sm font-semibold text-midnight">Username</label>
                    <input type="text" id="edit_usr_username" name="username" class="<?= $inputTw ?> font-mono" maxlength="64" autocapitalize="none" spellcheck="false">
                </div>
                <div class="sm:col-span-2">
                    <label for="edit_usr_email" class="mb-1 block text-sm font-semibold text-midnight">Email *</label>
                    <input type="email" id="edit_usr_email" name="email" class="<?= $inputTw ?>" maxlength="191" required>
                </div>

                <?php if ($activeTab === 'admin'): ?>
                    <?php $renderKoordUnitsPicker('edit', $regions, $units, $unitMetaMap, $provinceUnitMap, [], []); ?>
                <?php endif; ?>
            </div>

            <?php if ($activeTab === 'admin'): ?>
                <div data-super-banner="1" class="hidden flex items-start gap-2.5 rounded-xl border border-violet-200 bg-violet-50 px-3.5 py-3 text-xs text-violet-950">
                    <span class="ms-icon ms-icon-sm mt-0.5 shrink-0 text-violet-700" aria-hidden="true">verified_user</span>
                    <p><strong>Superadmin</strong> otomatis memiliki akses penuh ke seluruh modul, manajemen pengguna, dan jejak audit (tidak dapat dibatasi).</p>
                </div>

                <div data-koord-banner="1" class="hidden flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-xs text-emerald-950">
                    <span class="ms-icon ms-icon-sm mt-0.5 shrink-0 text-emerald-700" aria-hidden="true">visibility</span>
                    <p><strong>Koordinator Regional</strong> dikunci <strong>hanya baca (read-only)</strong> dan hanya dapat melihat MPZ binaan yang dipilih di atas.</p>
                </div>

                <?php $renderMenuAccessTable('edit', $menuModules, []); ?>
            <?php endif; ?>

            <div class="space-y-3 border-t border-cool-gray pt-3.5">
                <div>
                    <div class="mb-1 flex min-h-8 items-center justify-between gap-2">
                        <label for="edit_usr_password" class="block text-sm font-semibold text-midnight">Password Baru (Opsional)</label>
                        <button
                            type="button"
                            class="inline-flex min-h-8 cursor-pointer items-center gap-1 rounded-md border-0 bg-transparent px-2 text-xs font-semibold text-royal-blue hover:bg-soft-blue focus-visible:outline-2 focus-visible:outline-royal-blue"
                            data-generate-password="edit_usr_password"
                        >
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">casino</span>
                            <span>Acak</span>
                        </button>
                    </div>
                    <div class="relative flex items-center">
                        <input type="password" id="edit_usr_password" name="password" class="<?= $inputTw ?> pr-10" minlength="8" maxlength="128" autocomplete="new-password" placeholder="Kosongkan jika tidak diubah">
                        <button type="button" class="absolute right-1.5 inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-slate-600 hover:bg-soft-blue hover:text-royal-blue" data-toggle-password="edit_usr_password" aria-pressed="false" aria-label="Lihat password">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">visibility</span>
                        </button>
                    </div>
                    <p class="mt-1.5 text-xs text-slate-600">Password baru langsung aktif digunakan dan sekaligus membuka kunci akun bila terkunci.</p>
                </div>

                <label class="flex min-h-11 cursor-pointer items-start gap-2.5 rounded-xl border border-cool-gray bg-cloud-white px-3.5 py-2.5 text-sm text-midnight transition-colors hover:border-royal-blue/40 hover:bg-soft-blue/40">
                    <input type="hidden" name="send_email" value="0">
                    <input type="checkbox" id="edit_usr_send_email" name="send_email" value="1" class="mt-0.5 h-4 w-4 shrink-0 accent-royal-blue">
                    <span>
                        <strong class="block text-sm font-semibold text-midnight">Kirim info akun ke email jika password diisi</strong>
                        <span class="block text-xs text-slate-600">Opsional. Diabaikan jika kolom Password dibiarkan kosong.</span>
                    </span>
                </label>
            </div>
        </div>

        <div class="flex shrink-0 items-center justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white px-5 py-3.5">
            <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Perubahan</button>
        </div>
    </form>
</dialog>
<?= $this->endSection() ?>
