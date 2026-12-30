<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$inputTw = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
?>
<div class="mx-auto max-w-6xl space-y-5">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Data Kanal</h1>
            <p class="mt-0.5 text-sm text-slate-600">Kelola kanal kemitraan MPZ berinduk <strong>Internal</strong> (seperti Mitra / Cabang) dan <strong>Eksternal</strong>.</p>
        </div>
        <?php if ($canManage): ?>
            <button type="button" data-dialog-open="add-channel-dialog" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card hover:bg-royal-blue-hover">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                <span>Tambah Kanal</span>
            </button>
        <?php endif; ?>
    </header>

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Total Kanal</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-midnight"><?= (int) $stats['total'] ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Induk Internal</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-700"><?= (int) $stats['internal'] ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Induk Eksternal</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-royal-blue"><?= (int) $stats['external'] ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Kanal Aktif</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-midnight"><?= (int) $stats['active'] ?></p>
        </article>
    </section>

    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
        <form method="get" action="<?= site_url('master/kanal') ?>" class="grid grid-cols-1 items-end gap-3 sm:grid-cols-[minmax(0,1.5fr)_minmax(0,0.8fr)_auto]">
            <div>
                <label for="ch_q" class="mb-1 block text-xs font-semibold text-slate-700">Cari Kanal</label>
                <input type="search" id="ch_q" name="q" class="<?= $inputTw ?>" value="<?= esc($filters['q']) ?>" placeholder="Kode atau nama kanal...">
            </div>
            <div>
                <label for="ch_parent" class="mb-1 block text-xs font-semibold text-slate-700">Induk Kanal</label>
                <select id="ch_parent" name="parent_type" class="<?= $inputTw ?>">
                    <option value="">Semua Induk</option>
                    <option value="INTERNAL" <?= $filters['parent_type'] === 'INTERNAL' ? 'selected' : '' ?>>Internal</option>
                    <option value="EXTERNAL" <?= $filters['parent_type'] === 'EXTERNAL' ? 'selected' : '' ?>>Eksternal</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">Filter</button>
                <a href="<?= site_url('master/kanal') ?>" class="inline-flex min-h-11 items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">Reset</a>
            </div>
        </form>
    </section>

    <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
        <div class="flex items-center justify-between border-b border-cool-gray px-5 py-3">
            <h2 class="text-sm font-bold text-midnight">Daftar Kanal</h2>
            <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= count($channels) ?> kanal</span>
        </div>

        <?php if ($channels === []): ?>
            <p class="px-5 py-10 text-center text-sm text-slate-500">Belum ada data kanal yang cocok.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead class="bg-table-head text-xs font-bold uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="px-5 py-3">Kode</th>
                            <th class="px-4 py-3">Nama Kanal</th>
                            <th class="px-4 py-3">Induk</th>
                            <th class="px-4 py-3">Sub-Tipe</th>
                            <th class="px-4 py-3 text-center">Unit MPZ</th>
                            <th class="px-4 py-3">Status</th>
                            <?php if ($canManage): ?>
                                <th class="px-5 py-3 text-right">Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-cool-gray/80">
                        <?php foreach ($channels as $ch): ?>
                            <?php $cid = (int) $ch['id']; $isActive = (int) ($ch['is_active'] ?? 0) === 1; ?>
                            <tr class="hover:bg-row-hover">
                                <td class="px-5 py-3.5 font-mono text-xs font-semibold text-slate-700"><?= esc($ch['code']) ?></td>
                                <td class="px-4 py-3.5">
                                    <p class="font-semibold text-midnight"><?= esc($ch['name']) ?></p>
                                    <?php if (! empty($ch['description'])): ?>
                                        <p class="mt-0.5 text-xs text-slate-500"><?= esc($ch['description']) ?></p>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3.5"><?= mpz_badge_html((string) ($ch['parent_type'] ?? 'INTERNAL')) ?></td>
                                <td class="px-4 py-3.5 text-xs font-semibold text-slate-700"><?= ! empty($ch['sub_type']) ? esc($ch['sub_type']) : '—' ?></td>
                                <td class="px-4 py-3.5 text-center">
                                    <a href="<?= site_url('mpz?channel_id=' . $cid) ?>" class="inline-flex min-w-8 items-center justify-center rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue hover:bg-blue-100"><?= (int) ($ch['unit_count'] ?? 0) ?></a>
                                </td>
                                <td class="px-4 py-3.5"><?= mpz_badge_html($isActive ? 'ACTIVE' : 'INACTIVE') ?></td>
                                <?php if ($canManage): ?>
                                    <td class="px-5 py-3.5 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" data-dialog-open="edit-channel-<?= $cid ?>" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-warn-bg text-warn-ink hover:bg-amber-200" title="Edit"><span class="ms-icon ms-icon-sm">edit</span></button>
                                            <form method="post" action="<?= site_url('master/kanal/' . $cid . '/toggle') ?>" class="inline">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100" title="<?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>"><span class="ms-icon ms-icon-sm"><?= $isActive ? 'pause' : 'play_arrow' ?></span></button>
                                            </form>
                                            <form method="post" action="<?= site_url('master/kanal/' . $cid . '/hapus') ?>" class="inline" data-confirm="<?= esc('Hapus kanal ' . $ch['name'] . '?') ?>" data-confirm-btn="Ya, Hapus">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-err-bg text-err-ink hover:bg-red-200" title="Hapus"><span class="ms-icon ms-icon-sm">delete</span></button>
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
    <?php foreach ($channels as $ch): ?>
        <?php $cid = (int) $ch['id']; ?>
        <dialog id="edit-channel-<?= $cid ?>" class="app-dialog mpz-quick-dialog w-[min(94vw,32rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog">
            <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
                <h2 class="text-base font-bold text-midnight">Edit Kanal</h2>
                <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1"><span class="ms-icon">close</span></button>
            </div>
            <form method="post" action="<?= site_url('master/kanal/' . $cid . '/update') ?>" class="space-y-4 p-5">
                <?= csrf_field() ?>
                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Kode *</label>
                        <input type="text" name="code" class="<?= $inputTw ?> font-mono uppercase" value="<?= esc($ch['code']) ?>" maxlength="40" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Urutan</label>
                        <input type="number" name="sort_order" class="<?= $inputTw ?>" value="<?= (int) ($ch['sort_order'] ?? 0) ?>">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Nama Kanal *</label>
                        <input type="text" name="name" class="<?= $inputTw ?>" value="<?= esc($ch['name']) ?>" maxlength="120" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Induk *</label>
                        <select name="parent_type" class="<?= $inputTw ?>" required>
                            <option value="INTERNAL" <?= ($ch['parent_type'] ?? '') === 'INTERNAL' ? 'selected' : '' ?>>Internal</option>
                            <option value="EXTERNAL" <?= ($ch['parent_type'] ?? '') === 'EXTERNAL' ? 'selected' : '' ?>>Eksternal</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Sub-Tipe (Internal)</label>
                        <select name="sub_type" class="<?= $inputTw ?>">
                            <option value="">Tidak ada / Otomatis</option>
                            <option value="MITRA" <?= ($ch['sub_type'] ?? '') === 'MITRA' ? 'selected' : '' ?>>Mitra</option>
                            <option value="CABANG" <?= ($ch['sub_type'] ?? '') === 'CABANG' ? 'selected' : '' ?>>Cabang</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Deskripsi</label>
                        <textarea name="description" rows="2" class="<?= $inputTw ?>"><?= esc((string) ($ch['description'] ?? '')) ?></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                    <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan</button>
                </div>
            </form>
        </dialog>
    <?php endforeach; ?>

    <dialog id="add-channel-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,32rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog">
        <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
            <h2 class="text-base font-bold text-midnight">Tambah Kanal Baru</h2>
            <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1"><span class="ms-icon">close</span></button>
        </div>
        <form method="post" action="<?= site_url('master/kanal') ?>" class="space-y-4 p-5">
            <?= csrf_field() ?>
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Kode *</label>
                    <input type="text" name="code" class="<?= $inputTw ?> font-mono uppercase" placeholder="EXTERNAL_KAMPUS" maxlength="40" required>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Urutan</label>
                    <input type="number" name="sort_order" class="<?= $inputTw ?>" value="40">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-midnight">Nama Kanal *</label>
                    <input type="text" name="name" class="<?= $inputTw ?>" placeholder="Eksternal — Mitra Kampus" maxlength="120" required>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Induk *</label>
                    <select name="parent_type" class="<?= $inputTw ?>" required>
                        <option value="INTERNAL">Internal</option>
                        <option value="EXTERNAL">Eksternal</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Sub-Tipe (Internal)</label>
                    <select name="sub_type" class="<?= $inputTw ?>">
                        <option value="">Tidak ada / Otomatis</option>
                        <option value="MITRA">Mitra</option>
                        <option value="CABANG">Cabang</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-midnight">Deskripsi</label>
                    <textarea name="description" rows="2" class="<?= $inputTw ?>" placeholder="Keterangan kanal kemitraan"></textarea>
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Kanal</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
<?= $this->endSection() ?>
