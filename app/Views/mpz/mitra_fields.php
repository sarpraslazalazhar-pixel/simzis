<?php
$primaryIds       = $categoryMeta['primary_ids'] ?? ['YAYASAN' => 0, 'SEKOLAH' => 0, 'KOMUNITAS' => 0, 'MASJID' => 0];
$schoolCategories = $categoryMeta['school_categories'] ?? [];
$byId             = $categoryMeta['by_id'] ?? [];
$catIdInt         = (int) ($selectedCat ?? 0);
$activeInfo       = $catIdInt > 0 && isset($byId[$catIdInt]) ? $byId[$catIdInt] : null;
$activeGroup      = $activeInfo['primary_group'] ?? '';
$activeNameLabel       = $activeInfo['name_label'] ?? 'Nama Mitra';
$activeNamePlaceholder = $activeInfo['name_placeholder'] ?? 'Pilih kategori terlebih dahulu';
$forcesExternal        = in_array($activeGroup, ['YAYASAN', 'KOMUNITAS'], true);
$affVal                = strtoupper((string) ($affiliationType ?? 'INTERNAL'));
if (! in_array($affVal, ['INTERNAL', 'EXTERNAL'], true)) {
    $affVal = 'INTERNAL';
}
if ($forcesExternal) {
    $affVal = 'EXTERNAL';
}
$intVal         = strtoupper((string) ($internalType ?? ''));
$isInternal     = $affVal === 'INTERNAL';
$primaryCards = [
    'YAYASAN'   => ['label' => 'Yayasan', 'icon' => 'account_balance', 'name_label' => 'Nama Yayasan', 'placeholder' => 'Contoh: Yayasan Al Azhar Kemandoran'],
    'SEKOLAH'   => ['label' => 'Sekolah', 'icon' => 'school', 'name_label' => 'Nama Sekolah', 'placeholder' => 'Contoh: SD Islam Al Azhar 36 Bandung'],
    'KOMUNITAS' => ['label' => 'Komunitas', 'icon' => 'groups', 'name_label' => 'Nama Komunitas', 'placeholder' => 'Contoh: Komunitas Relawan Zakat Nusantara'],
    'MASJID'    => ['label' => 'Masjid', 'icon' => 'mosque', 'name_label' => 'Nama Masjid', 'placeholder' => 'Contoh: Masjid Agung Al Azhar'],
];
$showAffiliation = ! isset($showAffiliation) || ! empty($showAffiliation);
$requireContact  = ! empty($requireContact);
$wilayahBaseUrl  = (string) ($wilayahBaseUrl ?? site_url('referensi/wilayah'));
$inputTw = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$boxTw   = ! empty($compact)
    ? 'rounded-2xl border border-cool-gray bg-white p-4 sm:p-5 shadow-card'
    : 'rounded-2xl border border-cool-gray bg-white p-5 sm:p-6 shadow-card';
