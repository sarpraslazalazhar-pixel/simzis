<?php
$isEdit      = ($mode ?? 'create') === 'edit';
$dialogId    = $isEdit ? 'edit-mpz-dialog' : 'add-mpz-dialog';
$prefix      = $isEdit ? 'edit_mpz' : 'add_mpz';
$reopen      = session()->getFlashdata('reopen_dialog') === $dialogId;
$formError   = $reopen ? session()->getFlashdata('error') : null;
$oldEditId   = $reopen && $isEdit ? (int) old('edit_unit_id', 0) : 0;
$actionUrl   = $isEdit
    ? ($oldEditId > 0 ? site_url('mpz/' . $oldEditId . '/update') : '')
    : site_url('mpz');
$val         = static fn (string $key, string $default = ''): string => $reopen ? (string) old($key, $default) : $default;
$selectedCat = $val('category_id', '');
$inputTw     = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
?>
<dialog id="<?= $dialogId ?>" class="app-dialog mpz-quick-dialog w-[min(60rem,calc(100vw-2rem))] max-w-[60rem] rounded-2xl border border-cool-gray bg-white p-0 shadow-dialog" aria-labelledby="<?= $dialogId ?>-title" <?= $reopen ? 'data-dialog-reopen="1"' : '' ?>>
    <div class="flex shrink-0 items-center justify-between gap-4 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4 text-midnight">
        <div class="flex min-w-0 items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-soft-blue text-royal-blue" aria-hidden="true">
                <span class="ms-icon ms-icon-sm"><?= $isEdit ? 'edit_square' : 'domain_add' ?></span>
            </span>
            <div class="min-w-0">
                <h2 id="<?= $dialogId ?>-title" class="m-0 text-base font-bold text-midnight"><?= $isEdit ? 'Edit Data MPZ' : 'Tambah Data MPZ' ?></h2>
                <p class="mt-0.5 truncate text-xs text-slate-600"><?= $isEdit ? 'Perbarui profil mitra, lokasi, kontak, atau rekening pengembalian.' : 'Lengkapi data mitra, lokasi, kontak, dan rekening pengembalian bila diperlukan.' ?></p>
            </div>
        </div>
        <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 transition-colors hover:bg-slate-100 hover:text-midnight focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2" data-dialog-close="1" aria-label="Tutup dialog">
            <span class="ms-icon" aria-hidden="true">close</span>
        </button>
    </div>

    <form
        id="<?= $prefix ?>_form"
        method="post"
        action="<?= esc($actionUrl) ?>"
        hx-boost="false"
        data-mpz-quick-form="<?= $isEdit ? 'edit' : 'create' ?>"
        class="flex min-h-0 flex-1 flex-col"
    >
        <div class="min-h-0 flex-1 space-y-3.5 overflow-y-auto bg-cloud-white/70 px-5 py-4">
            <?php if (! empty($formError)): ?>
                <div class="flex items-start gap-2.5 rounded-xl border border-err-ink/20 bg-err-bg px-3.5 py-2.5 text-sm text-err-ink" role="alert">
                    <span class="ms-icon ms-icon-sm mt-0.5 shrink-0" aria-hidden="true">error</span>
                    <div><?= esc((string) $formError) ?></div>
                </div>
            <?php endif; ?>

            <?= csrf_field() ?>
            <input type="hidden" name="mpz_form_source" value="<?= $isEdit ? 'index_edit_modal' : 'index_modal' ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" id="<?= $prefix ?>_unit_id" name="edit_unit_id" value="<?= $oldEditId > 0 ? $oldEditId : '' ?>">
            <?php endif; ?>

            <?= view('mpz/mitra_fields', [
                'prefix'             => $prefix,
                'categorySelectId'   => $prefix . '_category_id',
                'categories'         => $categories,
                'channels'           => $channels ?? [],
                'channelVal'         => $val('channel_id', '0'),
                'regions'            => $regions ?? [],
                'regionVal'          => $val('region_id', '0'),
                'unpartneredSchools' => $unpartneredSchools ?? [],
                'isEdit'             => $isEdit,
                'categoryMeta'       => $categoryMeta ?? [],
                'selectedCat'        => $selectedCat,
                'nameVal'            => $val('name'),
                'affiliationType'    => $val('affiliation_type', 'INTERNAL'),
                'internalType'       => $val('internal_type', ''),
                'provinces'          => $provinces ?? [],
                'provinceVal'        => $val('province'),
                'cityVal'            => $val('city'),
                'districtVal'        => $val('district'),
                'subdistrictVal'     => $val('subdistrict'),
                'postalVal'          => $val('postal_code'),
                'addressVal'         => $val('address'),
                'picNameVal'         => $val('pic_name'),
                'phoneVal'           => $val('phone'),
                'emailVal'           => $val('email'),
                'compact'            => true,
                'showAffiliation'    => true,
                'requireContact'     => false,
                'wilayahBaseUrl'     => site_url('referensi/wilayah'),
            ], ['saveData' => false]) ?>

            <?= view('mpz/bank_fields', [
                'prefix'      => $prefix,
                'isEdit'      => $isEdit,
                'bankNameVal' => $val('bank_name'),
                'holderVal'   => $val('account_holder'),
                'primaryBank' => null,
                'compact'     => true,
                'inputTw'     => $inputTw,
            ]) ?>
        </div>

        <div class="flex shrink-0 flex-wrap items-center justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-white px-5 py-3.5">
            <button type="button" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue focus-visible:outline-2 focus-visible:outline-royal-blue" data-mpz-modal-clear="1">Clear</button>
            <button type="button" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-[10px] border border-cool-gray bg-cloud-white px-4 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-200/70 hover:text-midnight focus-visible:outline-2 focus-visible:outline-royal-blue" data-dialog-close="1">Batal</button>
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2">Simpan Data</button>
        </div>
    </form>
</dialog>
