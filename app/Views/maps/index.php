<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$groupColors = [
    'YAYASAN'   => ['label' => 'Yayasan', 'hex' => '#7c3aed', 'dot' => 'bg-violet-600'],
    'SEKOLAH'   => ['label' => 'Sekolah', 'hex' => '#1e40af', 'dot' => 'bg-blue-800'],
    'KOMUNITAS' => ['label' => 'Komunitas', 'hex' => '#0d9488', 'dot' => 'bg-teal-600'],
    'MASJID'    => ['label' => 'Masjid', 'hex' => '#14532d', 'dot' => 'bg-green-900'],
];
$byVariant = $stats['by_variant'] ?? [];
$selectTw = 'h-11 w-full rounded-[10px] border border-slate-300 bg-white pl-3 pr-8 text-sm text-midnight truncate hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$markersJson     = json_encode($markers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$provinceGeoJson = ! empty($provinceGeo)
    ? json_encode($provinceGeo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
    : '';
?>
<div class="mpz-page space-y-3">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Maps Sebaran MPZ</h1>
        </div>
        <div class="flex items-center gap-2">
            <button
                type="button"
                id="mpz-map-fit-btn"
                class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight shadow-card transition-colors hover:bg-soft-blue hover:border-royal-blue/40 focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2 sm:flex-none"
            >
                <span class="ms-icon ms-icon-sm text-slate-700" aria-hidden="true">center_focus_strong</span>
                <span>Reset Peta</span>
            </button>
            <a
                href="<?= site_url('mpz') ?>"
                class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2 sm:flex-none"
            >
                <span class="ms-icon ms-icon-sm" aria-hidden="true">list_alt</span>
                <span>Data MPZ</span>
            </a>
        </div>
    </header>

    <section class="rounded-2xl border border-cool-gray bg-white p-3.5 shadow-card sm:px-4 sm:py-3.5" aria-label="Filter peta MPZ">
        <form method="get" action="<?= site_url('maps') ?>" hx-boost="true" hx-target="#app-main" hx-select="#app-main" hx-swap="outerHTML show:window:top" hx-trigger="submit, change from:#map_cat, change from:#map_aff, change from:#map_region, change from:#map_province, change from:#map_status" hx-indicator="#htmx-progress">
            <div class="grid grid-cols-2 items-end gap-2.5 sm:grid-cols-3 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,0.8fr)_minmax(0,0.85fr)_minmax(0,0.9fr)_minmax(0,0.95fr)_minmax(0,0.75fr)_auto]">
                <div class="col-span-2 sm:col-span-2 xl:col-span-1">
                    <label for="map_q" class="mb-1 block text-xs font-semibold text-slate-700">Cari MPZ / Lokasi</label>
                    <div class="relative flex items-center">
                        <input
                            type="search"
                            id="map_q"
                            name="q"
                            class="min-h-11 w-full min-w-0 rounded-[10px] border border-slate-300 bg-white pl-3.5 pr-11 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors"
                            value="<?= esc($filters['q']) ?>"
                            placeholder="Nama mitra, kota, atau kecamatan..."
                        >
                        <button type="submit" class="absolute right-0.5 inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[8px] border-0 bg-transparent text-slate-600 transition-colors hover:bg-soft-blue hover:text-royal-blue focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:-outline-offset-2" aria-label="Cari di peta">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">search</span>
                        </button>
                    </div>
                </div>

                <div>
                    <label for="map_cat" class="mb-1 block text-xs font-semibold text-slate-700">Kategori</label>
                    <select id="map_cat" name="category_group" class="<?= $selectTw ?>">
                        <option value="">Semua</option>
                        <?php foreach ($groupColors as $gKey => $gMeta): ?>
                            <option value="<?= esc($gKey) ?>" <?= $filters['category_group'] === $gKey ? 'selected' : '' ?>><?= esc($gMeta['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="map_aff" class="mb-1 block text-xs font-semibold text-slate-700">Afiliasi</label>
                    <select id="map_aff" name="affiliation" class="<?= $selectTw ?>">
                        <option value="">Semua</option>
                        <option value="INTERNAL" <?= ($filters['affiliation'] ?? '') === 'INTERNAL' ? 'selected' : '' ?>>Internal (Semua)</option>
                        <option value="INTERNAL_CABANG" <?= ($filters['affiliation'] ?? '') === 'INTERNAL_CABANG' ? 'selected' : '' ?>>Internal · Cabang</option>
                        <option value="INTERNAL_MITRA" <?= ($filters['affiliation'] ?? '') === 'INTERNAL_MITRA' ? 'selected' : '' ?>>Internal · Mitra</option>
                        <option value="EXTERNAL" <?= ($filters['affiliation'] ?? '') === 'EXTERNAL' ? 'selected' : '' ?>>Eksternal</option>
                    </select>
                </div>

                <div>
                    <label for="map_region" class="mb-1 block text-xs font-semibold text-slate-700">Regional</label>
                    <select id="map_region" name="region_id" class="<?= $selectTw ?>">
                        <option value="0">Semua</option>
                        <?php foreach (($regions ?? []) as $rg): ?>
                            <option value="<?= (int) $rg['id'] ?>" <?= (int) ($filters['region_id'] ?? 0) === (int) $rg['id'] ? 'selected' : '' ?>><?= esc($rg['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="map_province" class="mb-1 block text-xs font-semibold text-slate-700">Provinsi</label>
                    <select id="map_province" name="province" class="tw-select w-full" data-tom-select="1" data-placeholder="Semua">
                        <option value="">Semua</option>
                        <?php foreach ($provinces as $prov): ?>
                            <option value="<?= esc($prov) ?>" <?= $filters['province'] === $prov ? 'selected' : '' ?>><?= esc($prov) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="map_status" class="mb-1 block text-xs font-semibold text-slate-700">Status</label>
                    <select id="map_status" name="status" class="<?= $selectTw ?>">
                        <option value="">Semua</option>
                        <option value="ACTIVE" <?= $filters['status'] === 'ACTIVE' ? 'selected' : '' ?>>Aktif</option>
                        <option value="INACTIVE" <?= $filters['status'] === 'INACTIVE' ? 'selected' : '' ?>>Nonaktif</option>
                        <option value="DRAFT" <?= $filters['status'] === 'DRAFT' ? 'selected' : '' ?>>Draf</option>
                        <option value="SUSPENDED" <?= $filters['status'] === 'SUSPENDED' ? 'selected' : '' ?>>Ditangguhkan</option>
                    </select>
                </div>

                <div class="col-span-2 grid grid-cols-2 gap-2 sm:col-span-3 sm:flex sm:justify-end xl:col-span-1">
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2 sm:flex-none">Terapkan</button>
                    <a href="<?= site_url('maps') ?>" class="inline-flex min-h-11 items-center justify-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue hover:border-royal-blue/40 focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2 sm:flex-none">Reset</a>
                </div>
            </div>
        </form>

        <div class="mt-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-cool-gray/70 pt-2.5 text-xs">
            <div class="flex flex-wrap items-center gap-3 text-slate-700">
                <span class="inline-flex items-center gap-1.5 font-semibold"><span class="h-2.5 w-2.5 rounded-full bg-midnight" aria-hidden="true"></span>Total: <strong class="tabular-nums text-midnight"><?= (int) $stats['total'] ?></strong></span>
                <span class="inline-flex items-center gap-1.5 font-semibold text-royal-blue"><span class="h-2.5 w-2.5 rounded-full bg-royal-blue" aria-hidden="true"></span>Di Peta: <strong class="tabular-nums"><?= (int) $stats['mapped'] ?></strong></span>
                <?php if ((int) $stats['unmapped'] > 0): ?>
                    <span class="inline-flex items-center gap-1.5 font-semibold text-warn-ink"><span class="h-2.5 w-2.5 rounded-full bg-warn-ink" aria-hidden="true"></span>Belum Ada Lokasi: <strong class="tabular-nums"><?= (int) $stats['unmapped'] ?></strong></span>
                <?php endif; ?>
                <?php if ($provinceGeoJson !== '' && $filters['province'] !== ''): ?>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-400/70 bg-amber-100 px-2.5 py-0.5 font-semibold text-amber-900">
                        <span class="h-2.5 w-2.5 rounded-sm bg-yellow-400 ring-1 ring-amber-500" aria-hidden="true"></span>
                        <span>Area ditandai: <?= esc($filters['province']) ?></span>
                    </span>
                <?php endif; ?>
            </div>

            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-slate-700" aria-label="Legenda warna pin">
                <span class="inline-flex flex-wrap items-center gap-x-2 gap-y-1">
                    <strong class="font-semibold text-midnight">Sekolah:</strong>
                    <span class="inline-flex items-center gap-1"><span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-[#1e40af] text-[0.6rem] font-extrabold text-white" aria-hidden="true">C</span>Cabang <span class="tabular-nums">(<?= (int) ($byVariant['SEKOLAH_INTERNAL_CABANG'] ?? 0) ?>)</span></span>
                    <span class="inline-flex items-center gap-1"><span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-[#0ea5e9] text-[0.6rem] font-extrabold text-slate-950" aria-hidden="true">M</span>Mitra <span class="tabular-nums">(<?= (int) ($byVariant['SEKOLAH_INTERNAL_MITRA'] ?? 0) ?>)</span></span>
                    <span class="inline-flex items-center gap-1"><span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-[#4f46e5] text-[0.6rem] font-extrabold text-white ring-2 ring-orange-500" aria-hidden="true">E</span>Eksternal <span class="tabular-nums">(<?= (int) ($byVariant['SEKOLAH_EXTERNAL'] ?? 0) ?>)</span></span>
                </span>
                <span class="inline-flex flex-wrap items-center gap-x-2 gap-y-1 min-[1360px]:border-l min-[1360px]:border-cool-gray min-[1360px]:pl-3">
                    <strong class="font-semibold text-midnight">Masjid:</strong>
                    <span class="inline-flex items-center gap-1"><span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-[#14532d] text-[0.6rem] font-extrabold text-white" aria-hidden="true">C</span>Cabang <span class="tabular-nums">(<?= (int) ($byVariant['MASJID_INTERNAL_CABANG'] ?? 0) ?>)</span></span>
                    <span class="inline-flex items-center gap-1"><span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-[#22c55e] text-[0.6rem] font-extrabold text-slate-950" aria-hidden="true">M</span>Mitra <span class="tabular-nums">(<?= (int) ($byVariant['MASJID_INTERNAL_MITRA'] ?? 0) ?>)</span></span>
                    <span class="inline-flex items-center gap-1"><span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-[#4d7c0f] text-[0.6rem] font-extrabold text-white ring-2 ring-orange-500" aria-hidden="true">E</span>Eksternal <span class="tabular-nums">(<?= (int) ($byVariant['MASJID_EXTERNAL'] ?? 0) ?>)</span></span>
                </span>
                <span class="inline-flex flex-wrap items-center gap-x-2.5 gap-y-1 min-[1360px]:border-l min-[1360px]:border-cool-gray min-[1360px]:pl-3">
                    <span class="inline-flex items-center gap-1"><span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-[#7c3aed] text-[0.6rem] font-extrabold text-white ring-2 ring-orange-500" aria-hidden="true">E</span>Yayasan <span class="tabular-nums">(<?= (int) ($byVariant['YAYASAN_EXTERNAL'] ?? 0) ?>)</span></span>
                    <span class="inline-flex items-center gap-1"><span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-[#0f766e] text-[0.6rem] font-extrabold text-white ring-2 ring-orange-500" aria-hidden="true">E</span>Komunitas <span class="tabular-nums">(<?= (int) ($byVariant['KOMUNITAS_EXTERNAL'] ?? 0) ?>)</span></span>
                    <span class="inline-flex items-center gap-1"><span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-[#64748b] text-[0.65rem] font-extrabold text-white" aria-hidden="true">&ndash;</span>Nonaktif <span class="tabular-nums">(<?= (int) ($byVariant['INACTIVE'] ?? 0) ?>)</span></span>
                </span>
            </div>
        </div>
    </section>

<?php
$mappedProvinces = [];
$mappedCities    = [];
foreach ($markers as $m) {
    $locParts = array_map('trim', explode(',', (string) ($m['location'] ?? '')));
    if (count($locParts) >= 2) {
        $last = preg_replace('/\s+\d{5}$/', '', (string) end($locParts));
        if ($last !== '') {
            $mappedProvinces[mb_strtolower($last)] = true;
        }
        $city = $locParts[count($locParts) - 2];
        if ($city !== '') {
            $mappedCities[mb_strtolower($city)] = true;
        }
    }
}
?>
    <div class="grid grid-cols-1 items-stretch gap-3 lg:grid-cols-[minmax(0,1fr)_19.5rem] lg:gap-4 xl:grid-cols-[minmax(0,1fr)_21rem]">
        <section class="flex min-w-0 flex-col overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card lg:h-[max(380px,calc(100dvh-286px))] min-[1360px]:h-[max(440px,calc(100dvh-262px))]" aria-label="Peta interaktif lokasi MPZ">
            <div
                id="mpz-map"
                class="mpz-leaflet-map h-[360px] w-full sm:h-[420px] lg:h-auto lg:min-h-0 lg:flex-1"
                data-mpz-map="1"
            ></div>
            <script type="application/json" id="mpz-map-data"><?= $markersJson ?></script>
            <?php if ($provinceGeoJson !== ''): ?>
                <script type="application/json" id="mpz-map-province-geo"><?= $provinceGeoJson ?></script>
            <?php endif; ?>
        </section>

        <aside class="flex min-w-0 flex-col overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card lg:h-[max(380px,calc(100dvh-286px))] min-[1360px]:h-[max(440px,calc(100dvh-262px))]" aria-labelledby="mpz-map-list-heading">
            <div class="flex shrink-0 items-center justify-between border-b border-cool-gray px-4 py-3">
                <h2 id="mpz-map-list-heading" class="text-sm font-bold text-midnight">Daftar Titik Lokasi</h2>
                <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= (int) $stats['total'] ?></span>
            </div>

            <div class="max-h-[340px] min-h-0 flex-1 divide-y divide-cool-gray/70 overflow-y-auto lg:max-h-none">
                <?php if ($markers === [] && $unmapped === []): ?>
                    <div class="px-4 py-10 text-center text-sm text-slate-600">
                        <p class="font-semibold text-midnight">Tidak ada titik MPZ ditemukan</p>
                        <p class="mt-1 text-xs">Ubah filter atau tambahkan data MPZ lengkap dengan Kota/Provinsi.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($markers as $m): ?>
                        <button
                            type="button"
                            class="flex min-h-11 w-full cursor-pointer items-start gap-2.5 border-0 bg-white px-4 py-3 text-left transition-colors hover:bg-row-hover active:bg-soft-blue/60 focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:-outline-offset-2"
                            data-map-focus-id="<?= (int) $m['id'] ?>"
                        >
                            <span
                                class="mt-1 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[0.65rem] font-extrabold text-white <?= ! empty($m['is_external']) ? 'ring-2 ring-orange-500' : '' ?>"
                                style="background-color: <?= esc($m['badge_color']) ?>;"
                                aria-hidden="true"
                            ><?= esc($m['glyph']) ?></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-midnight"><?= esc($m['name']) ?></span>
                                <span class="mt-0.5 block text-xs leading-snug text-slate-600 line-clamp-2"><?= esc($m['location'] !== '' ? $m['location'] : $m['address']) ?></span>
                                <span class="mt-1.5 inline-flex flex-wrap items-center gap-1.5 text-[0.68rem] font-semibold">
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-slate-700"><?= esc($m['category']) ?></span>
                                    <?php if (! empty($m['region_name'])): ?>
                                        <span class="rounded-full bg-soft-blue px-2 py-0.5 text-royal-blue"><?= esc($m['region_name']) ?></span>
                                    <?php endif; ?>
                                    <?php if (! empty($m['affiliation']) && $m['affiliation'] !== 'Belum ditentukan'): ?>
                                        <span class="rounded-full px-2 py-0.5 <?= esc($m['aff_pill_class']) ?>"><?= esc($m['affiliation']) ?></span>
                                    <?php endif; ?>
                                    <?php if (! $m['is_active']): ?>
                                        <span class="rounded-full bg-err-bg px-2 py-0.5 text-err-ink">Nonaktif</span>
                                    <?php endif; ?>
                                </span>
                            </span>
                            <span class="ms-icon ms-icon-sm mt-0.5 shrink-0 text-slate-500" aria-hidden="true">location_on</span>
                        </button>
                    <?php endforeach; ?>

                    <?php foreach ($unmapped as $u): ?>
                        <div class="flex items-start gap-2.5 bg-slate-50/70 px-4 py-3 text-left">
                            <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full bg-amber-400" aria-hidden="true"></span>
                            <div class="min-w-0 flex-1">
                                <a href="<?= esc($u['detail_url']) ?>" class="block truncate text-sm font-semibold text-midnight hover:text-royal-blue hover:underline focus-visible:outline-2 focus-visible:outline-royal-blue"><?= esc($u['name']) ?></a>
                                <div class="mt-0.5 text-xs text-warn-ink">Lokasi Kota/Provinsi belum diisi</div>
                                <?php if ($canManage): ?>
                                    <a href="<?= esc($u['edit_url']) ?>" class="mt-1 inline-flex min-h-8 items-center text-xs font-semibold text-royal-blue hover:underline focus-visible:outline-2 focus-visible:outline-royal-blue">Lengkapi lokasi →</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="grid shrink-0 grid-cols-3 divide-x divide-cool-gray/70 border-t border-cool-gray/70 bg-white px-2 py-2.5 text-center">
                <div>
                    <div class="text-[0.68rem] font-medium text-slate-600">Aktif</div>
                    <div class="text-sm font-bold tabular-nums text-midnight"><?= (int) ($stats['active'] ?? 0) ?></div>
                </div>
                <div>
                    <div class="text-[0.68rem] font-medium text-slate-600">Provinsi</div>
                    <div class="text-sm font-bold tabular-nums text-midnight"><?= count($mappedProvinces) ?></div>
                </div>
                <div>
                    <div class="text-[0.68rem] font-medium text-slate-600">Kota</div>
                    <div class="text-sm font-bold tabular-nums text-midnight"><?= count($mappedCities) ?></div>
                </div>
            </div>
            <div class="shrink-0 border-t border-cool-gray/70 bg-slate-50/70 px-4 py-2.5 text-[0.72rem] leading-relaxed text-slate-600">
                Titik lokasi otomatis mengacu pada pusat Kota/Provinsi data MPZ. Jika ada beberapa unit di kota yang sama, pin digeser tipis agar tetap mudah diklik.
            </div>
        </aside>
    </div>
</div>
<?= $this->endSection() ?>
