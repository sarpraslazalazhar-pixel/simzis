<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
use App\Libraries\CollectionPolicy as Policy;

$todayHijri   = is_array($todayHijri ?? null) ? $todayHijri : null;
$servicesList = is_array($services ?? null) ? $services : [];
$akadsList    = is_array($allAkads ?? null) ? $allAkads : [];
$groups       = is_array($groups ?? null) ? $groups : [];
$segmentTypes = is_array($segmentTypes ?? null) ? $segmentTypes : ['REGULAR' => 'Reguler (Loyal)', 'MOMENTUM' => 'Momentum (Musiman)'];

$inputTw = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';

$scheduleMeta = static function (string $code, bool $isSystem): array {
    return match (strtoupper($code)) {
        'RAMADAN' => ['label' => 'Bulan Ramadan (Hijriah)', 'tone' => 'bg-emerald-100 text-emerald-900'],
        'QURBAN'  => ['label' => "Dzulqa'dah & Dzulhijjah", 'tone' => 'bg-amber-100 text-amber-900'],
        'ZISWAF'  => ['label' => 'Sepanjang Tahun (Hijriah)', 'tone' => 'bg-blue-100 text-blue-900'],
        default   => ['label' => $isSystem ? 'Otomatis Hijriah' : 'Sepanjang Tahun (Aktif)', 'tone' => 'bg-slate-100 text-slate-700'],
    };
};

