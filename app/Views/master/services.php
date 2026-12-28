<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$inputTw = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
?>
<div class="mpz-page space-y-4">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Kelola Program</h1>
            <p class="mt-0.5 text-sm text-slate-600">Daftar program lama. Form penghimpunan hanya mendukung ZISWAF, Amaliyah Ramadan dan Amaliyah Qurban.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a
                href="<?= site_url('program/ziswaf') ?>"
                class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight shadow-card transition-colors hover:bg-soft-blue hover:border-royal-blue/40 sm:flex-none"
            >
                <span class="ms-icon ms-icon-sm" aria-hidden="true">arrow_back</span>
                <span>Kembali ke Program</span>
            </a>
            <?php if ($canManage): ?>
                <button
                    type="button"
                    data-dialog-open="add-service-dialog"
                    class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card transition-colors hover:bg-royal-blue-hover sm:flex-none"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                    <span>Tambah Program</span>
                </button>
            <?php endif; ?>
        </div>
    </header>

    <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card" aria-label="Daftar program">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray px-4 py-3.5 sm:px-5">
            <h2 class="text-sm font-bold text-midnight">Daftar Program</h2>
            <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= (int) ($activeCount ?? 0) ?> aktif dari <?= count($services) ?></span>
        </div>

        <div class="hidden overflow-x-auto lg:block">
            <table class="w-full border-collapse text-left text-sm">
                <thead class="bg-table-head text-xs font-bold text-slate-600">
                    <tr>
                        <th class="px-4 py-3 sm:px-5">Kode</th>
                        <th class="px-4 py-3">Nama Program</th>
                        <th class="px-4 py-3">Periode</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right sm:px-5">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-cool-gray/80">
                    <?php foreach ($services as $s): ?>
                        <?php
                        $sid      = (int) $s['id'];
                        $isActive = (int) ($s['is_active'] ?? 0) === 1;
                        $progUrl  = site_url('program/' . strtolower((string) $s['code']));
                        ?>
                        <tr class="transition-colors hover:bg-row-hover">
                            <td class="whitespace-nowrap px-4 py-3.5 align-top sm:px-5">
                                <span class="inline-flex rounded-md bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-midnight"><?= esc($s['code']) ?></span>
                            </td>
                            <td class="px-4 py-3.5 align-top">
                                <a href="<?= esc($progUrl) ?>" class="font-semibold text-midnight hover:text-royal-blue hover:underline"><?= esc($s['name']) ?></a>
                                <?php if (! empty($s['description'])): ?>
                                    <div class="mt-0.5 max-w-xl text-xs text-slate-600"><?= esc($s['description']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 align-top text-sm tabular-nums text-slate-700"><?= (int) $s['period_count'] ?> periode</td>
                            <td class="whitespace-nowrap px-4 py-3.5 align-top"><?= $isActive ? mpz_badge_html('ACTIVE') : mpz_badge_html('INACTIVE') ?></td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-right align-top sm:px-5">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <a
                                        href="<?= esc($progUrl) ?>"
                                        class="inline-flex min-h-10 items-center gap-1 rounded-[10px] bg-soft-blue px-3 text-xs font-semibold text-royal-blue transition-colors hover:bg-info-bg"
                                    >
                                        <span class="ms-icon ms-icon-sm" aria-hidden="true">open_in_new</span>
                                        <span>Buka</span>
                                    </a>
                                    <?php if ($canManage): ?>
                                        <button
                                            type="button"
                                            data-dialog-open="edit-service-<?= $sid ?>"
                                            class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-warn-bg text-warn-ink transition-colors hover:bg-amber-200"
                                            title="Edit program"
                                            aria-label="Edit <?= esc($s['name']) ?>"
                                        >
                                            <span class="ms-icon ms-icon-sm" aria-hidden="true">edit</span>
                                        </button>
                                        <form
                                            method="post"
                                            action="<?= site_url('master/layanan/' . $sid . '/toggle') ?>"
                                            hx-boost="false"
                                            class="inline"
                                            data-confirm="<?= esc(($isActive ? 'Nonaktifkan' : 'Aktifkan') . ' program ' . $s['name'] . '?') ?>"
                                            data-confirm-btn="<?= $isActive ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan' ?>"
                                            data-confirm-color="<?= $isActive ? '#dc2626' : '#15803d' ?>"
                                        >
                                            <?= csrf_field() ?>
                                            <button
                                                type="submit"
                                                class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-[10px] border-0 transition-colors <?= $isActive ? 'bg-err-bg text-err-ink hover:bg-red-200' : 'bg-ok-bg text-ok-ink hover:bg-emerald-200' ?>"
                                                title="<?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>"
                                                aria-label="<?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?> <?= esc($s['name']) ?>"
                                            >
                                                <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= $isActive ? 'block' : 'check_circle' ?></span>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="divide-y divide-cool-gray lg:hidden">
            <?php foreach ($services as $s): ?>
                <?php
                $sid      = (int) $s['id'];
                $isActive = (int) ($s['is_active'] ?? 0) === 1;
                $progUrl  = site_url('program/' . strtolower((string) $s['code']));
                ?>
                <article class="space-y-2.5 p-4">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <span class="inline-flex rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[0.68rem] font-semibold text-midnight"><?= esc($s['code']) ?></span>
                            <h3 class="mt-1 text-sm font-bold text-midnight"><?= esc($s['name']) ?></h3>
                        </div>
                        <div class="shrink-0"><?= $isActive ? mpz_badge_html('ACTIVE') : mpz_badge_html('INACTIVE') ?></div>
                    </div>
                    <?php if (! empty($s['description'])): ?>
                        <p class="text-xs text-slate-600"><?= esc($s['description']) ?></p>
                    <?php endif; ?>
                    <p class="text-xs font-medium text-slate-700"><?= (int) $s['period_count'] ?> periode</p>
                    <div class="flex flex-wrap gap-2 pt-1">
                        <a href="<?= esc($progUrl) ?>" class="inline-flex min-h-10 flex-1 items-center justify-center gap-1 rounded-[10px] bg-soft-blue px-3 text-xs font-semibold text-royal-blue">
                            <span>Buka Program</span>
                        </a>
                        <?php if ($canManage): ?>
                            <button type="button" data-dialog-open="edit-service-<?= $sid ?>" class="inline-flex min-h-10 flex-1 cursor-pointer items-center justify-center gap-1 rounded-[10px] border-0 bg-warn-bg px-3 text-xs font-semibold text-warn-ink">
                                <span>Edit</span>
                            </button>
                            <form
                                method="post"
                                action="<?= site_url('master/layanan/' . $sid . '/toggle') ?>"
                                hx-boost="false"
                                class="flex-1"
                                data-confirm="<?= esc(($isActive ? 'Nonaktifkan' : 'Aktifkan') . ' program ' . $s['name'] . '?') ?>"
                                data-confirm-btn="<?= $isActive ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan' ?>"
                                data-confirm-color="<?= $isActive ? '#dc2626' : '#15803d' ?>"
                            >
                                <?= csrf_field() ?>
                                <button type="submit" class="inline-flex min-h-10 w-full cursor-pointer items-center justify-center rounded-[10px] border-0 px-3 text-xs font-semibold <?= $isActive ? 'bg-err-bg text-err-ink' : 'bg-ok-bg text-ok-ink' ?>">
                                    <?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<?php if ($canManage): ?>
    <dialog id="add-service-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,34rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="add-srv-title">
        <div class="flex shrink-0 items-center justify-between gap-3 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
            <h2 id="add-srv-title" class="text-base font-bold text-midnight">Tambah Program Baru</h2>
            <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
                <span class="ms-icon" aria-hidden="true">close</span>
            </button>
        </div>
        <form method="post" action="<?= site_url('master/layanan') ?>" hx-boost="false" class="flex min-h-0 flex-1 flex-col">
            <?= csrf_field() ?>
            <div class="min-h-0 flex-1 space-y-3.5 overflow-y-auto p-5">
                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <div>
                        <label for="srv_code" class="mb-1 block text-xs font-semibold text-midnight">Kode Program *</label>
                        <input type="text" id="srv_code" name="code" class="<?= $inputTw ?>" value="<?= esc(old('code')) ?>" placeholder="PROGRAM_SOSIAL" required>
                    </div>
                    <div>
                        <label for="srv_sort" class="mb-1 block text-xs font-semibold text-midnight">Urutan Tampil</label>
                        <input type="number" id="srv_sort" name="sort_order" class="<?= $inputTw ?>" value="<?= esc(old('sort_order', '40')) ?>">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="srv_name" class="mb-1 block text-xs font-semibold text-midnight">Nama Program *</label>
                        <input type="text" id="srv_name" name="name" class="<?= $inputTw ?>" value="<?= esc(old('name')) ?>" placeholder="Program Sosial Kemanusiaan" required>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="srv_desc" class="mb-1 block text-xs font-semibold text-midnight">Deskripsi Singkat</label>
                        <textarea id="srv_desc" name="description" class="<?= $inputTw ?>" rows="2"><?= esc(old('description')) ?></textarea>
                    </div>
                </div>
            </div>
            <div class="flex shrink-0 justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white/60 px-5 py-3.5">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Program</button>
            </div>
        </form>
    </dialog>

    <?php foreach ($services as $s): ?>
        <?php $sid = (int) $s['id']; ?>
        <dialog id="edit-service-<?= $sid ?>" class="app-dialog mpz-quick-dialog w-[min(94vw,34rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="edit-srv-title-<?= $sid ?>">
            <div class="flex shrink-0 items-center justify-between gap-3 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
                <div class="min-w-0">
                    <h2 id="edit-srv-title-<?= $sid ?>" class="text-base font-bold text-midnight">Edit <?= esc($s['name']) ?></h2>
                    <p class="mt-0.5 font-mono text-xs text-slate-600"><?= esc($s['code']) ?></p>
                </div>
                <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
                    <span class="ms-icon" aria-hidden="true">close</span>
                </button>
            </div>
            <form method="post" action="<?= site_url('master/layanan/' . $sid . '/update') ?>" hx-boost="false" class="flex min-h-0 flex-1 flex-col">
                <?= csrf_field() ?>
                <div class="min-h-0 flex-1 space-y-3.5 overflow-y-auto p-5">
                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="esrv_name_<?= $sid ?>" class="mb-1 block text-xs font-semibold text-midnight">Nama Program *</label>
                            <input type="text" id="esrv_name_<?= $sid ?>" name="name" class="<?= $inputTw ?>" value="<?= esc($s['name']) ?>" required>
                        </div>
                        <div class="sm:col-span-2">
                            <label for="esrv_sort_<?= $sid ?>" class="mb-1 block text-xs font-semibold text-midnight">Urutan Tampil</label>
                            <input type="number" id="esrv_sort_<?= $sid ?>" name="sort_order" class="<?= $inputTw ?>" value="<?= (int) ($s['sort_order'] ?? 100) ?>">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="esrv_desc_<?= $sid ?>" class="mb-1 block text-xs font-semibold text-midnight">Deskripsi Singkat</label>
                            <textarea id="esrv_desc_<?= $sid ?>" name="description" class="<?= $inputTw ?>" rows="2"><?= esc((string) ($s['description'] ?? '')) ?></textarea>
                        </div>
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
<?= $this->endSection() ?>
