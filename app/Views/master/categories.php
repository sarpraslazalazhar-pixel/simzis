<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$inputTw = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$qVal    = (string) ($filters['q'] ?? '');
?>
<div class="mx-auto max-w-5xl space-y-5">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Kategori MPZ</h1>
            <p class="mt-0.5 text-sm text-slate-600">Kelola daftar kategori mitra MPZ.</p>
        </div>
        <?php if ($canManage): ?>
            <button type="button" data-dialog-open="add-category-dialog" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card hover:bg-royal-blue-hover">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                <span>Tambah Kategori</span>
            </button>
        <?php endif; ?>
    </header>

    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
        <form method="get" action="<?= site_url('master/kategori') ?>" class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
            <input type="search" name="q" class="<?= $inputTw ?> sm:flex-1" value="<?= esc($qVal) ?>" placeholder="Cari kategori...">
            <div class="flex gap-2">
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">Cari</button>
                <?php if ($qVal !== ''): ?>
                    <a href="<?= site_url('master/kategori') ?>" class="inline-flex min-h-11 items-center justify-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
        <div class="flex items-center justify-between gap-2 border-b border-cool-gray px-5 py-3.5">
            <h2 class="text-sm font-bold text-midnight">Daftar Kategori MPZ</h2>
            <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= count($categories) ?> kategori</span>
        </div>

        <?php if ($categories === []): ?>
            <div class="px-5 py-12 text-center text-sm text-slate-600">
                <p class="font-semibold text-midnight">Tidak ada kategori ditemukan</p>
                <p class="mt-1 text-xs"><?= $qVal !== '' ? 'Ubah kata kunci pencarian atau pilih Reset.' : 'Tambahkan kategori MPZ pertama Anda.' ?></p>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead class="bg-table-head text-xs font-bold uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="w-14 px-5 py-3 text-center">No</th>
                            <th class="px-4 py-3">Nama Kategori</th>
                            <th class="w-28 px-4 py-3 text-center">Unit MPZ</th>
                            <th class="w-28 px-4 py-3">Status</th>
                            <?php if ($canManage): ?>
                                <th class="w-36 px-5 py-3 text-right">Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-cool-gray/80">
                        <?php foreach ($categories as $idx => $cat): ?>
                            <?php $cid = (int) $cat['id']; $isActive = (int) ($cat['is_active'] ?? 0) === 1; ?>
                            <tr class="hover:bg-row-hover">
                                <td class="px-5 py-3.5 text-center text-xs font-semibold tabular-nums text-slate-500"><?= $idx + 1 ?></td>
                                <td class="px-4 py-3.5">
                                    <p class="font-semibold text-midnight"><?= esc($cat['name']) ?></p>
                                    <?php if (! empty($cat['description'])): ?>
                                        <p class="mt-0.5 text-xs text-slate-500"><?= esc($cat['description']) ?></p>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    <a href="<?= site_url('mpz?category_id=' . $cid) ?>" class="inline-flex min-w-8 items-center justify-center rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue hover:bg-blue-100"><?= (int) ($cat['unit_count'] ?? 0) ?></a>
                                </td>
                                <td class="px-4 py-3.5"><?= mpz_badge_html($isActive ? 'ACTIVE' : 'INACTIVE') ?></td>
                                <?php if ($canManage): ?>
                                    <td class="px-5 py-3.5 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" data-dialog-open="edit-cat-<?= $cid ?>" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-warn-bg text-warn-ink hover:bg-amber-200" title="Edit <?= esc($cat['name']) ?>" aria-label="Edit <?= esc($cat['name']) ?>">
                                                <span class="ms-icon ms-icon-sm" aria-hidden="true">edit</span>
                                            </button>
                                            <form method="post" action="<?= site_url('master/kategori/' . $cid . '/toggle') ?>" class="inline">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100" title="<?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?> <?= esc($cat['name']) ?>" aria-label="<?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?> <?= esc($cat['name']) ?>">
                                                    <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= $isActive ? 'pause' : 'play_arrow' ?></span>
                                                </button>
                                            </form>
                                            <form method="post" action="<?= site_url('master/kategori/' . $cid . '/hapus') ?>" class="inline" data-confirm="<?= esc('Hapus kategori ' . $cat['name'] . '?') ?>" data-confirm-btn="Ya, Hapus">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-err-bg text-err-ink hover:bg-red-200" title="Hapus <?= esc($cat['name']) ?>" aria-label="Hapus <?= esc($cat['name']) ?>">
                                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">delete</span>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php if ($canManage): ?>
    <?php foreach ($categories as $cat): ?>
        <?php $cid = (int) $cat['id']; ?>
        <dialog id="edit-cat-<?= $cid ?>" class="app-dialog mpz-quick-dialog w-[min(94vw,28rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog">
            <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
                <h2 class="text-base font-bold text-midnight">Edit Kategori MPZ</h2>
                <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup"><span class="ms-icon" aria-hidden="true">close</span></button>
            </div>
            <form method="post" action="<?= site_url('master/kategori/' . $cid . '/update') ?>" class="space-y-4 p-5">
                <?= csrf_field() ?>
                <div>
                    <label for="edit_cat_name_<?= $cid ?>" class="mb-1 block text-sm font-semibold text-midnight">Nama Kategori *</label>
                    <input type="text" id="edit_cat_name_<?= $cid ?>" name="name" class="<?= $inputTw ?>" value="<?= esc($cat['name']) ?>" minlength="2" maxlength="120" required>
                </div>
                <div>
                    <label for="edit_cat_desc_<?= $cid ?>" class="mb-1 block text-sm font-semibold text-midnight">Deskripsi (Opsional)</label>
                    <textarea id="edit_cat_desc_<?= $cid ?>" name="description" rows="2" maxlength="500" class="<?= $inputTw ?>" placeholder="Keterangan singkat kategori"><?= esc((string) ($cat['description'] ?? '')) ?></textarea>
                </div>
                <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                    <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan</button>
                </div>
            </form>
        </dialog>
    <?php endforeach; ?>

    <dialog id="add-category-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,28rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog">
        <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
            <h2 class="text-base font-bold text-midnight">Tambah Kategori MPZ</h2>
            <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup"><span class="ms-icon" aria-hidden="true">close</span></button>
        </div>
        <form method="post" action="<?= site_url('master/kategori') ?>" class="space-y-4 p-5">
            <?= csrf_field() ?>
            <div>
                <label for="add_cat_name" class="mb-1 block text-sm font-semibold text-midnight">Nama Kategori *</label>
                <input type="text" id="add_cat_name" name="name" class="<?= $inputTw ?>" placeholder="Contoh: Pondok Pesantren" minlength="2" maxlength="120" required>
            </div>
            <div>
                <label for="add_cat_desc" class="mb-1 block text-sm font-semibold text-midnight">Deskripsi (Opsional)</label>
                <textarea id="add_cat_desc" name="description" rows="2" maxlength="500" class="<?= $inputTw ?>" placeholder="Keterangan singkat kategori"></textarea>
            </div>
            <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
<?= $this->endSection() ?>
