<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
use App\Libraries\CollectionPolicy as Policy;

$perms        = $currentUser['permissions'] ?? [];
$days         = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$months       = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$now          = time();
$todayLabel   = $days[(int) date('w', $now)] . ', ' . (int) date('j', $now) . ' ' . $months[(int) date('n', $now)] . ' ' . date('Y', $now) . ' pukul ' . date('H.i.s', $now) . ' WIB';

$unitsTotal   = (int) ($stats['units_total'] ?? 0);
$unitsActive  = (int) ($stats['units_active'] ?? 0);
$isPicView    = ! empty($isUnitPicDashboard);
$isKoordView  = ! empty($isCoordinatorDashboard);
$dashDisabled = ! empty($dashboardDisabled);

$a = array_merge([
    'total_himpun'        => 0,
    'total_laz'           => 0,
    'total_return'        => 0,
    'refund_done'         => 0,
    'refund_pending'      => 0,
    'refund_pct'          => 0,
    'has_est_pending'     => false,
    'pending_est_laz'     => 0,
    'approved_count'      => 0,
    'pending_verify'      => 0,
    'participants_count'  => 0,
    'participants_detail' => [],
    'top_unit'            => null,
    'qurban_kambing'      => 0,
    'qurban_sapi'         => 0,
    'service_laz'         => [],
    'service_totals'      => [],
    'daily_trend'         => [],
    'monthly_trend'       => [],
    'top_units'           => [],
    'category_totals'     => [],
    'akad_breakdown'      => [],
    'recent_deposits'     => [],
], is_array($analytics ?? null) ? $analytics : []);

$filters     = array_merge(['year' => '', 'service' => '', 'category_id' => '', 'region_id' => '', 'channel_id' => '', 'from' => '', 'until' => ''], is_array($dashFilters ?? null) ? $dashFilters : []);
$years       = $filterYears ?? [(int) date('Y')];
$categories  = $filterCategories ?? [];
$regionsFlt  = $filterRegions ?? [];
$channelsFlt = $filterChannels ?? [];
$hasFilter   = ($filters['year'] !== '' || $filters['service'] !== '' || $filters['category_id'] !== '' || $filters['region_id'] !== '' || $filters['channel_id'] !== '' || $filters['from'] !== '' || $filters['until'] !== '');

$fmtRp  = static fn (int $v): string => 'Rp ' . number_format($v, 0, ',', '.');
$fmtPct = static fn (float $v): string => number_format($v, 1, ',', '.') . '%';

$svcColors = [
    'ZISWAF'  => ['dot' => 'bg-[#2563eb]', 'bar' => 'bg-[#2563eb]'],
    'RAMADAN' => ['dot' => 'bg-[#0f1b35]', 'bar' => 'bg-[#0f1b35]'],
    'QURBAN'  => ['dot' => 'bg-[#0f766e]', 'bar' => 'bg-[#0f766e]'],
];
$svcExtraColors = [
    ['dot' => 'bg-[#7c3aed]', 'bar' => 'bg-[#7c3aed]'],
    ['dot' => 'bg-[#d97706]', 'bar' => 'bg-[#d97706]'],
    ['dot' => 'bg-[#e11d48]', 'bar' => 'bg-[#e11d48]'],
    ['dot' => 'bg-[#0284c7]', 'bar' => 'bg-[#0284c7]'],
    ['dot' => 'bg-[#059669]', 'bar' => 'bg-[#059669]'],
    ['dot' => 'bg-[#4f46e5]', 'bar' => 'bg-[#4f46e5]'],
];
$svcColorFor = static function (string $code, int $idx) use ($svcColors, $svcExtraColors): array {
    return $svcColors[$code] ?? $svcExtraColors[$idx % count($svcExtraColors)];
};
$filterServicesList = is_array($filterServices ?? null) ? $filterServices : Policy::serviceLabels(false);

$selectTw = 'h-10 w-full rounded-[10px] border border-slate-200 bg-white pl-3 pr-8 text-xs font-semibold text-midnight hover:border-slate-300 focus:border-royal-blue focus:outline-none focus:ring-2 focus:ring-royal-blue/15 transition-colors';
$dateTw   = 'h-10 w-full rounded-[10px] border border-slate-200 bg-slate-50 px-2.5 text-xs font-medium text-midnight focus:border-royal-blue focus:bg-white focus:outline-none focus:ring-2 focus:ring-royal-blue/15 transition-colors';

$headingText = match (true) {
    $isPicView   => 'Beranda Mitra MPZ',
    $isKoordView => 'Beranda Koordinator Regional',
    default      => 'Dashboard Overview',
};
$subText = match (true) {
    $isPicView   => 'Selamat datang, ' . ($currentUser['full_name'] ?? 'User MPZ') . ' — ringkasan penghimpunan dan pengembalian dana unit Anda.',
    $isKoordView => 'Pemantauan read-only ' . (! empty($coordinatorRegions) ? 'Regional ' . implode(', ', array_column($coordinatorRegions, 'name')) : 'MPZ binaan') . ' untuk ' . ($currentUser['full_name'] ?? 'Koordinator') . '.',
    default      => 'Monitoring penghimpunan, dana dikelola LAZ, dan pengembalian dana secara real-time.',
};
$picTotalBanks = 0;
$picUnitsWithoutBank = [];
foreach ($assignedUnits ?? [] as $au) {
    $bCnt = (int) ($au['verified_bank_count'] ?? 0) + (int) ($au['pending_bank_count'] ?? 0);
    $picTotalBanks += $bCnt;
    if ($bCnt === 0) {
        $picUnitsWithoutBank[] = $au;
    }
}
$missingBankReminder = (int) ($navReminders['mpz']['count'] ?? 0);

$topUnitsPayload = array_map(static fn (array $tu): array => [
    'unit_id' => (int) $tu['unit_id'],
    'name'    => (string) $tu['name'],
    'amount'  => (int) $tu['amount'],
    'url'     => site_url('mpz/' . (int) $tu['unit_id']),
], $a['top_units']);
?>
<?php if ($dashDisabled): ?>
    <section class="empty-state">
        <div class="empty-state-icon" aria-hidden="true">
            <span class="ms-icon ms-icon-lg">visibility_off</span>
        </div>
        <h2>Dashboard tidak diaktifkan</h2>
        <p>Modul Dashboard sedang dinonaktifkan untuk peran Anda. Silakan pilih menu lain yang tersedia di sidebar atau hubungi Superadmin.</p>
    </section>