?>
<div class="space-y-3.5" data-mpz-mitra-controller="<?= esc($prefix) ?>" data-wilayah-base="<?= esc($wilayahBaseUrl) ?>">
    <?php if ($showAffiliation): ?>
        <input type="hidden" name="affiliation_submitted" value="1">
    <?php endif; ?>
    <input type="hidden" name="location_submitted" value="1">

    <section class="<?= $boxTw ?>" aria-labelledby="<?= esc($prefix) ?>_sec_mitra">
        <header class="mb-3.5 flex items-center gap-2 border-b border-cool-gray/80 pb-2.5 text-royal-blue">
            <span class="ms-icon ms-icon-sm" aria-hidden="true">domain</span>
            <h3 id="<?= esc($prefix) ?>_sec_mitra" class="text-sm font-bold text-midnight">Data Mitra</h3>
        </header>

        <div class="space-y-3.5">
            <div>
                <span class="mb-1.5 block text-sm font-semibold text-midnight">Kategori MPZ <span aria-hidden="true" class="text-err-ink">*</span></span>
                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4" role="radiogroup" aria-label="Pilih kategori MPZ">
                    <?php foreach ($primaryCards as $groupKey => $card): ?>
                        <?php
                        $catId    = (int) ($primaryIds[$groupKey] ?? 0);
                        $selected = $activeGroup === $groupKey;
                        ?>
                        <label class="mpz-cat-card relative flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue hover:border-royal-blue/50 has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-royal-blue has-[input:focus-visible]:outline-offset-2 <?= $selected ? 'is-selected' : '' ?>">
                            <input
                                type="radio"
                                class="pointer-events-none absolute opacity-0"
                                name="<?= esc($prefix) ?>_primary_group"
                                value="<?= esc($groupKey) ?>"
                                data-default-category-id="<?= $catId ?>"
                                data-name-label="<?= esc($card['name_label']) ?>"
                                data-name-placeholder="<?= esc($card['placeholder']) ?>"
                                <?= $selected ? 'checked' : '' ?>
                            >
                            <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= esc($card['icon']) ?></span>
                            <span><?= esc($card['label']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <select
                id="<?= esc($categorySelectId) ?>"
                name="category_id"
                class="sr-only"
                data-mitra-category-select="1"
                required
                tabindex="-1"
                aria-hidden="true"
            >
                <option value="">Pilih kategori MPZ</option>
                <?= view('mpz/category_options', [
                    'categories'          => $categories,
                    'selectedCategoryId'  => $catIdInt,
                    'withProfileDefaults' => true,
                ]) ?>
            </select>

            <div>
                <label for="<?= esc($prefix) ?>_name" data-mitra-name-label="1" class="mb-1 block text-sm font-semibold text-midnight"><?= esc($activeNameLabel) ?> <span aria-hidden="true" class="text-err-ink">*</span></label>
                <input
                    type="text"
                    id="<?= esc($prefix) ?>_name"
                    name="name"
                    class="<?= $inputTw ?>"
                    minlength="3"
                    maxlength="180"
                    value="<?= esc((string) ($nameVal ?? '')) ?>"
                    placeholder="<?= esc($activeNamePlaceholder) ?>"
                    data-mitra-name-input="1"
                    required
                >
            </div>

            <?php if ($showAffiliation): ?>
                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <div>
                        <span class="mb-1.5 block text-sm font-semibold text-midnight">Afiliasi <span aria-hidden="true" class="text-err-ink">*</span></span>
                        <div class="grid <?= $forcesExternal ? 'grid-cols-1' : 'grid-cols-2' ?> gap-2.5" role="radiogroup" aria-label="Pilih afiliasi" data-mitra-aff-grid="1">
                            <label class="mpz-seg-radio relative flex min-h-11 cursor-pointer items-center justify-center rounded-[10px] border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-midnight transition-colors hover:border-royal-blue/50 hover:bg-soft-blue has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-royal-blue has-[input:focus-visible]:outline-offset-2 <?= $affVal === 'INTERNAL' ? 'is-selected' : '' ?>" data-mitra-internal-option="1" <?= $forcesExternal ? 'hidden' : '' ?>>
                                <input type="radio" class="pointer-events-none absolute opacity-0" name="affiliation_type" value="INTERNAL" <?= $affVal === 'INTERNAL' ? 'checked' : '' ?> <?= $forcesExternal ? 'disabled' : 'required' ?>>
                                <span>Internal</span>
                            </label>
                            <label class="mpz-seg-radio relative flex min-h-11 cursor-pointer items-center justify-center rounded-[10px] border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-midnight transition-colors hover:border-royal-blue/50 hover:bg-soft-blue has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-royal-blue has-[input:focus-visible]:outline-offset-2 <?= $affVal === 'EXTERNAL' ? 'is-selected' : '' ?>" data-mitra-external-option="1">
                                <input type="radio" class="pointer-events-none absolute opacity-0" name="affiliation_type" value="EXTERNAL" <?= $affVal === 'EXTERNAL' ? 'checked' : '' ?> required>
                                <span>Eksternal</span>
                            </label>
                        </div>
                        <p class="mt-1 text-xs text-slate-600" data-mitra-external-only-note="1" <?= $forcesExternal ? '' : 'hidden' ?>>Kategori Yayasan dan Komunitas otomatis berstatus Eksternal.</p>
                    </div>

                    <div data-mitra-internal-panel="1" <?= $isInternal ? '' : 'hidden' ?>>
                        <span class="mb-1.5 block text-sm font-semibold text-midnight">Status Internal <span aria-hidden="true" class="text-err-ink">*</span></span>
                        <div class="grid grid-cols-2 gap-2.5" role="radiogroup" aria-label="Pilih Mitra atau Cabang">
                            <label class="mpz-seg-radio relative flex min-h-11 cursor-pointer items-center justify-center rounded-[10px] border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-midnight transition-colors hover:border-royal-blue/50 hover:bg-soft-blue has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-royal-blue has-[input:focus-visible]:outline-offset-2 <?= $intVal === 'MITRA' ? 'is-selected' : '' ?>">
                                <input type="radio" class="pointer-events-none absolute opacity-0" name="internal_type" value="MITRA" data-internal-required="1" <?= $intVal === 'MITRA' ? 'checked' : '' ?> <?= $isInternal ? 'required' : 'disabled' ?>>
                                <span>Mitra</span>
                            </label>
                            <label class="mpz-seg-radio relative flex min-h-11 cursor-pointer items-center justify-center rounded-[10px] border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-midnight transition-colors hover:border-royal-blue/50 hover:bg-soft-blue has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-royal-blue has-[input:focus-visible]:outline-offset-2 <?= $intVal === 'CABANG' ? 'is-selected' : '' ?>">
                                <input type="radio" class="pointer-events-none absolute opacity-0" name="internal_type" value="CABANG" data-internal-required="1" <?= $intVal === 'CABANG' ? 'checked' : '' ?> <?= $isInternal ? 'required' : 'disabled' ?>>
                                <span>Cabang</span>
                            </label>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <p class="rounded-lg border border-info-bg bg-soft-blue/70 px-3 py-2 text-xs text-info-ink">
                    Status afiliasi (Internal/Eksternal serta Mitra/Cabang) akan ditentukan oleh tim LAZWAF Al Azhar saat verifikasi permohonan.
                </p>
            <?php endif; ?>
        </div>
    </section>

    <section class="<?= $boxTw ?>" aria-labelledby="<?= esc($prefix) ?>_sec_lokasi">
        <header class="mb-3.5 flex items-center gap-2 border-b border-cool-gray/80 pb-2.5 text-royal-blue">
            <span class="ms-icon ms-icon-sm" aria-hidden="true">location_on</span>
            <h3 id="<?= esc($prefix) ?>_sec_lokasi" class="text-sm font-bold text-midnight">Lokasi</h3>
        </header>

        <div class="space-y-3.5">
            <div>
                <label for="<?= esc($prefix) ?>_address" class="mb-1 block text-sm font-semibold text-midnight">Alamat <span aria-hidden="true" class="text-err-ink">*</span></label>
                <textarea
                    id="<?= esc($prefix) ?>_address"
                    name="address"
                    class="w-full rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors"
                    rows="<?= ! empty($compact) ? '2' : '3' ?>"
                    minlength="3"
                    maxlength="1000"
                    placeholder="Nama jalan, nomor, RT/RW, atau patokan lokasi"
                    required
                ><?= esc((string) ($addressVal ?? '')) ?></textarea>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div class="sm:col-span-1">
                    <label for="<?= esc($prefix) ?>_postal_code" class="mb-1 block text-sm font-semibold text-midnight">Kodepos</label>
                    <input
                        type="text"
                        id="<?= esc($prefix) ?>_postal_code"
                        name="postal_code"
                        class="<?= $inputTw ?> tabular-nums"
                        inputmode="numeric"
                        pattern="\d{5}"
                        maxlength="5"
                        value="<?= esc((string) ($postalVal ?? '')) ?>"
                        placeholder="5 digit angka, mis. 12110"
                    >
                </div>

                <div class="sm:col-span-2">
                    <label for="<?= esc($prefix) ?>_province" class="mb-1 block text-sm font-semibold text-midnight">Provinsi</label>
                    <select
                        id="<?= esc($prefix) ?>_province"
                        name="province"
                        class="tw-select w-full"
                        data-tom-select="1"
                        data-wilayah-role="province"
                        data-placeholder="Cari atau pilih provinsi"
                        data-initial-value="<?= esc((string) ($provinceVal ?? '')) ?>"
                    >
                        <option value="">Pilih provinsi</option>
                        <?php foreach ($provinces as $prov): ?>
                            <option value="<?= esc($prov) ?>" <?= (string) ($provinceVal ?? '') === $prov ? 'selected' : '' ?>><?= esc($prov) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <label for="<?= esc($prefix) ?>_city" class="mb-1 block text-sm font-semibold text-midnight">Kota</label>
                    <select
                        id="<?= esc($prefix) ?>_city"
                        name="city"
                        class="tw-select w-full"
                        data-tom-select="1"
                        data-wilayah-role="city"
                        data-placeholder="Cari atau pilih kota"
                        data-initial-value="<?= esc((string) ($cityVal ?? '')) ?>"
                    >
                        <option value="">Pilih kota</option>
                        <?php if (trim((string) ($cityVal ?? '')) !== ''): ?>
                            <option value="<?= esc((string) $cityVal) ?>" selected><?= esc((string) $cityVal) ?></option>
                        <?php endif; ?>
                    </select>
                </div>

                <div>
                    <label for="<?= esc($prefix) ?>_district" class="mb-1 block text-sm font-semibold text-midnight">Kecamatan</label>
                    <select
                        id="<?= esc($prefix) ?>_district"
                        name="district"
                        class="tw-select w-full"
                        data-tom-select="1"
                        data-wilayah-role="district"
                        data-placeholder="Pilih kota dahulu"
                        data-initial-value="<?= esc((string) ($districtVal ?? '')) ?>"
                    >
                        <option value="">Pilih kecamatan</option>
                        <?php if (trim((string) ($districtVal ?? '')) !== ''): ?>
                            <option value="<?= esc((string) $districtVal) ?>" selected><?= esc((string) $districtVal) ?></option>
                        <?php endif; ?>
                    </select>
                </div>

                <div>
                    <label for="<?= esc($prefix) ?>_subdistrict" class="mb-1 block text-sm font-semibold text-midnight">Kelurahan</label>
                    <select
                        id="<?= esc($prefix) ?>_subdistrict"
                        name="subdistrict"
                        class="tw-select w-full"
                        data-tom-select="1"
                        data-wilayah-role="subdistrict"
                        data-placeholder="Pilih kecamatan dahulu"
                        data-initial-value="<?= esc((string) ($subdistrictVal ?? '')) ?>"
                    >
                        <option value="">Pilih kelurahan</option>
                        <?php if (trim((string) ($subdistrictVal ?? '')) !== ''): ?>
                            <option value="<?= esc((string) $subdistrictVal) ?>" selected><?= esc((string) $subdistrictVal) ?></option>
                        <?php endif; ?>
                    </select>
                </div>
            </div>
        </div>
    </section>

    <section class="<?= $boxTw ?>" aria-labelledby="<?= esc($prefix) ?>_sec_kontak">
        <header class="mb-3.5 flex items-center gap-2 border-b border-cool-gray/80 pb-2.5 text-royal-blue">
            <span class="ms-icon ms-icon-sm" aria-hidden="true">contacts</span>
            <h3 id="<?= esc($prefix) ?>_sec_kontak" class="text-sm font-bold text-midnight">Kontak</h3>
        </header>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div>
                <label for="<?= esc($prefix) ?>_pic_name" class="mb-1 block text-sm font-semibold text-midnight">Nama Kontak (PIC)<?= $requireContact ? ' <span aria-hidden="true" class="text-err-ink">*</span>' : '' ?></label>
                <input
                    type="text"
                    id="<?= esc($prefix) ?>_pic_name"
                    name="pic_name"
                    class="<?= $inputTw ?>"
                    minlength="<?= $requireContact ? '2' : '0' ?>"
                    maxlength="150"
                    value="<?= esc((string) ($picNameVal ?? '')) ?>"
                    placeholder="Nama lengkap penanggung jawab kontak"
                    <?= $requireContact ? 'required' : '' ?>
                    <?= empty($compact) ? 'data-sync-pic-source="name"' : '' ?>
                >
            </div>

            <div>
                <label for="<?= esc($prefix) ?>_phone" class="mb-1 block text-sm font-semibold text-midnight">Nomor Telepon</label>
                <input
                    type="tel"
                    id="<?= esc($prefix) ?>_phone"
                    name="phone"
                    class="<?= $inputTw ?> tabular-nums"
                    inputmode="tel"
                    pattern="<?= esc(mpz_phone_pattern(), 'attr') ?>"
                    maxlength="40"
                    value="<?= esc((string) ($phoneVal ?? '')) ?>"
                    placeholder="08xxxxxxxxxx"
                    title="Hanya angka, spasi, +, -, titik, dan tanda kurung"
                >
            </div>

            <div>
                <label for="<?= esc($prefix) ?>_email" class="mb-1 block text-sm font-semibold text-midnight">Email<?= $requireContact ? ' <span aria-hidden="true" class="text-err-ink">*</span>' : '' ?></label>
                <input
                    type="<?= $requireContact ? 'email' : 'text' ?>"
                    id="<?= esc($prefix) ?>_email"
                    name="email"
                    class="<?= $inputTw ?>"
                    maxlength="191"
                    value="<?= esc((string) ($emailVal ?? '')) ?>"
                    placeholder="email@lembaga.org"
                    <?= $requireContact ? 'required' : '' ?>
                    <?= empty($compact) ? 'data-sync-pic-source="email"' : '' ?>
                >
            </div>
        </div>
    </section>
</div>
