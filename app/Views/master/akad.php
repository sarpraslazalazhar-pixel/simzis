<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
use App\Libraries\CollectionPolicy as Policy;

$activeTab         = in_array($activeTab ?? 'akad', ['akad', 'qurban', 'hijri'], true) ? $activeTab : 'akad';
$serviceView       = (string) ($serviceView ?? 'all');
$serviceViewCounts = is_array($serviceViewCounts ?? null) ? $serviceViewCounts : ['all' => count($items)];
$selectedService   = is_array($selectedService ?? null) ? $selectedService : null;
$todayHijri        = is_array($todayHijri ?? null) ? $todayHijri : null;
$isbatReminder     = is_array($isbatReminder ?? null) ? $isbatReminder : null;
$isbatMonthLabels  = is_array($isbatMonthLabels ?? null) ? $isbatMonthLabels : [9 => 'Ramadan', 10 => 'Syawal', 12 => 'Dzulhijjah'];
$hijriOverrides    = is_array($hijriOverrides ?? null) ? $hijriOverrides : [];
$hijriYears        = is_array($hijriYears ?? null) ? $hijriYears : [];
$hijriMonthNames   = is_array($hijriMonthNames ?? null) ? $hijriMonthNames : [];
$services          = is_array($services ?? null) ? $services : [];
$qurbanList        = is_array($qurbanItems ?? null) ? $qurbanItems : [];
$editing           = is_array($editingCatalog ?? null) ? $editingCatalog : null;
$canReadServices   = ! empty($canReadServices);