$groupBadge = static fn (string $g): string => match ($g) {
    'ZAKAT'       => 'bg-emerald-100 text-emerald-900',
    'INFAK'       => 'bg-blue-100 text-blue-900',
    'WAKAF'       => 'bg-violet-100 text-violet-900',
    'KEMANUSIAAN' => 'bg-rose-100 text-rose-900',
    default       => 'bg-amber-100 text-amber-900',
};
?>
<div class="mx-auto max-w-7xl space-y-5">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Data Layanan</h1>
            <p class="mt-0.5 text-sm text-slate-600">Kelola database layanan penghimpunan (ZISWAF, Amaliyah Ramadan, Amaliyah Qurban, dan layanan tambahan) beserta relasi akadnya.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="<?= site_url('master/akad') ?>" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">account_tree</span>
                <span>Data Akad</span>
            </a>
            <?php if ($canManage): ?>
                <button type="button" data-dialog-open="add-service-dialog" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card hover:bg-royal-blue-hover">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                    <span>Tambah Layanan</span>
                </button>
            <?php endif; ?>
        </div>
    </header>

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
                        3 layanan inti (ZISWAF, Amaliyah Ramadan, Amaliyah Qurban) mengikuti jadwal bulan Hijriah Kemenag RI; layanan tambahan baru aktif sepanjang tahun selama statusnya Aktif.
                        <a href="<?= site_url('master/akad?tab=hijri') ?>" class="font-semibold text-royal-blue hover:underline">Kelola Kalender Hijriah &rarr;</a>
                    </p>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Total Layanan</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-midnight"><?= (int) ($stats['total'] ?? 0) ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Layanan Aktif</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-700"><?= (int) ($stats['active'] ?? 0) ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Reguler (Loyal)</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-royal-blue"><?= (int) ($stats['regular'] ?? 0) ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Momentum (Musiman)</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-amber-700"><?= (int) ($stats['momentum'] ?? 0) ?></p>
        </article>
    </section>

    <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead class="bg-table-head text-xs font-bold uppercase tracking-wide text-slate-600">
                    <tr>
                        <th class="px-5 py-3">Kode</th>
                        <th class="px-4 py-3">Nama Layanan</th>
                        <th class="px-4 py-3">Kelompok (Dashboard)</th>
                        <th class="px-4 py-3">Jadwal Transaksi</th>
                        <th class="px-4 py-3 text-center">Akad Terkait</th>
                        <th class="px-4 py-3 text-center">Transaksi</th>
                        <th class="px-4 py-3">Status</th>
                        <?php if ($canManage): ?>
                            <th class="px-5 py-3 text-right">Aksi</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-cool-gray/80">
                    <?php foreach ($servicesList as $svc): ?>
                        <?php
                        $sid       = (int) $svc['id'];
                        $code      = strtoupper((string) ($svc['code'] ?? ''));
                        $isActive  = (int) ($svc['is_active'] ?? 0) === 1;
                        $isSystem  = (int) ($svc['is_system'] ?? 0) === 1;
                        $seg       = (string) ($svc['segment_type'] ?? 'REGULAR');
                        $sched     = $scheduleMeta($code, $isSystem);
                        $isNow     = $todayHijri !== null && ($todayHijri['default_service'] ?? '') === $code;
                        ?>
                        <tr class="hover:bg-row-hover">
                            <td class="whitespace-nowrap px-5 py-3.5 font-mono text-xs font-semibold text-slate-700">
                                <div><?= esc($code) ?></div>
                                <?php if ($isSystem): ?>
                                    <span class="mt-0.5 inline-block rounded bg-slate-100 px-1.5 py-0.5 font-sans text-[0.65rem] font-semibold text-slate-600">Inti</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <p class="font-semibold text-midnight"><?= esc($svc['name']) ?></p>
                                    <?php if ($isNow): ?>
                                        <span class="rounded-full bg-royal-blue px-2 py-0.5 text-[0.65rem] font-bold text-white">Bulan Ini</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (! empty($svc['description'])): ?>
                                    <p class="mt-0.5 text-xs text-slate-500"><?= esc($svc['description']) ?></p>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $seg === 'MOMENTUM' ? 'bg-amber-100 text-amber-900' : 'bg-emerald-100 text-emerald-900' ?>">
                                    <?= esc($segmentTypes[$seg] ?? $seg) ?>
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= esc($sched['tone']) ?>"><?= esc($sched['label']) ?></span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-center">
                                <?php if ($canManage): ?>
                                    <button type="button" data-dialog-open="manage-service-akads-<?= $sid ?>" class="inline-flex min-h-8 cursor-pointer items-center gap-1 rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue hover:bg-blue-100" title="Kelola daftar akad layanan ini">
                                        <span><?= (int) ($svc['akad_count'] ?? 0) ?> akad</span>
                                        <span class="ms-icon" style="font-size:0.9rem;" aria-hidden="true">tune</span>
                                    </button>
                                <?php else: ?>
                                    <span class="text-xs font-bold tabular-nums text-slate-700"><?= (int) ($svc['akad_count'] ?? 0) ?> akad</span>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-center text-xs font-bold tabular-nums text-slate-700">
                                <?= (int) ($svc['deposit_count'] ?? 0) ?>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5"><?= mpz_badge_html($isActive ? 'ACTIVE' : 'INACTIVE') ?></td>
                            <?php if ($canManage): ?>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button" data-dialog-open="manage-service-akads-<?= $sid ?>" class="inline-flex h-9 cursor-pointer items-center gap-1 rounded-lg border border-royal-blue/30 bg-soft-blue px-2.5 text-xs font-semibold text-royal-blue hover:bg-blue-100" title="Kelola Akad">
                                            <span class="ms-icon ms-icon-sm" aria-hidden="true">checklist</span>
                                            <span class="hidden md:inline">Kelola Akad</span>
                                        </button>
                                        <button type="button" data-dialog-open="edit-service-<?= $sid ?>" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-warn-bg text-warn-ink hover:bg-amber-200" title="Edit"><span class="ms-icon ms-icon-sm">edit</span></button>
                                        <form method="post" action="<?= site_url('master/layanan/' . $sid . '/toggle') ?>" class="inline" data-confirm="<?= esc(($isActive ? 'Nonaktifkan' : 'Aktifkan') . ' layanan ' . $svc['name'] . '?') ?>" data-confirm-btn="Ya, Ubah">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100" title="<?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>"><span class="ms-icon ms-icon-sm"><?= $isActive ? 'pause' : 'play_arrow' ?></span></button>
                                        </form>
                                        <?php if (! $isSystem): ?>
                                            <form method="post" action="<?= site_url('master/layanan/' . $sid . '/hapus') ?>" class="inline" data-confirm="<?= esc('Hapus layanan ' . $svc['name'] . '?') ?>" data-confirm-btn="Ya, Hapus">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-err-bg text-err-ink hover:bg-red-200" title="Hapus"><span class="ms-icon ms-icon-sm">delete</span></button>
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
    </section>
</div>

