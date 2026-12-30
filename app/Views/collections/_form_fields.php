<?php
use App\Libraries\CollectionPolicy as Policy;
use App\Libraries\HijriCalendar;

$row                = $row ?? null;
$formOrigin         = $formOrigin ?? 'standalone';
$initialRows        = $initialRows ?? [];
$canOverrideService = ! empty($canOverrideService);
$hijriCfg           = is_array($hijriConfig ?? null) && $hijriConfig !== [] ? $hijriConfig : HijriCalendar::clientConfig();
$defaultDate        = (string) old('deposit_date', $row['deposit_date'] ?? date('Y-m-d'));
$dateHijri          = HijriCalendar::seasonForDate($defaultDate);
$overrideChecked    = $canOverrideService && (string) old('manual_service_override', '') === '1';

$unitSelected = (int) old('unit_id', $row['unit_id'] ?? (count($units) === 1 ? $units[0]['id'] : 0));
$defaultSvc   = isset($services[$dateHijri['default_service']]) ? $dateHijri['default_service'] : (string) (array_key_first($services) ?? 'ZISWAF');
$svcSelected  = (string) old('service', $row['service_code'] ?? $defaultSvc);
if (! isset($services[$svcSelected])) {
    $svcSelected = $defaultSvc;
}
$hijriToneCls = match ($dateHijri['season']) {
    'RAMADAN' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
    'QURBAN'  => 'border-amber-200 bg-amber-50 text-amber-900',
    default   => 'border-blue-200 bg-blue-50 text-blue-900',
};
$channelSelected = (string) old('channel', $row['channel'] ?? 'LAZ');
if (! in_array($channelSelected, ['LAZ', 'MPZ'], true)) {
    $channelSelected = 'LAZ';
}
$actionPath = $row ? 'penghimpunan/' . (int) $row['id'] . '/edit' : 'penghimpunan/input';
$oldItems   = old('items');
$seedRows   = is_array($oldItems) && $oldItems !== [] ? array_values($oldItems) : $initialRows;

$campaignsListJs = [];
foreach (($campaigns ?? []) as $cp) {
    $campaignsListJs[] = [
        'id'             => (int) $cp['id'],
        'name'           => (string) $cp['name'],
        'service_code'   => strtoupper(trim((string) ($cp['service_code'] ?? ''))),
        'akad_item_code' => strtoupper(trim((string) ($cp['akad_item_code'] ?? ''))),
        'akad_group'     => strtoupper(trim((string) ($cp['akad_group'] ?? ''))),
        'status'         => strtoupper(trim((string) ($cp['status'] ?? 'ACTIVE'))),
    ];
}

$serviceItemsJs        = [];
$serviceItemsGroupedJs = [];
foreach (array_keys($services) as $svcCodeKey) {
    $normCode                         = strtoupper((string) $svcCodeKey);
    $serviceItemsJs[$normCode]        = $normCode === 'QURBAN' ? Policy::ANIMALS : Policy::items($normCode);
    $serviceItemsGroupedJs[$normCode] = Policy::itemsGrouped($normCode);
}

$cfg = [
    'serviceItems'        => $serviceItemsJs,
    'serviceItemsGrouped' => $serviceItemsGroupedJs,
    'campaigns'           => $campaignsListJs,
    'catalog' => array_map(static fn (array $c): array => [
        'id'         => (int) $c['id'],
        'animal'     => (string) $c['animal'],
        'zone'       => (string) $c['zone'],
        'variant'    => (string) $c['variant'],
        'unit_label' => (string) $c['unit_label'],
        'price_rp'   => (int) $c['price_rp'],
    ], $catalog),
    'initialRows'        => $seedRows,
    'hijri'              => $hijriCfg,
    'canOverrideService' => $canOverrideService,
    'isEdit'             => $row !== null,
];

$inputTw  = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$selectTw = 'h-11 w-full rounded-[10px] border border-slate-300 bg-white pl-3 pr-8 text-sm text-midnight hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
?>
<form
    id="deposit-form"
    method="post"
    action="<?= site_url($actionPath) ?>"
    enctype="multipart/form-data"
    hx-boost="false"
    class="flex min-h-0 flex-1 flex-col"
    data-deposit-form-v2="1"
    data-config="<?= esc(json_encode($cfg, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE), 'attr') ?>"
    data-confirm="Simpan setoran ini ke antrean Verifikasi Setoran?"
    data-confirm-btn="Ya, Simpan Setoran"
    data-confirm-color="#2563eb"