$inputTw = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$groupBadge = static fn (string $g): string => match ($g) {
    'ZAKAT'       => 'bg-emerald-100 text-emerald-900',
    'INFAK'       => 'bg-blue-100 text-blue-900',
    'WAKAF'       => 'bg-violet-100 text-violet-900',
    'KEMANUSIAAN' => 'bg-rose-100 text-rose-900',
    default       => 'bg-amber-100 text-amber-900',
};
$scopeBadge = static fn (string $sc): string => match (strtoupper($sc)) {
    'RAMADAN' => 'bg-emerald-100 text-emerald-900',
    'QURBAN'  => 'bg-amber-100 text-amber-900',
    'ZISWAF'  => 'bg-blue-100 text-blue-900',
    default   => 'bg-violet-100 text-violet-900',
};
$serviceIcon = static fn (string $code): string => match (strtoupper($code)) {
    'ZISWAF'  => 'volunteer_activism',
    'RAMADAN' => 'bedtime',
    'QURBAN'  => 'pets',
    default   => 'layers',
};
$pctLabel = static fn (int $bps): string => number_format($bps / 100, ($bps % 100 === 0 ? 0 : (($bps % 10 === 0) ? 1 : 2)), ',', '.') . '%';
$pctInput = static fn (int $bps): string => rtrim(rtrim(number_format($bps / 100, 2, ',', ''), '0'), ',');
?>
<div class="mx-auto max-w-7xl space-y-5">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Data Akad</h1>
            <p class="mt-0.5 text-sm text-slate-600">Kelola jenis akad beserta persentase default LAZ, katalog resmi Qurban LAZ, dan kalender Hijriah.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($canReadServices): ?>
                <a href="<?= site_url('master/layanan') ?>" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">layers</span>
                    <span>Kelola Data Layanan</span>
                </a>
            <?php endif; ?>
            <?php if ($canManage): ?>
                <?php if ($activeTab === 'qurban'): ?>
                    <button type="button" data-dialog-open="add-qurban-dialog" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card hover:bg-royal-blue-hover">
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                        <span>Tambah Item Qurban</span>
                    </button>
                <?php elseif ($activeTab === 'hijri'): ?>
                    <button type="button" data-dialog-open="add-hijri-dialog" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card hover:bg-royal-blue-hover">
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                        <span>Koreksi Sidang Isbat</span>
                    </button>
                <?php else: ?>
                    <button type="button" data-dialog-open="add-akad-dialog" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card hover:bg-royal-blue-hover">
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                        <span>Tambah Akad</span>
                    </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </header>

    <div class="overflow-x-auto pb-1">
        <nav class="inline-flex min-w-max items-center gap-1 rounded-xl bg-slate-200/70 p-1" aria-label="Tab Layanan, Akad, Katalog Qurban, dan Kalender Hijriah">
            <?php
            $navTabs = [
                ['label' => 'Semua Akad', 'icon' => 'account_tree', 'href' => site_url('master/akad'), 'active' => $activeTab === 'akad' && $serviceView === 'all', 'count' => (int) ($serviceViewCounts['all'] ?? count($items))],
            ];
            foreach ($services as $svc) {
                $sCode = strtoupper((string) ($svc['code'] ?? ''));
                $sLow  = strtolower($sCode);
                if ($sCode === '') {
                    continue;
                }
                $navTabs[] = [
                    'label'  => (string) ($svc['name'] ?? $sCode),
                    'icon'   => $serviceIcon($sCode),
                    'href'   => site_url('master/akad?layanan=' . urlencode($sLow)),
                    'active' => $activeTab === 'akad' && $serviceView === $sLow,
                    'count'  => (int) ($serviceViewCounts[$sLow] ?? 0),
                ];
            }
            $navTabs[] = ['label' => 'Katalog Qurban', 'icon' => 'inventory_2', 'href' => site_url('master/akad?tab=qurban'), 'active' => $activeTab === 'qurban', 'count' => count($qurbanList)];
            $navTabs[] = ['label' => 'Kalender Hijriah', 'icon' => 'calendar_month', 'href' => site_url('master/akad?tab=hijri'), 'active' => $activeTab === 'hijri', 'count' => count($hijriOverrides)];
            ?>
            <?php foreach ($navTabs as $nt): ?>
                <a
                    href="<?= esc($nt['href']) ?>"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors <?= $nt['active'] ? 'bg-white text-royal-blue shadow-card' : 'text-slate-700 hover:bg-white/60 hover:text-midnight' ?>"
                    <?= $nt['active'] ? 'aria-current="page"' : '' ?>
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= esc($nt['icon']) ?></span>
                    <span><?= esc($nt['label']) ?></span>
                    <span class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[0.68rem] font-bold tabular-nums <?= $nt['active'] ? 'bg-soft-blue text-royal-blue' : 'bg-white/80 text-slate-700' ?>"><?= $nt['count'] ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>

    <?php if ($isbatReminder !== null && ($activeTab === 'akad' || $activeTab === 'hijri')): ?>
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-warn-bg px-4 py-3 text-sm text-warn-ink" role="status">
            <div class="flex items-center gap-2.5">
                <span class="ms-icon ms-icon-sm shrink-0" aria-hidden="true">calendar_month</span>
                <span>
                    <strong>Menjelang Sidang Isbat <?= esc($isbatReminder['label']) ?></strong> (<?= esc($isbatReminder['timing_label']) ?>).
                    Perkiraan MABIMS: <strong><?= esc(mpz_format_date($isbatReminder['expected_start'])) ?></strong> &mdash; konfirmasi tanggal resmi Kemenag RI.
                </span>
            </div>
            <?php if ($canManage): ?>
                <?php if ($activeTab === 'hijri'): ?>
                    <button type="button" data-dialog-open="add-hijri-dialog" class="inline-flex min-h-9 cursor-pointer items-center gap-1 rounded-[10px] border-0 bg-amber-600 px-3.5 text-xs font-semibold text-white hover:bg-amber-700">
                        <span>Konfirmasi Tanggal</span>
                    </button>
                <?php else: ?>
                    <a href="<?= site_url('master/akad?tab=hijri') ?>" class="inline-flex min-h-9 items-center gap-1 rounded-[10px] bg-amber-600 px-3.5 text-xs font-semibold text-white hover:bg-amber-700">
                        <span>Konfirmasi Tanggal</span>
                    </a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'akad'): ?>
        <?php if ($todayHijri !== null): ?>
            <section class="flex flex-col gap-3 rounded-2xl border border-royal-blue/20 bg-soft-blue/70 p-4 sm:flex-row sm:items-center sm:justify-between" aria-label="Kalender Hijriah pemerintah hari ini">
                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-royal-blue shadow-card" aria-hidden="true">
                        <span class="ms-icon ms-icon-sm">calendar_month</span>
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-royal-blue"><?= esc($todayHijri['source_label']) ?></p>
                        <p class="mt-0.5 text-sm font-bold text-midnight">
                            Hari ini: <?= esc($todayHijri['hijri_label']) ?>
                            <span class="font-medium text-slate-600">&middot; Musim inti bulan ini:</span>
                            <span class="text-royal-blue"><?= esc(Policy::serviceLabel((string) ($todayHijri['default_service'] ?? 'ZISWAF'))) ?></span>
                        </p>
                        <p class="mt-0.5 text-xs text-slate-600">
                            <?= esc($todayHijri['season_note']) ?>
                            <a href="<?= site_url('master/akad?tab=hijri') ?>" class="font-semibold text-royal-blue hover:underline">Kelola Kalender Hijriah &rarr;</a>
                        </p>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($selectedService !== null): ?>
            <p class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-2.5 text-xs font-medium text-blue-900">
                Menampilkan akad yang ditautkan ke layanan <strong><?= esc($selectedService['name']) ?></strong> (<code><?= esc($selectedService['code']) ?></code>).
                <?php if ($canReadServices): ?>
                    Atur daftar akad per layanan secara cepat melalui menu <a href="<?= site_url('master/layanan') ?>" class="font-bold underline">Data Layanan</a>.
                <?php endif; ?>
            </p>
        <?php endif; ?>

        <section class="grid grid-cols-2 gap-3 sm:grid-cols-5">
            <?php foreach ($groups as $gk => $gl): ?>
                <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
                    <p class="text-xs font-semibold text-slate-600"><?= esc($gl) ?></p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-midnight"><?= (int) ($groupCounts[$gk] ?? 0) ?></p>
                </article>
            <?php endforeach; ?>
        </section>

        <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <form method="get" action="<?= site_url('master/akad') ?>" class="grid grid-cols-1 items-end gap-3 sm:grid-cols-[minmax(0,1.4fr)_minmax(0,0.9fr)_minmax(0,0.9fr)_auto]">
                <?php if ($serviceView !== 'all'): ?>
                    <input type="hidden" name="layanan" value="<?= esc($serviceView) ?>">
                <?php endif; ?>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Cari Akad</label>
                    <input type="search" name="q" class="<?= $inputTw ?>" value="<?= esc($filters['q']) ?>" placeholder="Kode atau nama akad...">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Pilar Akad</label>
                    <select name="group_code" class="<?= $inputTw ?>">
                        <option value="">Semua Pilar</option>
                        <?php foreach ($groups as $gk => $gl): ?>
                            <option value="<?= esc($gk) ?>" <?= $filters['group_code'] === $gk ? 'selected' : '' ?>><?= esc($gl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Layanan</label>
                    <select name="service_code" class="<?= $inputTw ?>">
                        <option value="">Semua Layanan</option>
                        <?php foreach ($services as $svc): ?>
                            <?php $scCode = strtoupper((string) ($svc['code'] ?? '')); ?>
                            <option value="<?= esc($scCode) ?>" <?= $filters['service_code'] === $scCode ? 'selected' : '' ?>><?= esc($svc['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">Filter</button>
                    <a href="<?= site_url('master/akad') ?>" class="inline-flex min-h-11 items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">Reset</a>
                </div>
            </form>
        </section>

        <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead class="bg-table-head text-xs font-bold uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="px-5 py-3">Kode</th>
                            <th class="px-4 py-3">Nama Akad</th>
                            <th class="px-4 py-3">Pilar</th>
                            <th class="px-4 py-3">Layanan</th>
                            <th class="px-4 py-3 text-right">Default % LAZ</th>
                            <th class="px-4 py-3 text-center">Dipakai</th>
                            <th class="px-4 py-3">Status</th>
                            <?php if ($canManage): ?>
                                <th class="px-5 py-3 text-right">Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-cool-gray/80">
                        <?php foreach ($items as $it): ?>
                            <?php $aid = (int) $it['id']; $isActive = (int) ($it['is_active'] ?? 0) === 1; ?>
                            <tr class="hover:bg-row-hover">
                                <td class="px-5 py-3.5 font-mono text-xs font-semibold text-slate-700"><?= esc($it['code']) ?></td>
                                <td class="px-4 py-3.5">
                                    <p class="font-semibold text-midnight"><?= esc($it['name']) ?></p>
                                    <?php if (! empty($it['description'])): ?>
                                        <p class="mt-0.5 text-xs text-slate-500"><?= esc($it['description']) ?></p>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3.5">
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-bold <?= esc($groupBadge((string) $it['group_code'])) ?>"><?= esc($groups[$it['group_code']] ?? $it['group_code']) ?></span>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="flex flex-wrap gap-1">
                                        <?php $linkedSvcs = is_array($it['linked_services'] ?? null) ? $it['linked_services'] : []; ?>
                                        <?php if ($linkedSvcs === []): ?>
                                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-500">Belum ditautkan</span>
                                        <?php else: ?>
                                            <?php foreach ($linkedSvcs as $ls): ?>
                                                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= esc($scopeBadge((string) ($ls['code'] ?? ''))) ?>"><?= esc($ls['name']) ?></span>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono text-sm font-bold text-midnight"><?= esc($pctLabel((int) $it['default_laz_bps'])) ?></td>
                                <td class="px-4 py-3.5 text-center text-xs font-bold tabular-nums text-slate-700"><?= (int) ($it['line_count'] ?? 0) ?></td>
                                <td class="px-4 py-3.5"><?= mpz_badge_html($isActive ? 'ACTIVE' : 'INACTIVE') ?></td>
                                <?php if ($canManage): ?>
                                    <td class="px-5 py-3.5 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" data-dialog-open="edit-akad-<?= $aid ?>" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-warn-bg text-warn-ink hover:bg-amber-200"><span class="ms-icon ms-icon-sm">edit</span></button>
                                            <form method="post" action="<?= site_url('master/akad/' . $aid . '/toggle') ?>" class="inline">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"><span class="ms-icon ms-icon-sm"><?= $isActive ? 'pause' : 'play_arrow' ?></span></button>
                                            </form>
                                            <form method="post" action="<?= site_url('master/akad/' . $aid . '/hapus') ?>" class="inline" data-confirm="<?= esc('Hapus akad ' . $it['name'] . '?') ?>" data-confirm-btn="Ya, Hapus">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-err-bg text-err-ink hover:bg-red-200"><span class="ms-icon ms-icon-sm">delete</span></button>
                                            </form>
                                        </div>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php elseif ($activeTab === 'hijri'): ?>
        <?php
        $hijriSrcBadge = static fn (string $code): string => match ($code) {
            'db'      => 'bg-violet-100 text-violet-900',
            'kemenag' => 'bg-emerald-100 text-emerald-900',
            default   => 'bg-slate-100 text-slate-700',
        };
        ?>
        <section class="rounded-2xl border border-royal-blue/20 bg-soft-blue/70 p-4 sm:p-5" aria-label="Informasi engine kalender MABIMS">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-royal-blue shadow-card" aria-hidden="true">
                        <span class="ms-icon ms-icon-sm">calendar_month</span>
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-royal-blue">Engine Offline &middot; Tanpa Ketergantungan API Luar</p>
                        <h2 class="mt-0.5 text-sm font-bold text-midnight">Hisab Kriteria MABIMS (1300–1630 H / 1882–2203 M) + Koreksi Sidang Isbat</h2>
                        <p class="mt-1 text-xs text-slate-600">
                            Seluruh bulan Hijriah otomatis dihitung dari standar <strong>MABIMS Kemenag RI</strong>. Riwayat Sidang Isbat <strong>1436–1446 H</strong> dan Kalender Hijriah Indonesia resmi <strong>1447–1448 H</strong> sudah tertanam. Jika pemerintah menetapkan tanggal berbeda (±1–2 hari) pada Sidang Isbat tahun baru, tambahkan koreksi di bawah tanpa perlu mengubah kode.
                        </p>
                    </div>
                </div>
                <?php if ($todayHijri !== null): ?>
                    <div class="shrink-0 rounded-xl border border-royal-blue/20 bg-white px-3.5 py-2 text-xs">
                        <p class="font-medium text-slate-500">Hari Ini</p>
                        <p class="font-bold text-midnight"><?= esc($todayHijri['hijri_label']) ?></p>
                        <p class="text-[0.68rem] text-royal-blue"><?= esc($todayHijri['source_label']) ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray px-5 py-3.5">
                <div>
                    <h2 class="text-sm font-bold text-midnight">Jadwal Musim Layanan per Tahun Hijriah</h2>
                    <p class="mt-0.5 text-xs text-slate-600">Otomatis dipakai untuk menentukan musim <strong>Amaliyah Ramadan</strong> dan <strong>Amaliyah Qurban</strong> saat input setoran.</p>
                </div>
                <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= count($hijriYears) ?> tahun</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead class="bg-table-head text-xs font-bold uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="px-5 py-3">Tahun H</th>
                            <th class="px-4 py-3">Amaliyah Ramadan</th>
                            <th class="px-4 py-3">1 Syawal</th>
                            <th class="px-4 py-3">1 Dzulqa'dah (Mulai Qurban)</th>
                            <th class="px-4 py-3">1 Dzulhijjah</th>
                            <th class="px-4 py-3">Idul Adha (10 Dzh)</th>
                            <th class="px-5 py-3">Sumber</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-cool-gray/80">
                        <?php foreach ($hijriYears as $yr): ?>
                            <?php $isCurrentYr = $todayHijri !== null && (int) $todayHijri['hijri_year'] === (int) $yr['year']; ?>
                            <tr class="<?= $isCurrentYr ? 'bg-soft-blue/35' : 'hover:bg-row-hover' ?>">
                                <td class="whitespace-nowrap px-5 py-3.5 font-mono font-bold text-midnight">
                                    <?= (int) $yr['year'] ?> H
                                    <?php if ($isCurrentYr): ?>
                                        <span class="ml-1.5 rounded-full bg-royal-blue px-2 py-0.5 font-sans text-[0.65rem] font-bold text-white">Sekarang</span>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-midnight">
                                    <span class="font-semibold"><?= esc(mpz_format_date($yr['ramadan_start'])) ?></span>
                                    <span class="text-slate-500"> &ndash; <?= esc(mpz_format_date($yr['ramadan_end'])) ?> (<?= (int) $yr['ramadan_days'] ?> hr)</span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-700"><?= esc(mpz_format_date($yr['syawal_start'])) ?></td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs font-semibold text-amber-900"><?= esc(mpz_format_date($yr['dzulqadah_start'])) ?></td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-700"><?= esc(mpz_format_date($yr['dzulhijjah_start'])) ?></td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-700"><?= esc(mpz_format_date($yr['idul_adha'])) ?></td>
                                <td class="whitespace-nowrap px-5 py-3.5">
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= esc($hijriSrcBadge((string) $yr['source_code'])) ?>"><?= esc($yr['source_label']) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray px-5 py-3.5">
                <div>
                    <h2 class="text-sm font-bold text-midnight">Koreksi Sidang Isbat (Database)</h2>
                    <p class="mt-0.5 text-xs text-slate-600">Khusus 3 bulan Sidang Isbat resmi Kemenag RI: <strong>Ramadan</strong>, <strong>Syawal</strong>, dan <strong>Dzulhijjah</strong> (pengingat otomatis H-7).</p>
                </div>
                <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= count($hijriOverrides) ?> koreksi</span>
            </div>
            <?php if ($hijriOverrides === []): ?>
                <div class="px-5 py-10 text-center text-sm text-slate-600">
                    <p class="font-semibold text-midnight">Belum ada koreksi Sidang Isbat manual</p>
                    <p class="mt-1 text-xs">Sistem sedang menggunakan acuan resmi Kemenag (1436–1448 H) dan hisab MABIMS (1300–1630 H).</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead class="bg-table-head text-xs font-bold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th class="px-5 py-3">Bulan / Tahun H</th>
                                <th class="px-4 py-3">Tanggal 1 (Masehi)</th>
                                <th class="px-4 py-3">Acuan MABIMS</th>
                                <th class="px-4 py-3">Catatan / Sumber</th>
                                <?php if ($canManage): ?>
                                    <th class="px-5 py-3 text-right">Aksi</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-cool-gray/80">
                            <?php foreach ($hijriOverrides as $ov): ?>
                                <?php
                                $ovId   = (int) $ov['id'];
                                $ovYear = (int) $ov['hijri_year'];
                                $ovMon  = (int) $ov['hijri_month'];
                                $ovName = $hijriMonthNames[$ovMon] ?? (string) $ovMon;
                                $ovBase = \App\Libraries\HijriCalendar::baseStartDate($ovYear, $ovMon);
                                ?>
                                <tr class="hover:bg-row-hover">
                                    <td class="whitespace-nowrap px-5 py-3.5 font-semibold text-midnight">1 <?= esc($ovName) ?> <?= $ovYear ?> H</td>
                                    <td class="whitespace-nowrap px-4 py-3.5 font-mono text-xs font-bold text-royal-blue"><?= esc((string) $ov['start_date']) ?> (<?= esc(mpz_format_date((string) $ov['start_date'])) ?>)</td>
                                    <td class="whitespace-nowrap px-4 py-3.5 font-mono text-xs text-slate-600"><?= esc($ovBase ?? '-') ?></td>
                                    <td class="px-4 py-3.5 text-xs text-slate-700"><?= esc((string) ($ov['source_note'] ?: 'Sidang Isbat')) ?></td>
                                    <?php if ($canManage): ?>
                                        <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                            <form method="post" action="<?= site_url('master/akad/hijri/' . $ovId . '/hapus') ?>" class="inline" data-confirm="<?= esc('Hapus koreksi 1 ' . $ovName . ' ' . $ovYear . ' H dan kembalikan ke acuan Kemenag/MABIMS?') ?>" data-confirm-btn="Ya, Hapus">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-err-bg text-err-ink hover:bg-red-200" aria-label="Hapus koreksi"><span class="ms-icon ms-icon-sm">delete</span></button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <?php if ($canManage && $editing): ?>
            <section class="rounded-2xl border border-amber-200 bg-amber-50/60 p-5 shadow-card" aria-label="Edit pilihan Qurban">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-midnight">Edit Item Qurban: <?= esc((Policy::ANIMALS[$editing['animal']] ?? $editing['animal']) . ' · ' . $editing['variant']) ?></h2>
                    <a href="<?= site_url('master/akad?tab=qurban') ?>" class="text-xs font-semibold text-royal-blue hover:underline">Batal Edit</a>
                </div>
                <form method="post" action="<?= site_url('master/akad/katalog-qurban/' . (int) $editing['id']) ?>" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <?= csrf_field() ?>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-midnight">Hewan *</label>
                        <select name="animal" class="<?= $inputTw ?>" required>
                            <?php foreach (Policy::ANIMALS as $key => $label): ?>
                                <option value="<?= esc($key) ?>" <?= ($editing['animal'] ?? '') === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-midnight">Lokasi Distribusi *</label>
                        <input type="text" name="zone" class="<?= $inputTw ?>" maxlength="150" value="<?= esc((string) $editing['zone']) ?>" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-midnight">Ukuran / Bentuk *</label>
                        <input type="text" name="variant" class="<?= $inputTw ?>" maxlength="150" value="<?= esc((string) $editing['variant']) ?>" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-midnight">Satuan *</label>
                        <input type="text" name="unit_label" class="<?= $inputTw ?>" maxlength="40" value="<?= esc((string) $editing['unit_label']) ?>" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-midnight">Harga per Satuan (Rp) *</label>
                        <input type="number" name="price_rp" class="<?= $inputTw ?> font-mono" min="1" max="<?= Policy::MAX_RP ?>" value="<?= (int) $editing['price_rp'] ?>" required>
                    </div>
                    <div class="flex items-end justify-between gap-2 pb-1">
                        <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-midnight">
                            <input type="checkbox" name="is_active" value="1" class="h-4 w-4 accent-royal-blue" <?= ! empty($editing['is_active']) ? 'checked' : '' ?>>
                            <span>Tersedia</span>
                        </label>
                        <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Perubahan</button>
                    </div>
                </form>
            </section>
        <?php endif; ?>

        <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray px-5 py-3.5">
                <div>
                    <h2 class="text-sm font-bold text-midnight">Daftar Katalog Resmi Qurban LAZ</h2>
                    <p class="mt-0.5 text-xs text-slate-600">Dipakai otomatis saat input setoran Qurban jalur Melalui LAZ (100% dikelola LAZ).</p>
                </div>
                <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= count($qurbanList) ?> item</span>
            </div>

            <?php if ($qurbanList === []): ?>
                <div class="px-5 py-12 text-center text-sm text-slate-600">
                    <p class="font-semibold text-midnight">Belum ada item Katalog Qurban</p>
                    <p class="mt-1 text-xs">Tambahkan harga paket hewan Qurban resmi LAZ untuk digunakan di Data Transaksi.</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead class="bg-table-head text-xs font-bold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th class="px-5 py-3">Hewan</th>
                                <th class="px-4 py-3">Lokasi Distribusi</th>
                                <th class="px-4 py-3">Ukuran / Bentuk</th>
                                <th class="px-4 py-3">Satuan</th>
                                <th class="px-4 py-3 text-right">Harga</th>
                                <th class="px-4 py-3">Status</th>
                                <?php if ($canManage): ?>
                                    <th class="px-5 py-3 text-right">Aksi</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-cool-gray/80">
                            <?php foreach ($qurbanList as $item): ?>
                                <?php $cid = (int) $item['id']; $cActive = (int) ($item['is_active'] ?? 0) === 1; ?>
                                <tr class="hover:bg-row-hover">
                                    <td class="px-5 py-3.5 font-semibold text-midnight"><?= esc(Policy::ANIMALS[$item['animal']] ?? $item['animal']) ?></td>
                                    <td class="px-4 py-3.5 text-slate-700"><?= esc($item['zone']) ?></td>
                                    <td class="px-4 py-3.5 text-midnight"><?= esc($item['variant']) ?></td>
                                    <td class="px-4 py-3.5 text-slate-600"><?= esc($item['unit_label']) ?></td>
                                    <td class="px-4 py-3.5 text-right font-mono font-bold tabular-nums text-midnight"><?= esc(mpz_rupiah((int) $item['price_rp'])) ?></td>
                                    <td class="px-4 py-3.5"><?= mpz_badge_html($cActive ? 'ACTIVE' : 'INACTIVE') ?></td>
                                    <?php if ($canManage): ?>
                                        <td class="px-5 py-3.5 text-right">
                                            <a href="<?= site_url('master/akad?tab=qurban&edit=' . $cid) ?>" class="inline-flex min-h-9 items-center gap-1 rounded-lg bg-warn-bg px-3 text-xs font-semibold text-warn-ink hover:bg-amber-200">
                                                <span class="ms-icon ms-icon-sm" aria-hidden="true">edit</span>
                                                <span>Edit</span>
                                            </a>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>

<?php if ($canManage): ?>
    <?php foreach ($items as $it): ?>
        <?php $aid = (int) $it['id']; ?>
        <dialog id="edit-akad-<?= $aid ?>" class="app-dialog mpz-quick-dialog w-[min(94vw,34rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog">
            <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
                <h2 class="text-base font-bold text-midnight">Edit Akad: <?= esc($it['code']) ?></h2>
                <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1"><span class="ms-icon">close</span></button>
            </div>
            <form method="post" action="<?= site_url('master/akad/' . $aid . '/update') ?>" class="space-y-4 p-5">
                <?= csrf_field() ?>
                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Nama Akad *</label>
                        <input type="text" name="name" class="<?= $inputTw ?>" value="<?= esc($it['name']) ?>" maxlength="140" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Pilar Akad *</label>
                        <select name="group_code" class="<?= $inputTw ?>" required>
                            <?php foreach ($groups as $gk => $gl): ?>
                                <option value="<?= esc($gk) ?>" <?= ($it['group_code'] ?? '') === $gk ? 'selected' : '' ?>><?= esc($gl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Default % Dikelola LAZ *</label>
                        <input type="text" name="default_laz_percent" class="<?= $inputTw ?> font-mono" value="<?= esc($pctInput((int) $it['default_laz_bps'])) ?>" placeholder="mis. 12,5" required>
                    </div>
                    <div class="sm:col-span-2">
                        <span class="mb-1.5 block text-sm font-semibold text-midnight">Tampil di Layanan *</span>
                        <?php
                        $itSvcIds  = array_flip(is_array($it['service_ids'] ?? null) ? $it['service_ids'] : []);
                        $isFitrahE = strtoupper((string) ($it['code'] ?? '')) === 'ZAKAT_FITRAH';
                        ?>
                        <div class="grid grid-cols-1 gap-2 rounded-xl border border-cool-gray bg-cloud-white p-3 sm:grid-cols-2">
                            <?php foreach ($services as $svc): ?>
                                <?php
                                $sid     = (int) ($svc['id'] ?? 0);
                                $sCode   = strtoupper((string) ($svc['code'] ?? ''));
                                $lockOut = $isFitrahE && $sCode !== 'RAMADAN';
                                $checked = ! $lockOut && isset($itSvcIds[$sid]);
                                ?>
                                <label class="inline-flex items-center gap-2 text-xs font-semibold <?= $lockOut ? 'cursor-not-allowed text-slate-400' : 'cursor-pointer text-midnight' ?>">
                                    <input type="checkbox" name="service_ids[]" value="<?= $sid ?>" class="h-4 w-4 accent-royal-blue" <?= $checked ? 'checked' : '' ?> <?= $lockOut ? 'disabled' : '' ?>>
                                    <span><?= esc($svc['name']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="mt-1 text-[0.7rem] text-slate-500">Centang layanan tempat akad ini muncul saat input transaksi.</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Urutan</label>
                        <input type="number" name="sort_order" class="<?= $inputTw ?>" value="<?= (int) ($it['sort_order'] ?? 0) ?>">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Deskripsi</label>
                        <textarea name="description" rows="2" class="<?= $inputTw ?>"><?= esc((string) ($it['description'] ?? '')) ?></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                    <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan</button>
                </div>
            </form>
        </dialog>
    <?php endforeach; ?>

    <dialog id="add-akad-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,34rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog">
        <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
            <h2 class="text-base font-bold text-midnight">Tambah Akad Baru</h2>
            <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1"><span class="ms-icon">close</span></button>
        </div>
        <form method="post" action="<?= site_url('master/akad') ?>" class="space-y-4 p-5">
            <?= csrf_field() ?>
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Kode *</label>
                    <input type="text" name="code" class="<?= $inputTw ?> font-mono uppercase" placeholder="INFAQ_PENDIDIKAN" maxlength="50" required>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Default % LAZ *</label>
                    <input type="text" name="default_laz_percent" class="<?= $inputTw ?> font-mono" value="20" placeholder="0–100" required>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-midnight">Nama Akad *</label>
                    <input type="text" name="name" class="<?= $inputTw ?>" placeholder="Infaq Pendidikan" maxlength="140" required>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Pilar Akad *</label>
                    <select name="group_code" class="<?= $inputTw ?>" required>
                        <?php foreach ($groups as $gk => $gl): ?>
                            <option value="<?= esc($gk) ?>"><?= esc($gl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Urutan</label>
                    <input type="number" name="sort_order" class="<?= $inputTw ?>" value="120">
                </div>
                <div class="sm:col-span-2">
                    <span class="mb-1.5 block text-sm font-semibold text-midnight">Tampil di Layanan *</span>
                    <div class="grid grid-cols-1 gap-2 rounded-xl border border-cool-gray bg-cloud-white p-3 sm:grid-cols-2">
                        <?php foreach ($services as $svc): ?>
                            <?php
                            $sid   = (int) ($svc['id'] ?? 0);
                            $sCode = strtoupper((string) ($svc['code'] ?? ''));
                            $defCk = in_array($sCode, ['ZISWAF', 'RAMADAN'], true);
                            ?>
                            <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-midnight">
                                <input type="checkbox" name="service_ids[]" value="<?= $sid ?>" class="h-4 w-4 accent-royal-blue" <?= $defCk ? 'checked' : '' ?>>
                                <span><?= esc($svc['name']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="mt-1 text-[0.7rem] text-slate-500">Centang layanan tempat akad ini muncul saat input transaksi.</p>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-midnight">Deskripsi</label>
                    <textarea name="description" rows="2" class="<?= $inputTw ?>" placeholder="Keterangan singkat akad"></textarea>
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Akad</button>
            </div>
        </form>
    </dialog>

    <dialog id="add-qurban-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,34rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog">
        <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
            <h2 class="text-base font-bold text-midnight">Tambah Item Katalog Qurban</h2>
            <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1"><span class="ms-icon">close</span></button>
        </div>
        <form method="post" action="<?= site_url('master/akad/katalog-qurban') ?>" class="space-y-4 p-5">
            <?= csrf_field() ?>
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Hewan *</label>
                    <select name="animal" class="<?= $inputTw ?>" required>
                        <?php foreach (Policy::ANIMALS as $key => $label): ?>
                            <option value="<?= esc($key) ?>"><?= esc($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Satuan *</label>
                    <input type="text" name="unit_label" class="<?= $inputTw ?>" maxlength="40" placeholder="ekor / 1/7 ekor" required>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-midnight">Lokasi Distribusi *</label>
                    <input type="text" name="zone" class="<?= $inputTw ?>" maxlength="150" placeholder="Contoh: Dalam Negeri / Palestina" required>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-midnight">Ukuran / Bentuk *</label>
                    <input type="text" name="variant" class="<?= $inputTw ?>" maxlength="150" placeholder="Contoh: Standar 22-25 kg" required>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Harga per Satuan (Rp) *</label>
                    <input type="number" name="price_rp" class="<?= $inputTw ?> font-mono" min="1" max="<?= Policy::MAX_RP ?>" placeholder="3000000" required>
                </div>
                <div class="flex items-end pb-2">
                    <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-semibold text-midnight">
                        <input type="checkbox" name="is_active" value="1" class="h-4 w-4 accent-royal-blue" checked>
                        <span>Tersedia untuk setoran</span>
                    </label>
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Item</button>
            </div>
        </form>
    </dialog>

    <?php
    $defIsbatYear  = (int) ($isbatReminder['hijri_year'] ?? ($todayHijri['hijri_year'] ?? 1448));
    $defIsbatMonth = (int) ($isbatReminder['hijri_month'] ?? 9);
    $defIsbatDate  = (string) ($isbatReminder['expected_start'] ?? (\App\Libraries\HijriCalendar::monthStartDate($defIsbatYear, $defIsbatMonth) ?? ''));
    ?>
    <dialog id="add-hijri-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,32rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog">
        <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
            <h2 class="text-base font-bold text-midnight">Koreksi Tanggal Sidang Isbat</h2>
            <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1"><span class="ms-icon">close</span></button>
        </div>
        <form method="post" action="<?= site_url('master/akad/hijri') ?>" class="space-y-4 p-5">
            <?= csrf_field() ?>
            <p class="text-xs text-slate-600">Khusus 3 bulan yang ditetapkan lewat <strong>Sidang Isbat Kemenag RI</strong> (Ramadan, Syawal, Dzulhijjah). Maksimal selisih <strong>&plusmn;2 hari</strong> dari hisab MABIMS.</p>
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <div>
                    <label for="hj_year" class="mb-1 block text-sm font-semibold text-midnight">Tahun Hijriah *</label>
                    <input type="number" id="hj_year" name="hijri_year" class="<?= $inputTw ?> font-mono" min="1300" max="1630" value="<?= $defIsbatYear ?>" required>
                </div>
                <div>
                    <label for="hj_month" class="mb-1 block text-sm font-semibold text-midnight">Bulan Sidang Isbat *</label>
                    <select id="hj_month" name="hijri_month" class="<?= $inputTw ?>" required>
                        <?php foreach ($isbatMonthLabels as $mNum => $mName): ?>
                            <option value="<?= (int) $mNum ?>" <?= (int) $mNum === $defIsbatMonth ? 'selected' : '' ?>><?= (int) $mNum ?> &middot; <?= esc($mName) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label for="hj_start_date" class="mb-1 block text-sm font-semibold text-midnight">Tanggal 1 Bulan (Masehi) *</label>
                    <input type="date" id="hj_start_date" name="start_date" class="<?= $inputTw ?>" value="<?= esc($defIsbatDate) ?>" required>
                </div>
                <div class="sm:col-span-2">
                    <label for="hj_note" class="mb-1 block text-sm font-semibold text-midnight">Catatan / Sumber</label>
                    <input type="text" id="hj_note" name="source_note" class="<?= $inputTw ?>" maxlength="255" placeholder="Contoh: Keputusan Sidang Isbat Kemenag RI <?= $defIsbatYear ?> H">
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Koreksi</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
<?= $this->endSection() ?>