<?php if ($canManage): ?>
    <?php foreach ($servicesList as $svc): ?>
        <?php
        $sid         = (int) $svc['id'];
        $code        = strtoupper((string) ($svc['code'] ?? ''));
        $assignedSet = array_flip($svc['akad_ids'] ?? []);
        ?>
        <dialog id="manage-service-akads-<?= $sid ?>" class="app-dialog mpz-quick-dialog w-[min(94vw,40rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="svc-akads-title-<?= $sid ?>">
            <div class="flex shrink-0 items-center justify-between gap-3 border-b border-cool-gray px-5 py-4">
                <div class="min-w-0">
                    <h2 id="svc-akads-title-<?= $sid ?>" class="truncate text-base font-bold text-midnight">Kelola Akad — <?= esc($svc['name']) ?></h2>
                    <p class="mt-0.5 text-xs text-slate-600">Centang jenis akad yang muncul saat MPZ memilih layanan ini pada Form Input Setoran.</p>
                </div>
                <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup"><span class="ms-icon">close</span></button>
            </div>
            <form method="post" action="<?= site_url('master/layanan/' . $sid . '/akad') ?>" class="flex min-h-0 flex-1 flex-col" data-region-units-form="1">
                <?= csrf_field() ?>
                <div class="min-h-0 flex-1 space-y-3 overflow-y-auto p-5">
                    <?php if ($akadsList === []): ?>
                        <p class="py-8 text-center text-sm text-slate-500">Belum ada data akad terdaftar.</p>
                    <?php else: ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <input type="search" class="<?= $inputTw ?> sm:flex-1" placeholder="Cari nama, kode, atau pilar akad..." data-region-unit-search="1">
                            <span class="rounded-full bg-soft-blue px-3 py-1 text-xs font-bold tabular-nums text-royal-blue"><span data-region-unit-count="1"><?= count($assignedSet) ?></span> dipilih</span>
                        </div>
                        <div class="max-h-80 divide-y divide-cool-gray/70 overflow-y-auto rounded-xl border border-cool-gray bg-white">
                            <?php foreach ($akadsList as $ak): ?>
                                <?php
                                $aid       = (int) $ak['id'];
                                $akCode    = strtoupper((string) ($ak['code'] ?? ''));
                                $isFitrah  = $akCode === 'ZAKAT_FITRAH';
                                $lockedOut = $isFitrah && $code !== 'RAMADAN';
                                $checked   = ! $lockedOut && isset($assignedSet[$aid]);
                                $gc        = (string) ($ak['group_code'] ?? 'INFAK');
                                $searchTxt = mb_strtolower(trim(($ak['name'] ?? '') . ' ' . $akCode . ' ' . ($groups[$gc] ?? $gc)));
                                ?>
                                <label
                                    class="flex items-center gap-3 px-3.5 py-2.5 text-sm transition-colors <?= $lockedOut ? 'cursor-not-allowed bg-slate-50 opacity-60' : ('cursor-pointer hover:bg-row-hover ' . ($checked ? 'bg-soft-blue/40' : '')) ?>"
                                    data-region-unit-item="1"
                                    data-search="<?= esc($searchTxt) ?>"
                                >
                                    <input type="checkbox" name="akad_ids[]" value="<?= $aid ?>" class="h-4 w-4 shrink-0 accent-royal-blue" <?= $checked ? 'checked' : '' ?> <?= $lockedOut ? 'disabled' : '' ?> data-region-unit-check="1">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-semibold text-midnight"><?= esc($ak['name']) ?></span>
                                            <span class="rounded-full px-2 py-0.5 text-[0.68rem] font-bold <?= esc($groupBadge($gc)) ?>"><?= esc($groups[$gc] ?? $gc) ?></span>
                                            <?php if ((int) ($ak['is_active'] ?? 1) !== 1): ?>
                                                <span class="rounded-full bg-err-bg px-2 py-0.5 text-[0.68rem] font-semibold text-err-ink">Nonaktif</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                            <span class="font-mono"><?= esc($akCode) ?></span>
                                            <?php if ($lockedOut): ?>
                                                <span class="font-semibold text-amber-800">Khusus layanan Amaliyah Ramadan</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="flex shrink-0 items-center justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white px-5 py-3.5">
                    <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Akad Layanan</button>
                </div>
            </form>
        </dialog>

        <dialog id="edit-service-<?= $sid ?>" class="app-dialog mpz-quick-dialog w-[min(94vw,34rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="edit-svc-title-<?= $sid ?>">
            <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
                <h2 id="edit-svc-title-<?= $sid ?>" class="text-base font-bold text-midnight">Edit Layanan: <?= esc($code) ?></h2>
                <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup"><span class="ms-icon">close</span></button>
            </div>
            <form method="post" action="<?= site_url('master/layanan/' . $sid . '/update') ?>" class="space-y-4 p-5">
                <?= csrf_field() ?>
                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Nama Layanan *</label>
                        <input type="text" name="name" class="<?= $inputTw ?>" value="<?= esc($svc['name']) ?>" maxlength="120" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Kelompok Layanan *</label>
                        <select name="segment_type" class="<?= $inputTw ?>" required>
                            <?php foreach ($segmentTypes as $sk => $sl): ?>
                                <option value="<?= esc($sk) ?>" <?= ($svc['segment_type'] ?? 'REGULAR') === $sk ? 'selected' : '' ?>><?= esc($sl) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="mt-1 text-[0.7rem] text-slate-500">Menentukan klasifikasi Loyal vs Momentum di Dashboard.</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Urutan</label>
                        <input type="number" name="sort_order" class="<?= $inputTw ?>" value="<?= (int) ($svc['sort_order'] ?? 0) ?>">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Deskripsi</label>
                        <textarea name="description" rows="2" class="<?= $inputTw ?>"><?= esc((string) ($svc['description'] ?? '')) ?></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                    <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan</button>
                </div>
            </form>
        </dialog>
    <?php endforeach; ?>

    <dialog id="add-service-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,38rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="add-svc-title">
        <div class="flex shrink-0 items-center justify-between border-b border-cool-gray px-5 py-4">
            <h2 id="add-svc-title" class="text-base font-bold text-midnight">Tambah Layanan Baru</h2>
            <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup"><span class="ms-icon">close</span></button>
        </div>
        <form method="post" action="<?= site_url('master/layanan') ?>" class="flex min-h-0 flex-1 flex-col" data-region-units-form="1">
            <?= csrf_field() ?>
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5">
                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Kode Layanan *</label>
                        <input type="text" name="code" class="<?= $inputTw ?> font-mono uppercase" placeholder="AMALIYAH_MUHARRAM" maxlength="40" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Urutan</label>
                        <input type="number" name="sort_order" class="<?= $inputTw ?>" value="40">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Nama Layanan *</label>
                        <input type="text" name="name" class="<?= $inputTw ?>" placeholder="Contoh: Amaliyah Muharram / Program Kemanusiaan" maxlength="120" required>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Kelompok Layanan (Dashboard) *</label>
                        <select name="segment_type" class="<?= $inputTw ?>" required>
                            <?php foreach ($segmentTypes as $sk => $sl): ?>
                                <option value="<?= esc($sk) ?>"><?= esc($sl) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="mt-1 text-[0.7rem] text-slate-500">Layanan tambahan baru otomatis aktif sepanjang tahun selama berstatus Aktif.</p>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Deskripsi</label>
                        <textarea name="description" rows="2" class="<?= $inputTw ?>" placeholder="Keterangan singkat ruang lingkup layanan"></textarea>
                    </div>
                </div>

                <?php if ($akadsList !== []): ?>
                    <div class="space-y-2 border-t border-cool-gray/80 pt-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label class="text-xs font-bold uppercase tracking-wide text-slate-600">Pilih Akad Awal (Opsional)</label>
                            <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><span data-region-unit-count="1">0</span> dipilih</span>
                        </div>
                        <input type="search" class="<?= $inputTw ?>" placeholder="Cari akad..." data-region-unit-search="1">
                        <div class="max-h-48 divide-y divide-cool-gray/70 overflow-y-auto rounded-xl border border-cool-gray bg-white">
                            <?php foreach ($akadsList as $ak): ?>
                                <?php
                                $aid      = (int) $ak['id'];
                                $akCode   = strtoupper((string) ($ak['code'] ?? ''));
                                $isFitrah = $akCode === 'ZAKAT_FITRAH';
                                $gc       = (string) ($ak['group_code'] ?? 'INFAK');
                                $searchTx = mb_strtolower(trim(($ak['name'] ?? '') . ' ' . $akCode . ' ' . ($groups[$gc] ?? $gc)));
                                ?>
                                <label class="flex items-center gap-2.5 px-3 py-2 text-xs <?= $isFitrah ? 'cursor-not-allowed bg-slate-50 opacity-60' : 'cursor-pointer hover:bg-row-hover' ?>" data-region-unit-item="1" data-search="<?= esc($searchTx) ?>">
                                    <input type="checkbox" name="akad_ids[]" value="<?= $aid ?>" class="h-4 w-4 shrink-0 accent-royal-blue" <?= $isFitrah ? 'disabled' : '' ?> data-region-unit-check="1">
                                    <span class="font-semibold text-midnight"><?= esc($ak['name']) ?></span>
                                    <span class="rounded-full px-2 py-0.5 text-[0.65rem] font-bold <?= esc($groupBadge($gc)) ?>"><?= esc($groups[$gc] ?? $gc) ?></span>
                                    <?php if ($isFitrah): ?>
                                        <span class="text-[0.65rem] text-amber-800">(Khusus Ramadan)</span>
                                    <?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="flex shrink-0 justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white px-5 py-3.5">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Layanan</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
<?= $this->endSection() ?>