>
    <?= csrf_field() ?>
    <input type="hidden" name="submission_key" value="<?= bin2hex(random_bytes(16)) ?>">
    <input type="hidden" name="revision" value="<?= (int) ($row['revision'] ?? 0) ?>">
    <input type="hidden" name="form_origin" value="<?= esc($formOrigin) ?>">

    <div class="min-h-0 flex-1 space-y-4 overflow-y-auto <?= $formOrigin === 'history_popup' ? 'p-5' : '' ?>">
        <!-- Header Info -->
        <div class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5">
            <h3 class="mb-3 text-sm font-bold text-midnight">Informasi Setoran</h3>
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
                <div class="sm:col-span-2 lg:col-span-1">
                    <label for="dep_unit_id" class="mb-1 block text-xs font-semibold text-slate-700">Unit MPZ *</label>
                    <?php if (count($units) === 1): ?>
                        <input type="hidden" name="unit_id" value="<?= (int) $units[0]['id'] ?>">
                        <div class="flex min-h-11 items-center rounded-[10px] border border-slate-200 bg-slate-50 px-3.5 text-sm font-semibold text-midnight">
                            <?= esc(mpz_unit_label($units[0])) ?>
                        </div>
                    <?php else: ?>
                        <select id="dep_unit_id" name="unit_id" class="tw-select w-full" data-tom-select="1" data-placeholder="Cari atau pilih Unit MPZ..." required>
                            <option value="">Pilih Unit MPZ</option>
                            <?php foreach ($units as $u): ?>
                                <option value="<?= (int) $u['id'] ?>" <?= $unitSelected === (int) $u['id'] ? 'selected' : '' ?>>
                                    <?= esc(mpz_unit_label($u)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>

                <div>
                    <label for="dep_date" class="mb-1 block text-xs font-semibold text-slate-700">Tanggal Setor *</label>
                    <input
                        type="date"
                        id="dep_date"
                        name="deposit_date"
                        class="<?= $inputTw ?>"
                        value="<?= esc($defaultDate) ?>"
                        required
                    >
                    <p id="dep-hijri-info" class="mt-1.5 inline-flex flex-wrap items-center gap-1 rounded-lg border px-2.5 py-1 text-[0.7rem] font-semibold <?= esc($hijriToneCls) ?>">
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">calendar_month</span>
                        <span data-hijri-text="1"><?= esc($dateHijri['hijri_label'] . ' · ' . Policy::serviceLabel((string) $dateHijri['default_service'])) ?></span>
                    </p>
                </div>

                <div>
                    <label for="dep_service" class="mb-1 block text-xs font-semibold text-slate-700">Pilih Layanan *</label>
                    <select id="dep_service" name="service" class="<?= $selectTw ?>" required>
                        <?php foreach ($services as $key => $name): ?>
                            <?php
                            $isSeasonal    = in_array(strtoupper((string) $key), ['RAMADAN', 'QURBAN'], true);
                            $allowedOption = ! $isSeasonal || in_array($key, $dateHijri['allowed_services'], true);
                            $keepForEdit   = $row !== null && (string) ($row['service_code'] ?? '') === $key;
                            $disableOpt    = ! $allowedOption && ! $overrideChecked && ! $keepForEdit;
                            ?>
                            <option value="<?= esc($key) ?>" <?= $svcSelected === $key ? 'selected' : '' ?> <?= $disableOpt ? 'disabled' : '' ?>><?= esc($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($canOverrideService): ?>
                        <label class="mt-1.5 inline-flex cursor-pointer items-center gap-1.5 text-[0.72rem] font-medium text-slate-700">
                            <input type="checkbox" id="dep_manual_override" name="manual_service_override" value="1" class="h-3.5 w-3.5 accent-royal-blue" <?= $overrideChecked ? 'checked' : '' ?>>
                            <span>Override layanan manual (khusus Admin)</span>
                        </label>
                    <?php else: ?>
                        <p id="dep-service-hint" class="mt-1.5 text-[0.7rem] text-slate-500">Layanan inti mengikuti bulan Hijriah; layanan tambahan aktif sepanjang tahun.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div id="dep-channel-wrap" class="mt-3.5 <?= $svcSelected === 'QURBAN' ? '' : 'hidden' ?>">
                <span class="mb-1.5 block text-xs font-semibold text-slate-700">Jalur Penyaluran Qurban *</span>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue has-[:checked]:border-royal-blue has-[:checked]:bg-soft-blue has-[:checked]:text-royal-blue">
                        <input type="radio" name="channel" value="LAZ" class="h-4 w-4 accent-royal-blue" <?= $channelSelected === 'LAZ' ? 'checked' : '' ?> <?= $svcSelected === 'QURBAN' ? '' : 'disabled' ?>>
                        <span>Melalui LAZ (Katalog Resmi)</span>
                    </label>
                    <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue has-[:checked]:border-royal-blue has-[:checked]:bg-soft-blue has-[:checked]:text-royal-blue">
                        <input type="radio" name="channel" value="MPZ" class="h-4 w-4 accent-royal-blue" <?= $channelSelected === 'MPZ' ? 'checked' : '' ?> <?= $svcSelected === 'QURBAN' ? '' : 'disabled' ?>>
                        <span>Melalui MPZ (Harga &times; Ekor)</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Dynamic Repeatable Row Cards (matching screenshot layout) -->
        <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5" aria-label="Rincian akad dan setoran">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-cool-gray/80 pb-3.5">
                <div class="min-w-0">
                    <h3 class="text-base font-bold text-midnight">Rincian Akad / Item Setoran</h3>
                    <p class="mt-0.5 text-xs text-slate-600" id="dep-rows-subtitle">
                        Tambahkan item setoran dengan pilihan campaign (opsional), jenis akad, dan jumlah nominal penuh ke LAZ.
                    </p>
                </div>
                <button
                    type="button"
                    id="dep-add-row-btn"
                    class="inline-flex min-h-10 shrink-0 cursor-pointer items-center gap-1.5 rounded-[10px] border border-slate-200 bg-slate-100 px-3.5 text-xs font-semibold text-midnight transition-colors hover:border-royal-blue/40 hover:bg-soft-blue hover:text-royal-blue focus-visible:outline-2 focus-visible:outline-royal-blue"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                    <span>Tambah Baris</span>
                </button>
            </div>

            <div id="dep-rows-container" class="mt-3.5 space-y-3"></div>

            <!-- Summary Strip (exact screenshot aesthetic) -->
            <div class="mt-3.5 flex flex-col gap-3 rounded-xl border border-cool-gray bg-cloud-white px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="text-[0.72rem] font-medium text-slate-600">Status Perhitungan:</p>
                    <div class="mt-0.5 flex items-center gap-1.5 text-sm font-bold text-midnight">
                        <span class="ms-icon ms-icon-sm text-royal-blue" aria-hidden="true">verified_user</span>
                        <span>Setoran Penuh (Tanpa % LAZ)</span>
                    </div>
                    <p class="mt-0.5 text-[0.72rem] text-slate-600">
                        Persentase dikelola LAZ &amp; pengembalian dana ditentukan setelah verifikasi di Modul Pengembalian Dana.
                    </p>
                </div>
                <div class="shrink-0 sm:text-right">
                    <p class="text-[0.72rem] font-medium text-slate-600">Total Setoran:</p>
                    <p id="dep-grand-total" class="font-mono text-2xl font-bold tracking-tight tabular-nums text-midnight">Rp 0</p>
                </div>
            </div>
        </section>

        <!-- Proof & Notes -->
        <div class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5">
            <h3 class="mb-3 text-sm font-bold text-midnight">Bukti Transfer &amp; Catatan</h3>
            <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                <div>
                    <label for="dep_proof" class="mb-1 block text-xs font-semibold text-slate-700">
                        Bukti Transfer Setoran <?= $row ? '(Opsional saat edit)' : '*' ?>
                    </label>
                    <input
                        type="file"
                        id="dep_proof"
                        name="proof"
                        accept="image/jpeg,image/png,image/webp,application/pdf"
                        class="block w-full min-h-11 cursor-pointer rounded-[10px] border border-dashed border-slate-300 bg-slate-50 px-3 py-2 text-xs text-slate-700 file:mr-3 file:cursor-pointer file:rounded-md file:border-0 file:bg-soft-blue file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-royal-blue hover:border-royal-blue/50"
                        <?= $row ? '' : 'required' ?>
                    >
                    <p class="mt-1 text-[0.72rem] text-slate-600">
                        JPG, PNG, WebP, atau PDF maks. 5 MB (gambar otomatis dikompres ke WebP). <?= $row ? 'Kosongkan untuk mempertahankan bukti sebelumnya.' : '' ?>
                    </p>
                </div>
                <div>
                    <label for="dep_notes" class="mb-1 block text-xs font-semibold text-slate-700">Keterangan Umum (Opsional)</label>
                    <textarea
                        id="dep_notes"
                        name="notes"
                        rows="2"
                        maxlength="1000"
                        class="<?= $inputTw ?>"
                        placeholder="Catatan tambahan untuk tim verifikasi LAZ..."
                    ><?= esc((string) old('notes', $row['notes'] ?? '')) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer Actions -->
    <div class="flex shrink-0 flex-wrap items-center justify-end gap-2 <?= $formOrigin === 'history_popup' ? 'rounded-b-2xl border-t border-cool-gray bg-cloud-white px-5 py-3.5' : 'mt-4' ?>">
        <?php if ($formOrigin === 'history_popup'): ?>
            <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
        <?php else: ?>
            <a href="<?= site_url($row ? 'penghimpunan/' . (int) $row['id'] : 'penghimpunan/riwayat') ?>" class="inline-flex min-h-11 items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">Batal</a>
        <?php endif; ?>
        <button
            type="submit"
            id="dep-submit-btn"
            class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white transition-colors hover:bg-royal-blue-hover disabled:cursor-not-allowed disabled:opacity-55"
            disabled
        >
            <span class="ms-icon ms-icon-sm" aria-hidden="true">send</span>
            <span><?= $row ? 'Simpan Perubahan' : 'Kirim Setoran' ?></span>
        </button>
    </div>
</form>
