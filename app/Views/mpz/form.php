<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$isEdit        = ($mode ?? 'create') === 'edit';
$actionUrl     = $isEdit ? site_url('mpz/' . $unit['id'] . '/update') : site_url('mpz');
$selectedCatId = old('category_id', $unit['category_id'] ?? '');
$inputTw       = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
?>
<div class="mpz-page mpz-editor mx-auto max-w-5xl space-y-5">
    <header class="space-y-1">
        <nav class="flex flex-wrap items-center gap-1.5 text-xs font-medium text-slate-600" aria-label="Lokasi halaman">
            <a class="text-royal-blue hover:text-info-ink hover:underline" href="<?= site_url('mpz') ?>">Database MPZ</a>
            <span aria-hidden="true">/</span>
            <?php if ($isEdit): ?>
                <a class="text-royal-blue hover:text-info-ink hover:underline" href="<?= site_url('mpz/' . $unit['id']) ?>"><?= esc($unit['name']) ?></a>
                <span aria-hidden="true">/</span>
                <span aria-current="page" class="text-midnight">Edit</span>
            <?php else: ?>
                <span aria-current="page" class="text-midnight">Tambah MPZ</span>
            <?php endif; ?>
        </nav>
        <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-3xl"><?= esc($pageTitle) ?></h1>
        <p class="text-sm text-slate-600">Kolom bertanda <span aria-hidden="true" class="font-semibold text-err-ink">*</span> wajib diisi. Pembuatan dan pengelolaan akun login PIC dilakukan melalui menu <a class="font-semibold text-royal-blue hover:underline" href="<?= site_url('akses/pengguna?tab=mpz') ?>">Manajemen Pengguna</a>.</p>
    </header>

    <form class="space-y-4" method="post" action="<?= $actionUrl ?>" hx-disabled-elt="find button[type=submit]">
        <?= csrf_field() ?>
        <input type="hidden" name="mpz_form_source" value="full_simple_form">

        <?= view('mpz/mitra_fields', [
            'prefix'             => 'full_mpz',
            'categorySelectId'   => 'category_id',
            'categories'         => $categories,
            'channels'           => $channels ?? [],
            'channelVal'         => old('channel_id', $unit['channel_id'] ?? 0),
            'regions'            => $regions ?? [],
            'regionVal'          => old('region_id', $unit['region_id'] ?? 0),
            'unpartneredSchools' => $unpartneredSchools ?? [],
            'isEdit'             => $isEdit,
            'categoryMeta'       => $categoryMeta ?? [],
            'selectedCat'        => $selectedCatId,
            'nameVal'            => old('name', $unit['name'] ?? ''),
            'affiliationType'    => old('affiliation_type', $unit['affiliation_type'] ?? 'INTERNAL'),
            'internalType'       => old('internal_type', $unit['internal_type'] ?? ''),
            'provinces'          => $provinces ?? [],
            'provinceVal'        => old('province', $unit['province'] ?? ''),
            'cityVal'            => old('city', $unit['city'] ?? ''),
            'districtVal'        => old('district', $unit['district'] ?? ''),
            'subdistrictVal'     => old('subdistrict', $unit['subdistrict'] ?? ''),
            'postalVal'          => old('postal_code', $unit['postal_code'] ?? ''),
            'addressVal'         => old('address', $unit['address'] ?? ''),
            'picNameVal'         => old('pic_name', $unit['pic_name'] ?? ''),
            'phoneVal'           => old('phone', $unit['phone'] ?? ''),
            'emailVal'           => old('email', $unit['email'] ?? ''),
            'compact'            => false,
            'showAffiliation'    => true,
            'requireContact'     => false,
            'wilayahBaseUrl'     => site_url('referensi/wilayah'),
        ], ['saveData' => false]) ?>

        <?= view('mpz/bank_fields', [
            'prefix'      => 'full_mpz',
            'isEdit'      => $isEdit,
            'bankNameVal' => old('bank_name', ''),
            'holderVal'   => old('account_holder', ''),
            'primaryBank' => $primaryBank ?? null,
            'compact'     => false,
            'inputTw'     => $inputTw,
        ]) ?>

        <footer class="flex flex-wrap items-center justify-end gap-2 rounded-2xl border border-cool-gray bg-white px-5 py-4 shadow-card">
            <a class="inline-flex min-h-11 items-center justify-center rounded-[10px] border border-slate-300 bg-white px-5 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue focus-visible:outline-2 focus-visible:outline-royal-blue" href="<?= $isEdit ? site_url('mpz/' . $unit['id']) : site_url('mpz') ?>">Batal</a>
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-royal-blue px-6 text-sm font-semibold text-white transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Data' ?></button>
        </footer>
    </form>
</div>
<?= $this->endSection() ?>
