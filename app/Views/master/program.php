<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
use App\Libraries\FinancialCalculator;

$inputTw  = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$selectTw = 'h-11 w-full rounded-[10px] border border-slate-300 bg-white pl-3 pr-8 text-sm text-midnight truncate hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';

$tabOrder = ['ZISWAF' => 1, 'RAMADAN' => 2, 'QURBAN' => 3];
$orderedServices = $services;
usort($orderedServices, static function (array $a, array $b) use ($tabOrder): int {
    $oa = $tabOrder[strtoupper((string) ($a['code'] ?? ''))] ?? (100 + (int) ($a['sort_order'] ?? 0));
    $ob = $tabOrder[strtoupper((string) ($b['code'] ?? ''))] ?? (100 + (int) ($b['sort_order'] ?? 0));
    if ($oa !== $ob) {
        return $oa <=> $ob;
    }
    return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
});

$labelForCode = static function (array $srv): string {
    return match (strtoupper((string) ($srv['code'] ?? ''))) {
        'ZISWAF'  => 'ZISWAF',
        'RAMADAN' => 'Amaliyah Ramadhan',
        'QURBAN'  => 'Amaliyah Qurban',
        default   => (string) ($srv['name'] ?? $srv['code']),
    };
};

$iconForCode = static function (array $srv): string {
    return match (strtoupper((string) ($srv['code'] ?? ''))) {
        'ZISWAF'  => 'volunteer_activism',
        'RAMADAN' => 'nights_stay',
        'QURBAN'  => 'event_available',
        default   => 'category',
    };
};