<?php else: ?>
<div class="space-y-5">
    <!-- Header -->
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.85rem]"><?= esc($headingText) ?></h1>
            <p class="mt-1 text-xs text-slate-600 sm:text-sm"><?= esc($subText) ?></p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($isPicView && in_array('collections.submit', $perms, true)): ?>
                <a href="<?= site_url('penghimpunan/riwayat?tambah=1') ?>" class="inline-flex min-h-10 items-center gap-1.5 rounded-[10px] bg-royal-blue px-4 text-xs font-semibold text-white hover:bg-royal-blue-hover transition-colors">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                    <span>Input ZISWAF</span>
                </a>
            <?php elseif (! $isPicView && ! $isKoordView && in_array('mpz.manage', $perms, true)): ?>
                <a href="<?= site_url('mpz/tambah') ?>" class="inline-flex min-h-10 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-3.5 text-xs font-semibold text-midnight hover:bg-soft-blue transition-colors">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                    <span>Tambah MPZ</span>
                </a>
            <?php endif; ?>
            <span class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-cool-gray bg-white px-3.5 text-xs font-semibold text-midnight">
                <span class="h-2 w-2 rounded-full bg-emerald-500" aria-hidden="true"></span>
                <span id="dash-live-clock" class="tabular-nums"><?= esc($todayLabel) ?></span>
            </span>
        </div>
    </header>

    <?php if ($isPicView && $picUnitsWithoutBank !== []): ?>
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-warn-bg px-4 py-3 text-sm text-warn-ink" role="alert">
            <div class="flex items-center gap-2.5">
                <span class="ms-icon ms-icon-sm shrink-0" aria-hidden="true">warning</span>
                <span><strong>Nomor rekening belum diisi</strong> untuk <?= esc($picUnitsWithoutBank[0]['name']) ?><?= count($picUnitsWithoutBank) > 1 ? ' dan ' . (count($picUnitsWithoutBank) - 1) . ' unit lainnya' : '' ?>.</span>
            </div>
            <a href="<?= site_url('mpz/' . (int) $picUnitsWithoutBank[0]['id'] . '#rekening-pengembalian') ?>" class="inline-flex min-h-9 items-center gap-1 rounded-[10px] bg-amber-600 px-3.5 text-xs font-semibold text-white hover:bg-amber-700">
                <span>Isi Rekening</span>
            </a>
        </div>
    <?php endif; ?>

    <?php if (! empty($isbatReminder) && is_array($isbatReminder)): ?>
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-warn-bg px-4 py-3 text-sm text-warn-ink" role="status">
            <div class="flex items-center gap-2.5">
                <span class="ms-icon ms-icon-sm shrink-0" aria-hidden="true">calendar_month</span>
                <span>
                    <strong>Menjelang Sidang Isbat <?= esc($isbatReminder['label']) ?></strong> (<?= esc($isbatReminder['timing_label']) ?>).
                    Perkiraan MABIMS: <strong><?= esc(mpz_format_date($isbatReminder['expected_start'])) ?></strong> &mdash; konfirmasi tanggal resmi setelah pengumuman Kemenag RI.
                </span>
            </div>
            <a href="<?= site_url('master/akad?tab=hijri') ?>" class="inline-flex min-h-9 items-center gap-1 rounded-[10px] bg-amber-600 px-3.5 text-xs font-semibold text-white hover:bg-amber-700">
                <span>Konfirmasi Tanggal</span>
            </a>
        </div>
    <?php endif; ?>

    <!-- Filter Bar -->
    <form method="get" action="<?= site_url('beranda') ?>" class="rounded-2xl border border-cool-gray bg-white p-3 sm:px-4">
        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 <?= $isPicView ? 'lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1fr)_minmax(0,1.4fr)_auto]' : 'lg:grid-cols-[minmax(0,0.75fr)_minmax(0,0.95fr)_minmax(0,0.95fr)_minmax(0,1.35fr)_auto]' ?> items-center">
            <div>
                <label for="df_year" class="sr-only">Tahun</label>
                <select id="df_year" name="year" class="<?= $selectTw ?>">
                    <option value="">Semua Tahun</option>
                    <?php foreach ($years as $y): ?>
                        <option value="<?= (int) $y ?>" <?= $filters['year'] === (string) $y ? 'selected' : '' ?>>Tahun <?= (int) $y ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="df_service" class="sr-only">Layanan</label>
                <select id="df_service" name="service" class="<?= $selectTw ?>">
                    <option value="">Data Keseluruhan</option>
                    <?php foreach ($filterServicesList as $code => $label): ?>
                        <option value="<?= esc($code) ?>" <?= $filters['service'] === $code ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (! $isPicView): ?>
                <div>
                    <label for="df_cat" class="sr-only">Kategori</label>
                    <select id="df_cat" name="category_id" class="<?= $selectTw ?>">
                        <option value="">Semua Kategori</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $filters['category_id'] === (string) $cat['id'] ? 'selected' : '' ?>><?= esc($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="grid grid-cols-2 gap-1.5" aria-label="Rentang tanggal">
                <input type="date" name="from" value="<?= esc($filters['from']) ?>" class="<?= $dateTw ?>" aria-label="Dari tanggal" title="Dari tanggal">
                <input type="date" name="until" value="<?= esc($filters['until']) ?>" class="<?= $dateTw ?>" aria-label="Sampai tanggal" title="Sampai tanggal">
            </div>
            <div class="flex items-center justify-end gap-1.5">
                <a href="<?= site_url('beranda') ?>" class="inline-flex h-10 w-10 items-center justify-center rounded-[10px] border border-slate-200 bg-slate-50 text-slate-600 transition-colors hover:bg-slate-200 hover:text-midnight <?= $hasFilter ? '' : 'opacity-65' ?>" title="Reset filter" aria-label="Reset filter">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">close</span>
                </a>
                <button type="submit" class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-royal-blue text-white transition-colors hover:bg-royal-blue-hover" title="Terapkan & muat ulang" aria-label="Terapkan filter dan muat ulang">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">refresh</span>
                </button>
            </div>
        </div>
        <?php if (! $isPicView && (! $isKoordView && $regionsFlt !== [] || $channelsFlt !== [])): ?>
            <div class="mt-2.5 grid grid-cols-1 gap-2.5 border-t border-cool-gray/60 pt-2.5 sm:grid-cols-2 lg:max-w-lg">
                <?php if (! $isKoordView && $regionsFlt !== []): ?>
                    <div>
                        <label for="df_region" class="sr-only">Regional</label>
                        <select id="df_region" name="region_id" class="<?= $selectTw ?>">
                            <option value="">Semua Regional</option>
                            <?php foreach ($regionsFlt as $rg): ?>
                                <option value="<?= (int) $rg['id'] ?>" <?= $filters['region_id'] === (string) $rg['id'] ? 'selected' : '' ?>>Regional: <?= esc($rg['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <?php if ($channelsFlt !== []): ?>
                    <div>
                        <label for="df_channel" class="sr-only">Kanal</label>
                        <select id="df_channel" name="channel_id" class="<?= $selectTw ?>">
                            <option value="">Semua Kanal</option>
                            <?php foreach ($channelsFlt as $ch): ?>
                                <option value="<?= (int) $ch['id'] ?>" <?= $filters['channel_id'] === (string) $ch['id'] ? 'selected' : '' ?>>Kanal: <?= esc($ch['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </form>

    <!-- Asymmetric Executive KPI Row -->
    <section class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1.42fr)_minmax(0,1fr)_minmax(0,1fr)]" aria-label="Ringkasan penghimpunan">
        <!-- Card 1: Brand Deep Navy -> Royal Blue Hero -->
        <article class="relative flex flex-col justify-between overflow-hidden rounded-2xl bg-gradient-to-br from-[#0f1b35] via-[#1e3a8a] to-[#2563eb] p-5 text-white shadow-card sm:p-6">
            <span class="pointer-events-none absolute -right-6 bottom-5 text-white/[0.07] select-none" aria-hidden="true">
                <span class="ms-icon" style="font-size: 9.5rem;">account_balance_wallet</span>
            </span>

            <div class="relative">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[0.72rem] font-bold uppercase tracking-widest text-blue-200">Total Penghimpunan</span>
                    <?php if ((int) $a['pending_verify'] > 0): ?>
                        <span class="inline-flex items-center gap-1 rounded-full bg-white/15 px-2.5 py-0.5 text-[0.7rem] font-medium text-blue-50">
                            <span class="ms-icon" style="font-size:0.88rem;" aria-hidden="true">schedule</span>
                            <span><?= (int) $a['pending_verify'] ?> setoran menunggu verifikasi</span>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="mt-2 font-mono text-3xl font-bold tracking-tight tabular-nums sm:text-[2.25rem]">
                    <?= $fmtRp((int) $a['total_himpun']) ?>
                </div>
                <p class="mt-1 text-[0.72rem] text-blue-200/90">
                    <?= (int) $a['approved_count'] ?> transaksi telah disetujui<?= $filters['year'] !== '' ? ' pada tahun ' . esc($filters['year']) : '' ?>
                </p>
            </div>

            <div class="relative my-4 border-t border-white/15"></div>

            <?php if ($isPicView): ?>
                <div class="relative grid grid-cols-2 gap-4">
                    <div>
                        <div class="text-[0.7rem] font-medium text-blue-200">Setoran Disetujui</div>
                        <div class="mt-0.5 text-lg font-bold tabular-nums"><?= (int) $a['approved_count'] ?> Transaksi</div>
                    </div>
                    <div class="text-right">
                        <div class="text-[0.7rem] font-medium text-blue-200">Rekening Tersimpan</div>
                        <div class="mt-0.5 text-lg font-bold tabular-nums"><?= $picTotalBanks ?> Rekening</div>
                    </div>
                </div>
            <?php else: ?>
                <div class="relative grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <div class="text-[0.7rem] font-medium text-blue-200">Partisipan Aktif</div>
                        <div class="mt-0.5 text-xl font-bold tabular-nums"><?= (int) $a['participants_count'] ?> MPZ</div>
                        <div class="mt-0.5 text-[0.72rem] leading-snug text-blue-100/85">
                            <?= $a['participants_detail'] !== []
                                ? esc('(' . implode(', ', array_slice($a['participants_detail'], 0, 5)) . ')')
                                : esc('(' . $unitsActive . ' MPZ aktif terdaftar)') ?>
                        </div>
                    </div>
                    <div class="sm:text-right">
                        <div class="text-[0.7rem] font-medium text-blue-200">Penghimpunan Tertinggi</div>
                        <?php if (! empty($a['top_unit'])): ?>
                            <div class="mt-0.5 truncate text-sm font-bold text-white" title="<?= esc($a['top_unit']['name']) ?>"><?= esc($a['top_unit']['name']) ?></div>
                            <div class="mt-0.5 font-mono text-xs font-semibold tabular-nums text-blue-200"><?= $fmtRp((int) $a['top_unit']['amount']) ?></div>
                        <?php else: ?>
                            <div class="mt-0.5 text-xs text-blue-200/85">Belum ada setoran terverifikasi</div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="relative my-4 border-t border-white/15"></div>

            <div class="relative grid grid-cols-2 gap-4">
                <div>
                    <div class="text-[0.7rem] font-medium text-blue-200">Kambing/Domba (Melalui LAZ)</div>
                    <div class="mt-0.5 text-xl font-bold tabular-nums"><?= number_format((int) $a['qurban_kambing'], 0, ',', '.') ?> Ekor</div>
                </div>
                <div class="text-right">
                    <div class="text-[0.7rem] font-medium text-blue-200">Sapi (Melalui LAZ)</div>
                    <div class="mt-0.5 text-xl font-bold tabular-nums"><?= number_format((int) $a['qurban_sapi'], 0, ',', '.') ?> Ekor</div>
                </div>
            </div>
        </article>

        <!-- Card 2: Total & Persentase Dana Dikelola LAZ -->
        <article class="flex flex-col rounded-2xl border border-cool-gray bg-white p-5">
            <div class="flex items-start justify-between gap-2">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-soft-blue text-royal-blue" aria-hidden="true">
                    <span class="ms-icon">account_balance</span>
                </span>
                <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-[0.7rem] font-bold text-royal-blue">
                    <?= (int) $a['total_himpun'] > 0 ? number_format(((int) $a['total_laz'] / (int) $a['total_himpun']) * 100, 1, ',', '.') : '0,0' ?>% dari H
                </span>
            </div>
            <div class="mt-4">
                <h2 class="text-[0.7rem] font-bold uppercase tracking-wider text-slate-600">Total &amp; Persentase Dana Dikelola LAZ</h2>
                <div class="mt-1.5 font-mono text-2xl font-bold tracking-tight tabular-nums text-midnight">
                    <?= $fmtRp((int) $a['total_laz']) ?>
                </div>
            </div>

            <!-- Stacked Mini Proportion Bar -->
            <div class="mt-3.5 flex h-2 w-full overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                <?php foreach ($a['service_laz'] as $slIdx => $sl): ?>
                    <?php if ((float) $sl['pct'] > 0): ?>
                        <?php $barCls = $svcColorFor((string) $sl['code'], $slIdx)['bar']; ?>
                        <div class="h-full <?= $barCls ?>" style="width: <?= max(2, min(100, (float) $sl['pct'])) ?>%;"></div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <div class="mt-4 flex-1 space-y-2.5 text-xs">
                <?php foreach ($a['service_laz'] as $slIdx => $sl): ?>
                    <?php $dotCls = $svcColorFor((string) $sl['code'], $slIdx)['dot']; ?>
                    <div class="flex items-center justify-between gap-2">
                        <span class="flex min-w-0 items-center gap-2 text-slate-600">
                            <span class="h-2 w-2 shrink-0 rounded-full <?= $dotCls ?>" aria-hidden="true"></span>
                            <span class="truncate"><?= esc($sl['label']) ?></span>
                        </span>
                        <span class="shrink-0 font-mono tabular-nums">
                            <strong class="font-bold text-midnight"><?= $fmtPct((float) $sl['pct']) ?></strong>
                            <span class="text-slate-500">(<?= number_format((int) $sl['amount'], 0, ',', '.') ?>)</span>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if (! empty($a['has_est_pending'])): ?>
                <p class="mt-3 border-t border-cool-gray/70 pt-2.5 text-[0.68rem] text-slate-500">Termasuk estimasi default PRD untuk setoran menunggu pengembalian.</p>
            <?php endif; ?>
        </article>

        <!-- Card 3: Dana Dikembalikan -->
        <article class="flex flex-col rounded-2xl border border-cool-gray bg-white p-5">
            <div class="flex items-start justify-between gap-2">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-warn-bg text-warn-ink" aria-hidden="true">
                    <span class="ms-icon">replay</span>
                </span>
                <span class="inline-flex min-w-11 items-center justify-center rounded-full bg-ok-bg px-2.5 py-0.5 text-xs font-bold tabular-nums text-ok-ink">
                    <?= (int) $a['refund_pct'] ?>%
                </span>
            </div>
            <div class="mt-4">
                <h2 class="text-[0.7rem] font-bold uppercase tracking-wider text-slate-600">
                    <?= $isPicView ? 'Dana Kembali ke MPZ' : 'Dana Dikembalikan' ?>
                </h2>
                <div class="mt-1.5 font-mono text-2xl font-bold tracking-tight tabular-nums text-midnight">
                    <?= $fmtRp((int) $a['total_return']) ?>
                </div>
            </div>
            <div class="mt-4">
                <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                    <div class="h-full rounded-full bg-gradient-to-r from-[#0f766e] to-[#2563eb] transition-all" style="width: <?= max(0, min(100, (int) $a['refund_pct'])) ?>%;"></div>
                </div>
                <div class="mt-3.5 grid grid-cols-2 gap-3 rounded-xl bg-cloud-white p-3 text-xs">
                    <div>
                        <div class="font-semibold text-ok-ink">Sudah</div>
                        <div class="mt-0.5 font-mono font-bold tabular-nums text-midnight"><?= $fmtRp((int) $a['refund_done']) ?></div>
                    </div>
                    <div class="border-l border-cool-gray pl-3">
                        <div class="font-semibold text-warn-ink">Belum</div>
                        <div class="mt-0.5 font-mono font-bold tabular-nums text-midnight"><?= $fmtRp((int) $a['refund_pending']) ?></div>
                    </div>
                </div>
            </div>
            <?php if (! $isPicView && in_array('refunds.read', $perms, true) && (int) $a['refund_pending'] > 0): ?>
                <div class="mt-auto pt-3 text-right">
                    <a href="<?= site_url('pengembalian-dana') ?>" class="text-xs font-semibold text-royal-blue hover:underline">Buka Antrean Pengembalian</a>
                </div>
            <?php endif; ?>
        </article>
    </section>

    <!-- Primary Charts Row: Trend (8 cols) + Service Donut (4 cols) -->
    <section class="grid grid-cols-1 gap-4 xl:grid-cols-12" aria-label="Grafik analitik penghimpunan">
        <article class="flex flex-col rounded-2xl border border-cool-gray bg-white p-5 xl:col-span-8">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-2">
                <div>
                    <h2 class="text-base font-bold text-midnight">Trend Penghimpunan Harian</h2>
                    <p class="text-[0.72rem] text-slate-500">Pilih area grafik untuk zoom, atau gunakan menu di kanan atas untuk unduh PNG/SVG/CSV.</p>
                </div>
                <div class="inline-flex rounded-lg bg-slate-100 p-0.5" role="group" aria-label="Periode grafik trend">
                    <button type="button" data-trend-mode="daily" aria-pressed="true" class="cursor-pointer rounded-md bg-white px-3 py-1 text-xs font-semibold text-royal-blue shadow-sm transition-colors">Harian</button>
                    <button type="button" data-trend-mode="monthly" aria-pressed="false" class="cursor-pointer rounded-md px-3 py-1 text-xs font-semibold text-slate-600 transition-colors hover:text-midnight">Bulanan</button>
                </div>
            </div>

            <?php if (empty($a['daily_trend'])): ?>
                <div class="flex min-h-[18.75rem] flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-cool-gray bg-cloud-white px-4 py-8 text-center">
                    <span class="ms-icon ms-icon-lg text-slate-400" aria-hidden="true">show_chart</span>
                    <p class="mt-2 text-sm font-semibold text-midnight">Belum ada data penghimpunan terverifikasi</p>
                    <p class="mt-0.5 text-xs text-slate-500">Setoran yang sudah disetujui di Verifikasi Setoran akan langsung tampil pada grafik ini.</p>
                </div>
            <?php else: ?>
                <div id="dash-trend-chart" class="mt-1 min-h-[300px] w-full" data-series="<?= esc(json_encode($a['daily_trend'], JSON_INVALID_UTF8_SUBSTITUTE), 'attr') ?>" data-monthly="<?= esc(json_encode($a['monthly_trend'], JSON_INVALID_UTF8_SUBSTITUTE), 'attr') ?>"></div>
            <?php endif; ?>
        </article>

        <article class="flex flex-col rounded-2xl border border-cool-gray bg-white p-5 xl:col-span-4">
            <div class="pb-1">
                <h2 class="text-base font-bold text-midnight">Komposisi Layanan</h2>
                <p class="text-[0.72rem] text-slate-500">Proporsi total penghimpunan per jenis layanan.</p>
            </div>

            <?php if ((int) $a['total_himpun'] <= 0): ?>
                <div class="flex min-h-[16rem] flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-cool-gray bg-cloud-white px-4 py-8 text-center">
                    <span class="ms-icon ms-icon-lg text-slate-400" aria-hidden="true">donut_large</span>
                    <p class="mt-2 text-sm font-semibold text-midnight">Belum ada komposisi layanan</p>
                    <p class="mt-0.5 text-xs text-slate-500">Proporsi ZISWAF, Ramadan, dan Qurban akan muncul otomatis.</p>
                </div>
            <?php else: ?>
                <div id="dash-service-donut" class="mt-1 min-h-[230px] w-full" data-series="<?= esc(json_encode($a['service_totals'], JSON_INVALID_UTF8_SUBSTITUTE), 'attr') ?>"></div>
                <ul class="mt-3 space-y-2 border-t border-cool-gray/70 pt-3 text-xs">
                    <?php foreach ($a['service_totals'] as $stIdx => $st): ?>
                        <?php $dotCls = $svcColorFor((string) $st['code'], $stIdx)['dot']; ?>
                        <li class="flex items-center justify-between gap-2">
                            <span class="flex min-w-0 items-center gap-2 font-medium text-slate-700">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full <?= $dotCls ?>" aria-hidden="true"></span>
                                <span class="truncate"><?= esc($st['label']) ?></span>
                            </span>
                            <span class="shrink-0 font-mono tabular-nums text-midnight">
                                <strong><?= $fmtPct((float) $st['pct']) ?></strong>
                                <span class="text-slate-500">· <?= $fmtRp((int) $st['amount']) ?></span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>
    </section>

    <!-- Secondary Charts Row -->
    <section class="grid grid-cols-1 gap-4 xl:grid-cols-2" aria-label="Peringkat dan sebaran penghimpunan">
        <article class="flex flex-col rounded-2xl border border-cool-gray bg-white p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-2">
                <div>
                    <h2 class="text-base font-bold text-midnight"><?= $isPicView ? 'Rincian per Jenis Akad' : 'Top 3 Penghimpunan' ?></h2>
                    <p class="text-[0.72rem] text-slate-500">
                        <?= $isPicView
                            ? 'Akumulasi penghimpunan unit Anda berdasarkan jenis akad.'
                            : 'Klik batang grafik untuk langsung membuka profil unit MPZ.' ?>
                    </p>
                </div>
                <?php if ($isPicView && in_array('collections.read', $perms, true)): ?>
                    <a href="<?= site_url('penghimpunan/riwayat') ?>" class="text-xs font-semibold text-royal-blue hover:underline">Lihat Riwayat</a>
                <?php endif; ?>
            </div>

            <?php if ($isPicView): ?>
                <?php if (empty($a['akad_breakdown'])): ?>
                    <div class="flex min-h-[13rem] flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-cool-gray bg-cloud-white px-4 py-8 text-center">
                        <span class="ms-icon ms-icon-lg text-slate-400" aria-hidden="true">bar_chart</span>
                        <p class="mt-2 text-sm font-semibold text-midnight">Belum ada rincian akad</p>
                        <p class="mt-0.5 text-xs text-slate-500">Mulai catat setoran pertama lewat tombol Input ZISWAF.</p>
                    </div>
                <?php else: ?>
                    <div id="dash-akad-chart" class="min-h-[220px] w-full" data-series="<?= esc(json_encode($a['akad_breakdown'], JSON_INVALID_UTF8_SUBSTITUTE), 'attr') ?>"></div>
                    <ul class="sr-only">
                        <?php foreach ($a['akad_breakdown'] as $ab): ?>
                            <li><?= esc($ab['label']) ?>: <?= $fmtRp((int) $ab['amount']) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php else: ?>
                <?php if (empty($a['top_units'])): ?>
                    <div class="flex min-h-[13rem] flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-cool-gray bg-cloud-white px-4 py-8 text-center">
                        <span class="ms-icon ms-icon-lg text-slate-400" aria-hidden="true">leaderboard</span>
                        <p class="mt-2 text-sm font-semibold text-midnight">Belum ada peringkat penghimpunan</p>
                        <p class="mt-0.5 text-xs text-slate-500">Unit MPZ tertinggi tampil otomatis setelah setoran diverifikasi.</p>
                    </div>
                <?php else: ?>
                    <div id="dash-top-units-chart" class="min-h-[220px] w-full" data-series="<?= esc(json_encode($topUnitsPayload, JSON_INVALID_UTF8_SUBSTITUTE), 'attr') ?>"></div>
                    <div class="mt-2 flex flex-wrap gap-2 border-t border-cool-gray/70 pt-3">
                        <?php foreach ($a['top_units'] as $idx => $tu): ?>
                            <a href="<?= site_url('mpz/' . (int) $tu['unit_id']) ?>" class="inline-flex items-center gap-1.5 rounded-lg border border-cool-gray bg-cloud-white px-2.5 py-1 text-xs font-medium text-midnight hover:border-royal-blue/40 hover:bg-soft-blue">
                                <span class="font-mono text-[0.7rem] font-bold text-royal-blue">#<?= $idx + 1 ?></span>
                                <span class="max-w-[12rem] truncate"><?= esc($tu['name']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </article>

        <?php if ($isPicView): ?>
            <article class="flex flex-col rounded-2xl border border-cool-gray bg-white p-5">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-3">
                    <div>
                        <h2 class="text-base font-bold text-midnight">Setoran Terbaru Unit Anda</h2>
                        <p class="text-[0.72rem] text-slate-500">5 pengajuan terakhir beserta status verifikasi dan pengembalian.</p>
                    </div>
                    <?php if (in_array('collections.read', $perms, true)): ?>
                        <a href="<?= site_url('penghimpunan/riwayat') ?>" class="text-xs font-semibold text-royal-blue hover:underline">Semua Setoran</a>
                    <?php endif; ?>
                </div>

                <?php if (empty($a['recent_deposits'])): ?>
                    <div class="flex min-h-[13rem] flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-cool-gray bg-cloud-white px-4 py-8 text-center">
                        <span class="ms-icon ms-icon-lg text-slate-400" aria-hidden="true">receipt_long</span>
                        <p class="mt-2 text-sm font-semibold text-midnight">Belum ada setoran tercatat</p>
                        <p class="mt-0.5 text-xs text-slate-500">Klik tombol Input ZISWAF untuk mengirim setoran pertama.</p>
                    </div>
                <?php else: ?>
                    <div class="divide-y divide-cool-gray/80">
                        <?php foreach ($a['recent_deposits'] as $rd): ?>
                            <a href="<?= site_url('penghimpunan/' . (int) $rd['id']) ?>" class="flex items-center justify-between gap-3 py-2.5 transition-colors hover:bg-row-hover rounded-lg px-2 -mx-2">
                                <div class="min-w-0">
                                    <div class="text-sm font-semibold text-midnight"><?= esc(Policy::serviceLabel((string) $rd['service_code'])) ?></div>
                                    <div class="text-xs text-slate-500"><?= esc(mpz_format_date($rd['deposit_date'])) ?></div>
                                </div>
                                <div class="text-right shrink-0 space-y-1">
                                    <div class="font-mono text-sm font-bold tabular-nums text-midnight"><?= $fmtRp((int) $rd['amount_rp']) ?></div>
                                    <div><?= mpz_deposit_status((string) $rd['status']) ?></div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </article>
        <?php else: ?>
            <article class="flex flex-col rounded-2xl border border-cool-gray bg-white p-5">
                <div class="pb-2">
                    <h2 class="text-base font-bold text-midnight">Sebaran Penghimpunan per Kategori</h2>
                    <p class="text-[0.72rem] text-slate-500">Perbandingan total dana masuk berdasarkan kategori mitra MPZ.</p>
                </div>

                <?php if (empty($a['category_totals'])): ?>
                    <div class="flex min-h-[13rem] flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-cool-gray bg-cloud-white px-4 py-8 text-center">
                        <span class="ms-icon ms-icon-lg text-slate-400" aria-hidden="true">category</span>
                        <p class="mt-2 text-sm font-semibold text-midnight">Belum ada sebaran kategori</p>
                        <p class="mt-0.5 text-xs text-slate-500">Distribusi Sekolah, Yayasan, Masjid, dan Komunitas akan muncul otomatis.</p>
                    </div>
                <?php else: ?>
                    <div id="dash-category-chart" class="min-h-[220px] w-full" data-series="<?= esc(json_encode($a['category_totals'], JSON_INVALID_UTF8_SUBSTITUTE), 'attr') ?>"></div>
                <?php endif; ?>
            </article>
        <?php endif; ?>
    </section>

    <?php if (! $isPicView && is_array($mpzSegments ?? null)): ?>
        <?php
        $segTotal = (int) ($mpzSegments['total'] ?? 0);
        $segItems = $mpzSegments['items'] ?? [];
        $segJson  = esc(json_encode($segItems, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE), 'attr');
        $segCardStyles = [
            'loyal'    => 'border-emerald-200 bg-emerald-50/80 text-emerald-950',
            'momentum' => 'border-amber-200 bg-amber-50/80 text-amber-950',
            'prospek'  => 'border-rose-200 bg-rose-50/80 text-rose-950',
        ];
        $segDotStyles = [
            'loyal'    => 'bg-emerald-500',
            'momentum' => 'bg-amber-500',
            'prospek'  => 'bg-rose-500',
        ];
        ?>
        <section class="rounded-2xl border border-cool-gray bg-white p-5 sm:p-6" aria-labelledby="mpz-segment-heading">
            <div class="flex flex-col gap-2 border-b border-cool-gray/80 pb-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 id="mpz-segment-heading" class="text-base font-bold text-midnight sm:text-lg">Kategori Keaktifan MPZ</h2>
                    <p class="mt-0.5 text-xs text-slate-600">Segmentasi otomatis seluruh unit MPZ aktif (internal &amp; eksternal) berdasarkan riwayat penghimpunan.</p>
                </div>
                <a href="<?= site_url('mpz') ?>" class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-[10px] border border-cool-gray bg-cloud-white px-3 text-xs font-semibold text-midnight hover:border-royal-blue/40 hover:bg-soft-blue">
                    <span>Total MPZ Aktif:</span>
                    <strong class="font-mono text-sm tabular-nums text-royal-blue"><?= number_format($segTotal, 0, ',', '.') ?> unit</strong>
                </a>
            </div>

            <?php if ($segTotal === 0): ?>
                <div class="mt-4 rounded-xl border border-dashed border-cool-gray bg-cloud-white px-4 py-8 text-center text-sm text-slate-600">
                    Belum ada unit MPZ aktif dalam cakupan ini.
                </div>
            <?php else: ?>
                <div class="mt-5 grid grid-cols-1 items-center gap-5 lg:grid-cols-12">
                    <div class="lg:col-span-4">
                        <div id="dash-segment-bar" class="min-h-[255px] w-full" data-series="<?= $segJson ?>" data-total="<?= $segTotal ?>"></div>
                    </div>
                    <div class="lg:col-span-4">
                        <div id="dash-segment-donut" class="min-h-[255px] w-full" data-series="<?= $segJson ?>" data-total="<?= $segTotal ?>"></div>
                    </div>
                    <div class="space-y-2.5 lg:col-span-4">
                        <?php foreach ($segItems as $seg): ?>
                            <?php
                            $sKey  = (string) $seg['key'];
                            $cardS = $segCardStyles[$sKey] ?? 'border-cool-gray bg-cloud-white text-midnight';
                            $dotS  = $segDotStyles[$sKey] ?? 'bg-royal-blue';
                            ?>
                            <div class="rounded-xl border p-3.5 <?= $cardS ?>">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="flex items-center gap-2 text-sm font-bold">
                                        <span class="h-2.5 w-2.5 rounded-full <?= $dotS ?>" aria-hidden="true"></span>
                                        <span><?= esc($seg['label']) ?></span>
                                    </span>
                                    <span class="font-mono text-sm font-bold tabular-nums">
                                        <?= number_format((int) $seg['count'], 0, ',', '.') ?>
                                        <span class="text-xs font-semibold opacity-75">(<?= number_format((float) $seg['pct'], 1, ',', '.') ?>%)</span>
                                    </span>
                                </div>
                                <p class="mt-1 text-xs leading-snug opacity-85"><?= esc($seg['desc']) ?></p>
                            </div>
                        <?php endforeach; ?>
                        <p class="px-1 text-[0.7rem] text-slate-500">
                            Dihitung dari seluruh layanan pada periode <?= $filters['year'] !== '' ? 'tahun ' . esc($filters['year']) : 'yang dipilih' ?>.
                        </p>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- Role-specific operational section -->
    <?php if ($isKoordView): ?>
        <section class="grid grid-cols-1 gap-3 sm:grid-cols-3" aria-label="Ringkasan regional binaan">
            <article class="rounded-2xl border border-cool-gray bg-white p-4">
                <div class="text-xs font-semibold text-slate-600">MPZ Binaan</div>
                <div class="mt-1 text-2xl font-bold tabular-nums text-midnight"><?= number_format($unitsTotal, 0, ',', '.') ?></div>
                <div class="mt-0.5 text-xs text-slate-600">MPZ di bawah koordinasi Anda</div>
            </article>
            <article class="rounded-2xl border border-cool-gray bg-white p-4">
                <div class="text-xs font-semibold text-slate-600">MPZ Aktif</div>
                <div class="mt-1 text-2xl font-bold tabular-nums text-midnight"><?= number_format($unitsActive, 0, ',', '.') ?></div>
                <div class="mt-0.5 text-xs text-slate-600">Unit berstatus aktif</div>
            </article>
            <article class="rounded-2xl border border-cool-gray bg-white p-4">
                <div class="text-xs font-semibold text-slate-600">Provinsi</div>
                <div class="mt-1 text-2xl font-bold tabular-nums text-midnight"><?= (int) ($coordinatorProvinceCount ?? 0) ?></div>
                <div class="mt-0.5 text-xs text-slate-600">Sebaran provinsi binaan</div>
            </article>
        </section>

        <section class="section-block" aria-labelledby="koord-units-heading">
            <div class="section-head">
                <div class="section-head-title">
                    <span class="ms-icon" aria-hidden="true">account_balance</span>
                    <h2 id="koord-units-heading">Daftar MPZ di Bawah Koordinasi Anda (<?= count($assignedUnits) ?>)</h2>
                </div>
                <?php if (in_array('mpz.read', $perms, true)): ?>
                    <a class="btn btn-tonal btn-sm" href="<?= site_url('mpz') ?>">Lihat Semua Binaan</a>
                <?php endif; ?>
            </div>

            <?php if (empty($assignedUnits)): ?>
                <section class="empty-state">
                    <div class="empty-state-icon" aria-hidden="true"><span class="ms-icon ms-icon-lg">workspaces</span></div>
                    <h2>Belum ada MPZ binaan yang ditugaskan</h2>
                    <p>Hubungi Superadmin untuk memilih unit MPZ binaan di bawah koordinasi Anda.</p>
                </section>
            <?php else: ?>
                <div class="pic-unit-grid">
                    <?php foreach ($assignedUnits as $u): ?>
                        <article class="surface-box pic-unit-card mb-0">
                            <div class="pic-unit-card-head">
                                <div>
                                    <h3><a href="<?= site_url('mpz/' . $u['id']) ?>"><?= esc($u['name']) ?></a></h3>
                                    <p class="text-sm text-muted"><?= esc($u['category_name']) ?> · <?= esc(mpz_affiliation_label($u['affiliation_type'] ?? null, $u['internal_type'] ?? null)) ?></p>
                                </div>
                                <div class="pic-unit-badges"><?= mpz_badge_html($u['partnership_status']) ?></div>
                            </div>
                            <dl class="mpz-spec pic-unit-spec">
                                <div>
                                    <dt>Lokasi</dt>
                                    <dd><?= esc(trim(($u['city'] ?? '') . (! empty($u['province']) ? ', ' . $u['province'] : ''), ', ') ?: '-') ?></dd>
                                </div>
                                <div>
                                    <dt>Wilayah</dt>
                                    <dd><?= esc($u['region_name'] ?: '-') ?></dd>
                                </div>
                            </dl>
                            <div class="actions-row mt-2">
                                <a class="btn btn-primary btn-sm" href="<?= site_url('mpz/' . $u['id']) ?>">
                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">visibility</span>
                                    <span>Lihat Profil</span>
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php elseif ($isPicView): ?>
        <?php if (! empty($assignedUnits)): ?>
            <section class="section-block" aria-labelledby="pic-units-heading">
                <div class="section-head">
                    <div class="section-head-title">
                        <span class="ms-icon" aria-hidden="true">account_balance</span>
                        <h2 id="pic-units-heading">Unit MPZ Anda (<?= count($assignedUnits) ?>)</h2>
                    </div>
                    <a class="btn btn-tonal btn-sm" href="<?= site_url('mpz') ?>">Daftar Unit</a>
                </div>
                <div class="pic-unit-grid">
                    <?php foreach ($assignedUnits as $u): ?>
                        <article class="surface-box pic-unit-card mb-0">
                            <div class="pic-unit-card-head">
                                <div>
                                    <h3><a href="<?= site_url('mpz/' . $u['id']) ?>"><?= esc($u['name']) ?></a></h3>
                                    <p class="text-sm text-muted"><?= esc($u['category_name']) ?> · <?= esc(mpz_entity_group_label($u['entity_group'])) ?></p>
                                </div>
                                <div class="pic-unit-badges"><?= mpz_badge_html($u['partnership_status']) ?></div>
                            </div>
                            <dl class="mpz-spec pic-unit-spec">
                                <div>
                                    <dt>Kontak PIC</dt>
                                    <dd><?= esc($u['pic_name'] ?: '-') ?><?= ! empty($u['phone']) ? ' · ' . esc($u['phone']) : '' ?></dd>
                                </div>
                                <div>
                                    <dt>Rekening pengembalian</dt>
                                    <dd><strong><?= (int) ($u['verified_bank_count'] ?? 0) + (int) ($u['pending_bank_count'] ?? 0) ?></strong> rekening tersimpan</dd>
                                </div>
                            </dl>
                            <div class="actions-row mt-2">
                                <a class="btn btn-primary btn-sm" href="<?= site_url('mpz/' . $u['id']) ?>">
                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">visibility</span>
                                    <span>Lihat Profil MPZ</span>
                                </a>
                                <?php if (in_array('bank_accounts.manage', $perms, true)): ?>
                                    <a class="btn btn-secondary btn-sm" href="<?= site_url('mpz/' . $u['id'] . '#rekening-pengembalian') ?>">
                                        <span class="ms-icon ms-icon-sm" aria-hidden="true">account_balance_wallet</span>
                                        <span>Kelola Rekening</span>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    <?php else: ?>
        <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-label="Pintasan operasional">
            <a href="<?= site_url('mpz') ?>" class="flex items-center gap-3 rounded-2xl border border-cool-gray bg-white p-4 transition-colors hover:border-royal-blue/40 hover:bg-soft-blue/40">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-soft-blue text-royal-blue" aria-hidden="true"><span class="ms-icon ms-icon-sm">account_balance</span></span>
                <div class="min-w-0">
                    <div class="text-xs font-semibold text-slate-600">Unit MPZ Aktif</div>
                    <div class="text-lg font-bold tabular-nums text-midnight"><?= number_format($unitsActive, 0, ',', '.') ?> <span class="text-xs font-normal text-slate-500">/ <?= number_format($unitsTotal, 0, ',', '.') ?></span></div>
                </div>
            </a>
            <?php if ($missingBankReminder > 0 && in_array('mpz.read', $perms, true)): ?>
                <a href="<?= site_url('mpz?quick=no_bank') ?>" class="flex items-center gap-3 rounded-2xl border border-amber-300 bg-warn-bg/60 p-4 transition-colors hover:border-amber-400 hover:bg-warn-bg">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-200/80 text-warn-ink" aria-hidden="true"><span class="ms-icon ms-icon-sm">account_balance_wallet</span></span>
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-warn-ink">Belum Isi Rekening</div>
                        <div class="text-lg font-bold tabular-nums text-midnight"><?= $missingBankReminder ?> <span class="text-xs font-normal text-warn-ink/80">unit MPZ</span></div>
                    </div>
                </a>
            <?php endif; ?>
            <?php if (in_array('collections.verify', $perms, true)): ?>
                <a href="<?= site_url('penghimpunan/verifikasi') ?>" class="flex items-center gap-3 rounded-2xl border border-cool-gray bg-white p-4 transition-colors hover:border-royal-blue/40 hover:bg-soft-blue/40">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-warn-bg text-warn-ink" aria-hidden="true"><span class="ms-icon ms-icon-sm">fact_check</span></span>
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-slate-600">Antrean Verifikasi</div>
                        <div class="text-lg font-bold tabular-nums text-midnight"><?= (int) $a['pending_verify'] ?> <span class="text-xs font-normal text-slate-500">setoran</span></div>
                    </div>
                </a>
            <?php endif; ?>
            <?php if ($stats['onboarding_pending'] !== null): ?>
                <a href="<?= site_url('akses/onboarding') ?>" class="flex items-center gap-3 rounded-2xl border border-cool-gray bg-white p-4 transition-colors hover:border-royal-blue/40 hover:bg-soft-blue/40">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-info-bg text-info-ink" aria-hidden="true"><span class="ms-icon ms-icon-sm">how_to_reg</span></span>
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-slate-600">Antrean Onboarding</div>
                        <div class="text-lg font-bold tabular-nums text-midnight"><?= (int) $stats['onboarding_pending'] ?> <span class="text-xs font-normal text-slate-500">pengajuan</span></div>
                    </div>
                </a>
            <?php endif; ?>
            <?php if ($stats['units_without_account'] !== null): ?>
                <a href="<?= site_url('akses/pengguna?tab=mpz') ?>" class="flex items-center gap-3 rounded-2xl border border-cool-gray bg-white p-4 transition-colors hover:border-royal-blue/40 hover:bg-soft-blue/40">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-700" aria-hidden="true"><span class="ms-icon ms-icon-sm">person_add</span></span>
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-slate-600">Belum Punya Akun MPZ</div>
                        <div class="text-lg font-bold tabular-nums text-midnight"><?= (int) $stats['units_without_account'] ?> <span class="text-xs font-normal text-slate-500">unit</span></div>
                    </div>
                </a>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?php endif; ?>
<?= $this->endSection() ?>