$activeCode   = strtoupper((string) ($activeService['code'] ?? ''));
$activeActive = (int) ($activeService['is_active'] ?? 0) === 1;
$canActRule   = $canManage || $canApprove;
?>
<div class="mpz-page space-y-4">
    <p class="col-notice">Arsip periode dan tarif lama. Pengajuan baru menggunakan perjanjian MPZ sesuai tanggal setor.</p>
    <header class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="flex min-w-0 items-start gap-3">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-soft-blue text-royal-blue" aria-hidden="true">
                <span class="ms-icon"><?= esc($displayMeta['icon']) ?></span>
            </span>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Program <?= esc($displayMeta['label']) ?></h1>
                    <?php if (! $activeActive): ?>
                        <span class="inline-flex items-center rounded-full bg-err-bg px-2.5 py-0.5 text-[0.7rem] font-bold text-err-ink">Nonaktif</span>
                    <?php endif; ?>
                </div>
                <p class="mt-0.5 text-sm text-slate-600">
                    <?= ! empty($activeService['description'])
                        ? esc((string) $activeService['description'])
                        : 'Kelola periode dan daftar layanan/akad khusus untuk program ini.' ?>
                </p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a
                href="<?= site_url('program/layanan') ?>"
                class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight shadow-card transition-colors hover:bg-soft-blue hover:border-royal-blue/40 focus-visible:outline-2 focus-visible:outline-royal-blue sm:flex-none"
            >
                <span class="ms-icon ms-icon-sm text-slate-600" aria-hidden="true">tune</span>
                <span>Kelola Program</span>
            </a>
            <?php if ($canManage): ?>
                <button
                    type="button"
                    data-dialog-open="add-period-dialog"
                    class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] px-4 text-sm font-semibold shadow-card transition-colors focus-visible:outline-2 focus-visible:outline-royal-blue sm:flex-none <?= $selectedPeriod === null ? 'border-0 bg-royal-blue text-white hover:bg-royal-blue-hover' : 'border border-slate-300 bg-white text-midnight hover:bg-soft-blue hover:border-royal-blue/40' ?>"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">calendar_add_on</span>
                    <span>Tambah Periode</span>
                </button>
                <?php if ($selectedPeriod !== null): ?>
                    <button
                        type="button"
                        data-dialog-open="add-akad-dialog"
                        class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2 sm:flex-none"
                    >
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                        <span>Tambah Layanan</span>
                    </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </header>

    <!-- Program Switcher Tabs -->
    <div class="overflow-x-auto pb-1">
        <nav class="inline-flex min-w-max items-center gap-1 rounded-xl bg-slate-200/70 p-1" aria-label="Pilih program">
            <?php foreach ($orderedServices as $srv): ?>
                <?php
                $srvCode  = strtoupper((string) ($srv['code'] ?? ''));
                $isActive = $srvCode === $activeCode;
                $tabUrl   = site_url('program/' . strtolower($srvCode));
                ?>
                <a
                    href="<?= esc($tabUrl) ?>"
                    class="inline-flex min-h-11 items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-royal-blue <?= $isActive ? 'bg-white text-royal-blue shadow-card' : 'text-slate-700 hover:bg-white/60 hover:text-midnight' ?>"
                    <?= $isActive ? 'aria-current="page"' : '' ?>
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= esc($iconForCode($srv)) ?></span>
                    <span><?= esc($labelForCode($srv)) ?></span>
                    <span class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[0.7rem] font-bold tabular-nums <?= $isActive ? 'bg-soft-blue text-royal-blue' : 'bg-white/80 text-slate-700' ?>"><?= (int) ($srv['period_count'] ?? 0) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>

    <!-- Compact Summary KPI Cards -->
    <section class="grid grid-cols-1 gap-3 sm:grid-cols-3" aria-label="Ringkasan program <?= esc($displayMeta['label']) ?>">
        <div class="flex items-center gap-3.5 rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-ok-bg text-ok-ink" aria-hidden="true">
                <span class="ms-icon ms-icon-sm">calendar_month</span>
            </span>
            <div class="min-w-0">
                <p class="text-xs font-semibold text-slate-600">Periode Dibuka</p>
                <p class="mt-0.5 text-lg font-bold tabular-nums text-midnight">
                    <?= (int) $summary['periods_open'] ?>
                    <span class="text-xs font-medium text-slate-500">dari <?= (int) $summary['periods_total'] ?> periode</span>
                </p>
            </div>
        </div>
        <div class="flex items-center gap-3.5 rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-soft-blue text-royal-blue" aria-hidden="true">
                <span class="ms-icon ms-icon-sm">checklist</span>
            </span>
            <div class="min-w-0">
                <p class="text-xs font-semibold text-slate-600">Layanan Aktif</p>
                <p class="mt-0.5 text-lg font-bold tabular-nums text-midnight">
                    <?= (int) $summary['rules_approved'] ?>
                    <span class="text-xs font-medium text-slate-500">dari <?= (int) $summary['rules_total'] ?> layanan</span>
                </p>
            </div>
        </div>
        <div class="flex items-center gap-3.5 rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-warn-bg text-warn-ink" aria-hidden="true">
                <span class="ms-icon ms-icon-sm">account_balance_wallet</span>
            </span>
            <div class="min-w-0">
                <p class="text-xs font-semibold text-slate-600">Wajib Rekening Kembali</p>
                <p class="mt-0.5 text-lg font-bold tabular-nums text-midnight">
                    <?= (int) $summary['return_required'] ?>
                    <span class="text-xs font-medium text-slate-500">layanan disetujui</span>
                </p>
            </div>
        </div>
    </section>

    <!-- Period Selector -->
    <?php if (empty($periods)): ?>
        <section class="rounded-2xl border border-cool-gray bg-white px-5 py-12 text-center shadow-card">
            <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-soft-blue text-royal-blue" aria-hidden="true">
                <span class="ms-icon">calendar_add_on</span>
            </div>
            <h2 class="text-base font-bold text-midnight">Belum ada periode untuk <?= esc($displayMeta['label']) ?></h2>
            <p class="mx-auto mt-1 max-w-md text-sm text-slate-600">
                Buat periode pertama agar Anda bisa menambahkan daftar layanan beserta tarif porsi LAZ yang menyesuaikan program ini.
            </p>
            <?php if ($canManage): ?>
                <button
                    type="button"
                    data-dialog-open="add-period-dialog"
                    class="mt-4 inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                    <span>Buat Periode Pertama</span>
                </button>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5" aria-label="Pilih periode <?= esc($displayMeta['label']) ?>">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-bold uppercase tracking-wide text-slate-500">Periode:</span>
                    <?php foreach ($periods as $p): ?>
                        <?php
                        $isSel  = $selectedPeriod !== null && (int) $p['id'] === (int) $selectedPeriod['id'];
                        $perUrl = site_url('program/' . strtolower($activeCode) . '?period=' . (int) $p['id']);
                        ?>
                        <a
                            href="<?= esc($perUrl) ?>"
                            class="inline-flex min-h-10 items-center gap-2 rounded-[10px] border px-3 py-1.5 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-royal-blue <?= $isSel ? 'border-royal-blue bg-soft-blue text-royal-blue' : 'border-cool-gray bg-white text-slate-700 hover:border-slate-300 hover:bg-slate-50' ?>"
                            <?= $isSel ? 'aria-current="true"' : '' ?>
                        >
                            <span><?= esc($p['name']) ?></span>
                            <span class="rounded-full bg-white/90 px-1.5 py-0.5 text-[0.66rem] font-bold tabular-nums text-slate-600"><?= (int) ($p['akad_count'] ?? 0) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>

                <?php if ($selectedPeriod !== null): ?>
                    <div class="flex flex-wrap items-center gap-2">
                        <?= mpz_badge_html((string) $selectedPeriod['status']) ?>
                        <?php if ($canManage): ?>
                            <button
                                type="button"
                                data-dialog-open="edit-period-dialog"
                                class="inline-flex min-h-10 cursor-pointer items-center gap-1 rounded-[10px] border border-slate-300 bg-white px-3 text-xs font-semibold text-midnight hover:bg-soft-blue hover:border-royal-blue/40"
                            >
                                <span class="ms-icon ms-icon-sm text-slate-600" aria-hidden="true">edit</span>
                                <span>Edit Periode</span>
                            </button>
                        <?php endif; ?>
                        <?php if ($canActRule): ?>
                            <button
                                type="button"
                                data-dialog-open="period-status-dialog"
                                class="inline-flex min-h-10 cursor-pointer items-center gap-1 rounded-[10px] border border-slate-300 bg-white px-3 text-xs font-semibold text-midnight hover:bg-soft-blue hover:border-royal-blue/40"
                            >
                                <span class="ms-icon ms-icon-sm text-slate-600" aria-hidden="true">swap_horiz</span>
                                <span>Status</span>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($selectedPeriod !== null): ?>
                <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-cool-gray/80 pt-3 text-xs text-slate-600">
                    <span class="inline-flex items-center gap-1">
                        <span class="ms-icon text-[15px] text-slate-400" aria-hidden="true">tag</span>
                        <span class="font-mono font-semibold text-midnight"><?= esc($selectedPeriod['code']) ?></span>
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <span class="ms-icon text-[15px] text-slate-400" aria-hidden="true">date_range</span>
                        <span><?= esc(mpz_format_date($selectedPeriod['starts_at'])) ?> s.d. <?= esc(mpz_format_date($selectedPeriod['ends_at'])) ?></span>
                    </span>
                    <?php if (! empty($selectedPeriod['hijri_label'])): ?>
                        <span><?= esc($selectedPeriod['hijri_label']) ?> / <?= (int) $selectedPeriod['gregorian_year'] ?></span>
                    <?php else: ?>
                        <span>Tahun <?= (int) $selectedPeriod['gregorian_year'] ?></span>
                    <?php endif; ?>
                    <?php if (! empty($selectedPeriod['closing_at'])): ?>
                        <span>Batas tutup: <?= esc(mpz_format_date($selectedPeriod['closing_at'])) ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- Services / Akad Rules Matching Active Program & Selected Period -->
        <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card" aria-label="Daftar layanan <?= esc($displayMeta['label']) ?>">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray px-4 py-3.5 sm:px-5">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-sm font-bold text-midnight">Layanan <?= esc($displayMeta['label']) ?></h2>
                        <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= count($rules) ?> layanan</span>
                    </div>
                    <p class="mt-0.5 text-xs text-slate-600">
                        Daftar layanan otomatis menyesuaikan program <strong><?= esc($displayMeta['label']) ?></strong> (porsi LAZ + kembali ke mitra = 100%).
                    </p>
                </div>
                <?php if ($canManage && $selectedPeriod !== null): ?>
                    <button
                        type="button"
                        data-dialog-open="add-akad-dialog"
                        class="inline-flex min-h-10 cursor-pointer items-center gap-1 rounded-[10px] border-0 bg-soft-blue px-3.5 text-xs font-semibold text-royal-blue transition-colors hover:bg-info-bg"
                    >
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                        <span>Tambah Layanan</span>
                    </button>
                <?php endif; ?>
            </div>

            <?php if (empty($rules)): ?>
                <div class="px-4 py-12 text-center">
                    <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-soft-blue text-royal-blue" aria-hidden="true">
                        <span class="ms-icon"><?= esc($displayMeta['icon']) ?></span>
                    </div>
                    <p class="text-sm font-bold text-midnight">Belum ada layanan pada periode ini</p>
                    <p class="mt-1 text-xs text-slate-600">Tambahkan layanan khusus untuk <?= esc($selectedPeriod['name'] ?? $displayMeta['label']) ?>.</p>
                </div>
            <?php else: ?>
                <div class="hidden overflow-x-auto lg:block">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead class="bg-table-head text-xs font-bold text-slate-600">
                            <tr>
                                <th class="px-4 py-3 sm:px-5">Layanan</th>
                                <th class="px-4 py-3">Porsi LAZ / Kembali</th>
                                <th class="px-4 py-3">Rekening Kembali</th>
                                <th class="px-4 py-3">Efektif</th>
                                <th class="px-4 py-3">Status</th>
                                <?php if ($canActRule): ?>
                                    <th class="px-4 py-3 text-right sm:px-5">Aksi</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-cool-gray/80">
                            <?php foreach ($rules as $rule): ?>
                                <?php
                                $rid       = (int) $rule['id'];
                                $bps       = (int) ($rule['default_laz_bps'] ?? 0);
                                $retBps    = max(0, 10000 - $bps);
                                $lazPctCss = number_format($bps / 100, 2, '.', '');
                                $status    = (string) ($rule['status'] ?? 'DRAFT');
                                ?>
                                <tr class="transition-colors hover:bg-row-hover <?= $status === 'REVOKED' ? 'bg-slate-50/70 opacity-75' : '' ?>">
                                    <td class="px-4 py-3.5 align-top sm:px-5">
                                        <div class="font-semibold text-midnight"><?= esc($rule['akad_name']) ?></div>
                                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                            <span class="inline-flex rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[0.7rem] font-semibold text-slate-800"><?= esc($rule['akad_code']) ?></span>
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[0.68rem] font-semibold text-slate-600">v<?= (int) $rule['version'] ?></span>
                                            <?php if ((int) ($rule['allow_admin_override'] ?? 0) === 1): ?>
                                                <span class="rounded-full bg-soft-blue px-2 py-0.5 text-[0.68rem] font-semibold text-royal-blue">Bisa disesuaikan</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (! empty($rule['policy_ref'])): ?>
                                            <div class="mt-1 text-xs text-slate-500"><?= esc($rule['policy_ref']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="min-w-48 px-4 py-3.5 align-top">
                                        <div class="flex items-baseline justify-between gap-2 text-xs">
                                            <span class="font-bold text-royal-blue">LAZ <?= esc(mpz_bps_label($bps)) ?></span>
                                            <span class="font-semibold text-slate-600">Mitra <?= esc(mpz_bps_label($retBps)) ?></span>
                                        </div>
                                        <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-emerald-100" aria-hidden="true">
                                            <div class="h-full rounded-full bg-royal-blue" style="width: <?= $lazPctCss ?>%"></div>
                                        </div>
                                        <div class="mt-1 text-[0.7rem] tabular-nums text-slate-500"><?= number_format($bps, 0, ',', '.') ?> bps</div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3.5 align-top">
                                        <?php if ((int) ($rule['requires_return_account'] ?? 0) === 1): ?>
                                            <span class="inline-flex items-center rounded-full bg-warn-bg px-2.5 py-0.5 text-xs font-bold text-warn-ink">Wajib</span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">Tidak wajib</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3.5 align-top text-xs tabular-nums text-slate-700">
                                        <?= esc(mpz_format_date($rule['effective_from'])) ?>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3.5 align-top">
                                        <?= mpz_badge_html($status) ?>
                                    </td>
                                    <?php if ($canActRule): ?>
                                        <td class="whitespace-nowrap px-4 py-3.5 text-right align-top sm:px-5">
                                            <div class="inline-flex items-center justify-end gap-1.5">
                                                <?php if ($canManage): ?>
                                                    <button
                                                        type="button"
                                                        data-dialog-open="edit-akad-<?= $rid ?>"
                                                        class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-warn-bg text-warn-ink transition-colors hover:bg-amber-200 focus-visible:outline-2 focus-visible:outline-royal-blue"
                                                        title="Edit layanan"
                                                        aria-label="Edit <?= esc($rule['akad_name']) ?>"
                                                    >
                                                        <span class="ms-icon ms-icon-sm" aria-hidden="true">edit</span>
                                                    </button>
                                                <?php endif; ?>
                                                <?php if ($status !== 'APPROVED'): ?>
                                                    <form
                                                        method="post"
                                                        action="<?= site_url('master/akad/' . $rid . '/status') ?>"
                                                        hx-boost="false"
                                                        class="inline"
                                                        data-confirm="<?= esc('Sahkan layanan ' . $rule['akad_name'] . ' (v' . $rule['version'] . ') untuk periode ini?') ?>"
                                                        data-confirm-btn="Ya, Sahkan"
                                                        data-confirm-color="#15803d"
                                                    >
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="status" value="APPROVED">
                                                        <button
                                                            type="submit"
                                                            class="inline-flex h-10 cursor-pointer items-center gap-1 rounded-[10px] border-0 bg-ok-bg px-3 text-xs font-semibold text-ok-ink transition-colors hover:bg-emerald-200 focus-visible:outline-2 focus-visible:outline-royal-blue"
                                                            title="Sahkan layanan"
                                                        >
                                                            <span class="ms-icon ms-icon-sm" aria-hidden="true">check_circle</span>
                                                            <span>Sahkan</span>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if ($status !== 'REVOKED'): ?>
                                                    <form
                                                        method="post"
                                                        action="<?= site_url('master/akad/' . $rid . '/status') ?>"
                                                        hx-boost="false"
                                                        class="inline"
                                                        data-confirm="<?= esc('Cabut/nonaktifkan layanan ' . $rule['akad_name'] . ' (v' . $rule['version'] . ')? Data tetap tersimpan sebagai riwayat.') ?>"
                                                        data-confirm-btn="Ya, Cabut"
                                                        data-confirm-color="#dc2626"
                                                    >
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="status" value="REVOKED">
                                                        <button
                                                            type="submit"
                                                            class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-err-bg text-err-ink transition-colors hover:bg-red-200 focus-visible:outline-2 focus-visible:outline-royal-blue"
                                                            title="Cabut layanan"
                                                            aria-label="Cabut <?= esc($rule['akad_name']) ?>"
                                                        >
                                                            <span class="ms-icon ms-icon-sm" aria-hidden="true">block</span>
                                                        </button>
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

                <!-- Mobile & Tablet Cards -->
                <div class="divide-y divide-cool-gray lg:hidden">
                    <?php foreach ($rules as $rule): ?>
                        <?php
                        $rid       = (int) $rule['id'];
                        $bps       = (int) ($rule['default_laz_bps'] ?? 0);
                        $retBps    = max(0, 10000 - $bps);
                        $lazPctCss = number_format($bps / 100, 2, '.', '');
                        $status    = (string) ($rule['status'] ?? 'DRAFT');
                        ?>
                        <article class="space-y-2.5 p-4 <?= $status === 'REVOKED' ? 'bg-slate-50/70 opacity-80' : '' ?>">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="text-sm font-bold text-midnight"><?= esc($rule['akad_name']) ?></h3>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[0.68rem] font-semibold text-slate-800"><?= esc($rule['akad_code']) ?></span>
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[0.66rem] font-semibold text-slate-600">v<?= (int) $rule['version'] ?></span>
                                    </div>
                                </div>
                                <div class="shrink-0"><?= mpz_badge_html($status) ?></div>
                            </div>

                            <div class="space-y-1">
                                <div class="flex items-baseline justify-between text-xs">
                                    <span class="font-bold text-royal-blue">Porsi LAZ: <?= esc(mpz_bps_label($bps)) ?></span>
                                    <span class="font-semibold text-slate-600">Kembali: <?= esc(mpz_bps_label($retBps)) ?></span>
                                </div>
                                <div class="h-2 w-full overflow-hidden rounded-full bg-emerald-100" aria-hidden="true">
                                    <div class="h-full rounded-full bg-royal-blue" style="width: <?= $lazPctCss ?>%"></div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600">
                                <span class="rounded-full px-2 py-0.5 text-[0.68rem] font-bold <?= (int) ($rule['requires_return_account'] ?? 0) === 1 ? 'bg-warn-bg text-warn-ink' : 'bg-slate-100 text-slate-600' ?>">
                                    Rekening: <?= (int) ($rule['requires_return_account'] ?? 0) === 1 ? 'Wajib' : 'Tidak wajib' ?>
                                </span>
                                <span>Efektif <?= esc(mpz_format_date($rule['effective_from'])) ?></span>
                            </div>

                            <?php if ($canActRule): ?>
                                <div class="flex flex-wrap gap-2 pt-1">
                                    <?php if ($canManage): ?>
                                        <button
                                            type="button"
                                            data-dialog-open="edit-akad-<?= $rid ?>"
                                            class="inline-flex min-h-10 flex-1 cursor-pointer items-center justify-center gap-1 rounded-[10px] border-0 bg-warn-bg px-3 text-xs font-semibold text-warn-ink"
                                        >
                                            <span class="ms-icon ms-icon-sm" aria-hidden="true">edit</span>
                                            <span>Edit</span>
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($status !== 'APPROVED'): ?>
                                        <form
                                            method="post"
                                            action="<?= site_url('master/akad/' . $rid . '/status') ?>"
                                            hx-boost="false"
                                            class="flex-1"
                                            data-confirm="<?= esc('Sahkan layanan ' . $rule['akad_name'] . '?') ?>"
                                            data-confirm-btn="Ya, Sahkan"
                                            data-confirm-color="#15803d"
                                        >
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="status" value="APPROVED">
                                            <button type="submit" class="inline-flex min-h-10 w-full cursor-pointer items-center justify-center gap-1 rounded-[10px] border-0 bg-ok-bg px-3 text-xs font-semibold text-ok-ink">
                                                <span class="ms-icon ms-icon-sm" aria-hidden="true">check_circle</span>
                                                <span>Sahkan</span>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($status !== 'REVOKED'): ?>
                                        <form
                                            method="post"
                                            action="<?= site_url('master/akad/' . $rid . '/status') ?>"
                                            hx-boost="false"
                                            class="flex-1"
                                            data-confirm="<?= esc('Cabut layanan ' . $rule['akad_name'] . '?') ?>"
                                            data-confirm-btn="Ya, Cabut"
                                            data-confirm-color="#dc2626"
                                        >
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="status" value="REVOKED">
                                            <button type="submit" class="inline-flex min-h-10 w-full cursor-pointer items-center justify-center gap-1 rounded-[10px] border-0 bg-err-bg px-3 text-xs font-semibold text-err-ink">
                                                <span class="ms-icon ms-icon-sm" aria-hidden="true">block</span>
                                                <span>Cabut</span>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>

<?php if ($canManage): ?>
    <!-- Add Period Dialog -->
    <dialog id="add-period-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,38rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="add-period-title">
        <div class="flex shrink-0 items-center justify-between gap-3 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
            <div class="min-w-0">
                <h2 id="add-period-title" class="text-base font-bold text-midnight">Tambah Periode <?= esc($displayMeta['label']) ?></h2>
                <p class="mt-0.5 text-xs text-slate-600">Periode dibuat sebagai Draf agar Anda dapat melengkapi daftar layanannya terlebih dahulu.</p>
            </div>
            <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
                <span class="ms-icon" aria-hidden="true">close</span>
            </button>
        </div>
        <form method="post" action="<?= site_url('master/periode') ?>" hx-boost="false" class="flex min-h-0 flex-1 flex-col">
            <?= csrf_field() ?>
            <input type="hidden" name="service_id" value="<?= (int) $activeService['id'] ?>">
            <div class="min-h-0 flex-1 space-y-3.5 overflow-y-auto p-5">
                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <div>
                        <label for="per_code" class="mb-1 block text-xs font-semibold text-midnight">Kode Periode *</label>
                        <input type="text" id="per_code" name="code" class="<?= $inputTw ?>" value="<?= esc(old('code')) ?>" placeholder="<?= esc($displayMeta['sample_code']) ?>" required>
                    </div>
                    <div>
                        <label for="per_year" class="mb-1 block text-xs font-semibold text-midnight">Tahun Masehi *</label>
                        <input type="number" id="per_year" name="gregorian_year" class="<?= $inputTw ?>" min="2020" max="2100" value="<?= esc(old('gregorian_year', date('Y'))) ?>" required>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="per_name" class="mb-1 block text-xs font-semibold text-midnight">Nama Periode *</label>
                        <input type="text" id="per_name" name="name" class="<?= $inputTw ?>" value="<?= esc(old('name')) ?>" placeholder="<?= esc($displayMeta['sample_period']) ?>" required>
                    </div>
                    <div>
                        <label for="per_hijri" class="mb-1 block text-xs font-semibold text-midnight">Label Hijriah (opsional)</label>
                        <input type="text" id="per_hijri" name="hijri_label" class="<?= $inputTw ?>" value="<?= esc(old('hijri_label')) ?>" placeholder="1448 H">
                    </div>
                    <div>
                        <label for="per_close" class="mb-1 block text-xs font-semibold text-midnight">Batas Tutup (opsional)</label>
                        <input type="date" id="per_close" name="closing_at" class="<?= $inputTw ?>" value="<?= esc(old('closing_at')) ?>">
                    </div>
                    <div>
                        <label for="per_start" class="mb-1 block text-xs font-semibold text-midnight">Tanggal Mulai *</label>
                        <input type="date" id="per_start" name="starts_at" class="<?= $inputTw ?>" value="<?= esc(old('starts_at')) ?>" required>
                    </div>
                    <div>
                        <label for="per_end" class="mb-1 block text-xs font-semibold text-midnight">Tanggal Akhir *</label>
                        <input type="date" id="per_end" name="ends_at" class="<?= $inputTw ?>" value="<?= esc(old('ends_at')) ?>" required>
                    </div>
                </div>
            </div>
            <div class="flex shrink-0 justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white/60 px-5 py-3.5">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Periode</button>
            </div>
        </form>
    </dialog>

    <?php if ($selectedPeriod !== null): ?>
        <!-- Edit Selected Period Dialog -->
        <dialog id="edit-period-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,38rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="edit-period-title">
            <div class="flex shrink-0 items-center justify-between gap-3 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
                <div class="min-w-0">
                    <h2 id="edit-period-title" class="text-base font-bold text-midnight">Edit Periode <?= esc($selectedPeriod['code']) ?></h2>
                    <p class="mt-0.5 text-xs text-slate-600">Program: <?= esc($displayMeta['label']) ?></p>
                </div>
                <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
                    <span class="ms-icon" aria-hidden="true">close</span>
                </button>
            </div>
            <form method="post" action="<?= site_url('master/periode/' . (int) $selectedPeriod['id'] . '/update') ?>" hx-boost="false" class="flex min-h-0 flex-1 flex-col">
                <?= csrf_field() ?>
                <div class="min-h-0 flex-1 space-y-3.5 overflow-y-auto p-5">
                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="eper_name" class="mb-1 block text-xs font-semibold text-midnight">Nama Periode *</label>
                            <input type="text" id="eper_name" name="name" class="<?= $inputTw ?>" value="<?= esc($selectedPeriod['name']) ?>" required>
                        </div>
                        <div>
                            <label for="eper_year" class="mb-1 block text-xs font-semibold text-midnight">Tahun Masehi *</label>
                            <input type="number" id="eper_year" name="gregorian_year" class="<?= $inputTw ?>" min="2020" max="2100" value="<?= (int) $selectedPeriod['gregorian_year'] ?>" required>
                        </div>
                        <div>
                            <label for="eper_hijri" class="mb-1 block text-xs font-semibold text-midnight">Label Hijriah (opsional)</label>
                            <input type="text" id="eper_hijri" name="hijri_label" class="<?= $inputTw ?>" value="<?= esc((string) ($selectedPeriod['hijri_label'] ?? '')) ?>" placeholder="1447 H">
                        </div>
                        <div>
                            <label for="eper_start" class="mb-1 block text-xs font-semibold text-midnight">Tanggal Mulai *</label>
                            <input type="date" id="eper_start" name="starts_at" class="<?= $inputTw ?>" value="<?= esc($selectedPeriod['starts_at']) ?>" required>
                        </div>
                        <div>
                            <label for="eper_end" class="mb-1 block text-xs font-semibold text-midnight">Tanggal Akhir *</label>
                            <input type="date" id="eper_end" name="ends_at" class="<?= $inputTw ?>" value="<?= esc($selectedPeriod['ends_at']) ?>" required>
                        </div>
                        <div>
                            <label for="eper_close" class="mb-1 block text-xs font-semibold text-midnight">Batas Tutup (opsional)</label>
                            <input type="date" id="eper_close" name="closing_at" class="<?= $inputTw ?>" value="<?= esc((string) ($selectedPeriod['closing_at'] ?? '')) ?>">
                        </div>
                        <div>
                            <label for="eper_status" class="mb-1 block text-xs font-semibold text-midnight">Status</label>
                            <select id="eper_status" name="status" class="<?= $selectTw ?>">
                                <option value="DRAFT" <?= $selectedPeriod['status'] === 'DRAFT' ? 'selected' : '' ?>>Draf</option>
                                <option value="OPEN" <?= $selectedPeriod['status'] === 'OPEN' ? 'selected' : '' ?>>Dibuka</option>
                                <option value="CLOSED" <?= $selectedPeriod['status'] === 'CLOSED' ? 'selected' : '' ?>>Ditutup</option>
                                <option value="ARCHIVED" <?= $selectedPeriod['status'] === 'ARCHIVED' ? 'selected' : '' ?>>Diarsipkan</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="flex shrink-0 justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white/60 px-5 py-3.5">
                    <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Perubahan</button>
                </div>
            </form>
        </dialog>

        <!-- Add Service / Akad Rule Dialog -->
        <dialog id="add-akad-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,38rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="add-akad-title">
            <div class="flex shrink-0 items-center justify-between gap-3 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
                <div class="min-w-0">
                    <h2 id="add-akad-title" class="text-base font-bold text-midnight">Tambah Layanan <?= esc($displayMeta['label']) ?></h2>
                    <p class="mt-0.5 text-xs text-slate-600">Periode: <?= esc($selectedPeriod['name']) ?></p>
                </div>
                <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
                    <span class="ms-icon" aria-hidden="true">close</span>
                </button>
            </div>
            <form method="post" action="<?= site_url('master/periode/' . (int) $selectedPeriod['id'] . '/akad') ?>" hx-boost="false" class="flex min-h-0 flex-1 flex-col" data-percent-bps-form="1">
                <?= csrf_field() ?>
                <div class="min-h-0 flex-1 space-y-3.5 overflow-y-auto p-5">
                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                        <div>
                            <label for="akad_code" class="mb-1 block text-xs font-semibold text-midnight">Kode Layanan *</label>
                            <input type="text" id="akad_code" name="akad_code" class="<?= $inputTw ?>" placeholder="ZAKAT_PROFESI" required>
                            <p class="mt-1 text-[0.7rem] text-slate-500">Kode sama otomatis membuat versi baru.</p>
                        </div>
                        <div>
                            <label for="akad_name" class="mb-1 block text-xs font-semibold text-midnight">Nama Layanan *</label>
                            <input type="text" id="akad_name" name="akad_name" class="<?= $inputTw ?>" placeholder="<?= esc($displayMeta['sample_service']) ?>" required>
                        </div>
                        <div>
                            <label for="default_laz_percent" class="mb-1 block text-xs font-semibold text-midnight">Porsi LAZ (%) *</label>
                            <div class="relative flex items-center">
                                <input type="text" inputmode="decimal" id="default_laz_percent" name="default_laz_percent" class="<?= $inputTw ?> pr-9" value="12,5" placeholder="Mis. 12,5" data-percent-input="1" required>
                                <span class="pointer-events-none absolute right-3 text-sm font-bold text-slate-500">%</span>
                            </div>
                            <p class="mt-1 text-[0.7rem] font-medium text-slate-600" data-percent-preview="1">Kembali ke Mitra: 87,5% · 1.250 bps</p>
                        </div>
                        <div>
                            <label for="effective_from" class="mb-1 block text-xs font-semibold text-midnight">Efektif Mulai *</label>
                            <input type="date" id="effective_from" name="effective_from" class="<?= $inputTw ?>" value="<?= esc($selectedPeriod['starts_at']) ?>" required>
                        </div>
                        <div class="sm:col-span-2">
                            <label for="policy_ref" class="mb-1 block text-xs font-semibold text-midnight">Referensi SK / Kebijakan (opsional)</label>
                            <input type="text" id="policy_ref" name="policy_ref" class="<?= $inputTw ?>" placeholder="Nomor atau catatan kebijakan">
                        </div>
                    </div>
                    <div class="space-y-2 rounded-xl border border-cool-gray bg-cloud-white/70 p-3.5 text-xs">
                        <label class="flex cursor-pointer items-center gap-2.5">
                            <input type="checkbox" name="allow_admin_override" value="1" class="h-4 w-4 rounded accent-royal-blue" checked>
                            <span class="font-medium text-midnight">Izinkan penyesuaian khusus oleh Admin berizin</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2.5">
                            <input type="checkbox" name="requires_return_account" value="1" class="h-4 w-4 rounded accent-royal-blue">
                            <span class="font-medium text-midnight">Wajibkan rekening pengembalian mitra</span>
                        </label>
                    </div>
                </div>
                <div class="flex shrink-0 justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white/60 px-5 py-3.5">
                    <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Layanan</button>
                </div>
            </form>
        </dialog>

        <!-- Edit Service / Akad Dialogs -->
        <?php foreach ($rules as $rule): ?>
            <?php
            $rid      = (int) $rule['id'];
            $bps      = (int) ($rule['default_laz_bps'] ?? 0);
            $retBps   = max(0, 10000 - $bps);
            $pctInput = FinancialCalculator::formatBpsInput($bps);
            ?>
            <dialog id="edit-akad-<?= $rid ?>" class="app-dialog mpz-quick-dialog w-[min(94vw,38rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="edit-akad-title-<?= $rid ?>">
                <div class="flex shrink-0 items-center justify-between gap-3 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
                    <div class="min-w-0">
                        <h2 id="edit-akad-title-<?= $rid ?>" class="text-base font-bold text-midnight">Edit <?= esc($rule['akad_name']) ?></h2>
                        <p class="mt-0.5 font-mono text-xs text-slate-600"><?= esc($rule['akad_code']) ?> · v<?= (int) $rule['version'] ?></p>
                    </div>
                    <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
                        <span class="ms-icon" aria-hidden="true">close</span>
                    </button>
                </div>
                <form method="post" action="<?= site_url('master/akad/' . $rid . '/update') ?>" hx-boost="false" class="flex min-h-0 flex-1 flex-col" data-percent-bps-form="1">
                    <?= csrf_field() ?>
                    <div class="min-h-0 flex-1 space-y-3.5 overflow-y-auto p-5">
                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="eakad_name_<?= $rid ?>" class="mb-1 block text-xs font-semibold text-midnight">Nama Layanan *</label>
                                <input type="text" id="eakad_name_<?= $rid ?>" name="akad_name" class="<?= $inputTw ?>" value="<?= esc($rule['akad_name']) ?>" required>
                            </div>
                            <div>
                                <label for="eakad_pct_<?= $rid ?>" class="mb-1 block text-xs font-semibold text-midnight">Porsi LAZ (%) *</label>
                                <div class="relative flex items-center">
                                    <input type="text" inputmode="decimal" id="eakad_pct_<?= $rid ?>" name="default_laz_percent" class="<?= $inputTw ?> pr-9" value="<?= esc($pctInput) ?>" data-percent-input="1" required>
                                    <span class="pointer-events-none absolute right-3 text-sm font-bold text-slate-500">%</span>
                                </div>
                                <p class="mt-1 text-[0.7rem] font-medium text-slate-600" data-percent-preview="1">
                                    Kembali ke Mitra: <?= esc(mpz_bps_label($retBps)) ?> · <?= number_format($bps, 0, ',', '.') ?> bps
                                </p>
                            </div>
                            <div>
                                <label for="eakad_eff_<?= $rid ?>" class="mb-1 block text-xs font-semibold text-midnight">Efektif Mulai *</label>
                                <input type="date" id="eakad_eff_<?= $rid ?>" name="effective_from" class="<?= $inputTw ?>" value="<?= esc($rule['effective_from']) ?>" required>
                            </div>
                            <div class="sm:col-span-2">
                                <label for="eakad_ref_<?= $rid ?>" class="mb-1 block text-xs font-semibold text-midnight">Referensi SK / Kebijakan (opsional)</label>
                                <input type="text" id="eakad_ref_<?= $rid ?>" name="policy_ref" class="<?= $inputTw ?>" value="<?= esc((string) ($rule['policy_ref'] ?? '')) ?>">
                            </div>
                        </div>
                        <div class="space-y-2 rounded-xl border border-cool-gray bg-cloud-white/70 p-3.5 text-xs">
                            <label class="flex cursor-pointer items-center gap-2.5">
                                <input type="checkbox" name="allow_admin_override" value="1" class="h-4 w-4 rounded accent-royal-blue" <?= (int) ($rule['allow_admin_override'] ?? 0) === 1 ? 'checked' : '' ?>>
                                <span class="font-medium text-midnight">Izinkan penyesuaian khusus oleh Admin berizin</span>
                            </label>
                            <label class="flex cursor-pointer items-center gap-2.5">
                                <input type="checkbox" name="requires_return_account" value="1" class="h-4 w-4 rounded accent-royal-blue" <?= (int) ($rule['requires_return_account'] ?? 0) === 1 ? 'checked' : '' ?>>
                                <span class="font-medium text-midnight">Wajibkan rekening pengembalian mitra</span>
                            </label>
                        </div>
                    </div>
                    <div class="flex shrink-0 justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white/60 px-5 py-3.5">
                        <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                        <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Perubahan</button>
                    </div>
                </form>
            </dialog>
        <?php endforeach; ?>
    <?php endif; ?>
<?php endif; ?>

<?php if ($canActRule && $selectedPeriod !== null): ?>
    <!-- Period Status Dialog -->
    <dialog id="period-status-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,26rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="pstatus-title">
        <div class="flex shrink-0 items-center justify-between gap-3 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
            <h2 id="pstatus-title" class="text-base font-bold text-midnight">Status <?= esc($selectedPeriod['code']) ?></h2>
            <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
                <span class="ms-icon" aria-hidden="true">close</span>
            </button>
        </div>
        <form method="post" action="<?= site_url('master/periode/' . (int) $selectedPeriod['id'] . '/status') ?>" hx-boost="false" class="space-y-4 p-5">
            <?= csrf_field() ?>
            <div>
                <label for="psel-main" class="mb-1 block text-xs font-semibold text-midnight">Status Baru</label>
                <select id="psel-main" name="status" class="<?= $selectTw ?>">
                    <option value="DRAFT" <?= $selectedPeriod['status'] === 'DRAFT' ? 'selected' : '' ?>>Draf</option>
                    <option value="OPEN" <?= $selectedPeriod['status'] === 'OPEN' ? 'selected' : '' ?>>Dibuka</option>
                    <option value="CLOSED" <?= $selectedPeriod['status'] === 'CLOSED' ? 'selected' : '' ?>>Ditutup</option>
                    <option value="ARCHIVED" <?= $selectedPeriod['status'] === 'ARCHIVED' ? 'selected' : '' ?>>Diarsipkan</option>
                </select>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Status</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
<?= $this->endSection() ?>
