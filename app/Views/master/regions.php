<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$inputTw = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
?>
<div class="mx-auto max-w-7xl space-y-5">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Data Regional</h1>
            <p class="mt-0.5 text-sm text-slate-600">Kelola pembagian wilayah/regional untuk pengelompokan unit MPZ dan cakupan Koordinator Regional.</p>
        </div>
        <?php if ($canManage): ?>
            <button type="button" data-dialog-open="add-region-dialog" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card transition-colors hover:bg-royal-blue-hover">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">add_location_alt</span>
                <span>Tambah Regional</span>
            </button>
        <?php endif; ?>
    </header>

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-4" aria-label="Ringkasan regional">
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Total Regional</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-midnight"><?= (int) $stats['total'] ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Aktif</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-700"><?= (int) $stats['active'] ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Tipe Cabang</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-royal-blue"><?= (int) $stats['cabang'] ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Tipe Mitra</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-slate-700"><?= (int) $stats['mitra'] ?></p>
        </article>
    </section>

    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
        <form method="get" action="<?= site_url('master/regional') ?>" hx-get="<?= site_url('master/regional') ?>" hx-target="#regions-results" hx-select="#regions-results" hx-swap="outerHTML" hx-push-url="true" class="grid grid-cols-1 items-end gap-3 sm:grid-cols-[minmax(0,1.5fr)_minmax(0,0.8fr)_minmax(0,0.8fr)_auto]">
            <div>
                <label for="reg_q" class="mb-1 block text-xs font-semibold text-slate-700">Cari Regional</label>
                <input type="search" id="reg_q" name="q" class="<?= $inputTw ?>" value="<?= esc($filters['q']) ?>" placeholder="Kode, nama regional, provinsi...">
            </div>
            <div>
                <label for="reg_type" class="mb-1 block text-xs font-semibold text-slate-700">Tipe</label>
                <select id="reg_type" name="relationship_type" class="<?= $inputTw ?>">
                    <option value="">Semua Tipe</option>
                    <option value="CABANG" <?= $filters['relationship_type'] === 'CABANG' ? 'selected' : '' ?>>Cabang</option>
                    <option value="MITRA" <?= $filters['relationship_type'] === 'MITRA' ? 'selected' : '' ?>>Mitra</option>
                </select>
            </div>
            <div>
                <label for="reg_status" class="mb-1 block text-xs font-semibold text-slate-700">Status</label>
                <select id="reg_status" name="status" class="<?= $inputTw ?>">
                    <option value="">Semua Status</option>
                    <option value="ACTIVE" <?= $filters['status'] === 'ACTIVE' ? 'selected' : '' ?>>Aktif</option>
                    <option value="INACTIVE" <?= $filters['status'] === 'INACTIVE' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">Filter</button>
                <a href="<?= site_url('master/regional') ?>" class="inline-flex min-h-11 items-center justify-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">Reset</a>
            </div>
        </form>
    </section>

    <div id="regions-results">
        <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
            <div class="flex items-center justify-between border-b border-cool-gray px-5 py-3">
                <h2 class="text-sm font-bold text-midnight">Daftar Regional</h2>
                <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= count($regions) ?> regional</span>
            </div>

            <?php if ($regions === []): ?>
                <p class="px-5 py-10 text-center text-sm text-slate-500">Belum ada data regional yang sesuai filter.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead class="bg-table-head text-xs font-bold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th class="px-5 py-3">Kode</th>
                                <th class="px-4 py-3">Nama Regional</th>
                                <th class="px-4 py-3">Provinsi</th>
                                <th class="px-4 py-3">Tipe</th>
                                <th class="px-4 py-3 text-center">Unit MPZ</th>
                                <th class="px-4 py-3 text-center">Sekolah</th>
                                <th class="px-4 py-3 text-center">Koordinator</th>
                                <th class="px-4 py-3">Status</th>
                                <?php if ($canManage): ?>
                                    <th class="px-5 py-3 text-right">Aksi</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-cool-gray/80">
                            <?php foreach ($regions as $rg): ?>
                                <?php
                                $rid         = (int) $rg['id'];
                                $isActive    = ($rg['status'] ?? 'ACTIVE') === 'ACTIVE';
                                $schoolCount = (int) ($rg['school_count'] ?? 0);
                                $confirmMsg  = 'Hapus regional ' . $rg['name'] . '?';
                                if ($schoolCount > 0) {
                                    $confirmMsg .= ' ' . $schoolCount . ' data sekolah akan dilepas dari regional ini (data sekolah tetap tersimpan).';
                                }
                                ?>
                                <tr class="hover:bg-row-hover">
                                    <td class="px-5 py-3.5 font-mono text-xs font-semibold text-slate-700"><?= esc($rg['code']) ?></td>
                                    <td class="px-4 py-3.5">
                                        <p class="font-semibold text-midnight"><?= esc($rg['name']) ?></p>
                                        <?php if (! empty($rg['description'])): ?>
                                            <p class="mt-0.5 text-xs text-slate-500"><?= esc($rg['description']) ?></p>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5 text-slate-700"><?= esc($rg['province'] ?: '—') ?></td>
                                    <td class="px-4 py-3.5"><?= mpz_badge_html((string) ($rg['relationship_type'] ?? 'MITRA')) ?></td>
                                    <td class="px-4 py-3.5 text-center">
                                        <?php if ($canManage): ?>
                                            <button type="button" data-dialog-open="manage-region-units-<?= $rid ?>" class="inline-flex min-w-8 cursor-pointer items-center justify-center gap-1 rounded-full border-0 bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue hover:bg-blue-100" title="Atur daftar MPZ di regional ini">
                                                <span><?= (int) ($rg['unit_count'] ?? 0) ?></span>
                                            </button>
                                        <?php else: ?>
                                            <a href="<?= site_url('mpz?region_id=' . $rid) ?>" class="inline-flex min-w-8 items-center justify-center rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue hover:bg-blue-100"><?= (int) ($rg['unit_count'] ?? 0) ?></a>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        <?php if ($schoolCount > 0 && ! empty($canReadSchools)): ?>
                                            <a href="<?= site_url('sekolah-al-azhar?region_id=' . $rid) ?>" class="inline-flex min-w-8 items-center justify-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-bold tabular-nums text-slate-700 hover:bg-blue-100 hover:text-royal-blue" title="Lihat sekolah di regional ini"><?= $schoolCount ?></a>
                                        <?php else: ?>
                                            <span class="text-xs font-bold tabular-nums text-slate-700"><?= $schoolCount ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5 text-center text-xs font-bold tabular-nums text-slate-700"><?= (int) ($rg['coord_count'] ?? 0) ?></td>
                                    <td class="px-4 py-3.5"><?= mpz_badge_html($isActive ? 'ACTIVE' : 'INACTIVE') ?></td>
                                    <?php if ($canManage): ?>
                                        <td class="px-5 py-3.5 text-right">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button type="button" data-dialog-open="manage-region-units-<?= $rid ?>" class="inline-flex h-9 cursor-pointer items-center gap-1 rounded-lg border border-royal-blue/30 bg-soft-blue px-2.5 text-xs font-semibold text-royal-blue hover:bg-blue-100" title="Pilih MPZ untuk regional ini">
                                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">domain</span>
                                                    <span>Kelola MPZ</span>
                                                </button>
                                                <button type="button" data-dialog-open="edit-region-<?= $rid ?>" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-warn-bg text-warn-ink hover:bg-amber-200" title="Edit regional" aria-label="Edit <?= esc($rg['name']) ?>">
                                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">edit</span>
                                                </button>
                                                <form method="post" action="<?= site_url('master/regional/' . $rid . '/toggle') ?>" class="inline">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100" title="<?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>" aria-label="Ubah status <?= esc($rg['name']) ?>">
                                                        <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= $isActive ? 'pause' : 'play_arrow' ?></span>
                                                    </button>
                                                </form>
                                                <form method="post" action="<?= site_url('master/regional/' . $rid . '/hapus') ?>" class="inline" data-confirm="<?= esc($confirmMsg) ?>" data-confirm-btn="Ya, Hapus">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-err-bg text-err-ink hover:bg-red-200" title="Hapus regional" aria-label="Hapus <?= esc($rg['name']) ?>">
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

        <?php if ($canManage): ?>
            <?php
            $allUnitsList = is_array($allUnits ?? null) ? $allUnits : [];
            $regUnitMap   = is_array($unitsByRegion ?? null) ? $unitsByRegion : [];
            ?>
            <?php foreach ($regions as $rg): ?>
                <?php
                $rid         = (int) $rg['id'];
                $assignedSet = array_flip($regUnitMap[$rid] ?? []);
                ?>
                <dialog id="manage-region-units-<?= $rid ?>" class="app-dialog mpz-quick-dialog w-[min(94vw,40rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="manage-reg-units-title-<?= $rid ?>">
                    <div class="flex shrink-0 items-center justify-between gap-3 border-b border-cool-gray px-5 py-4">
                        <div class="min-w-0">
                            <h2 id="manage-reg-units-title-<?= $rid ?>" class="truncate text-base font-bold text-midnight">Kelola MPZ — <?= esc($rg['name']) ?></h2>
                            <p class="mt-0.5 text-xs text-slate-600">Centang unit MPZ yang berada di bawah regional ini. Koordinator Regional otomatis melihat seluruh unit yang dicentang.</p>
                        </div>
                        <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup"><span class="ms-icon">close</span></button>
                    </div>
                    <form method="post" action="<?= site_url('master/regional/' . $rid . '/mpz') ?>" class="flex min-h-0 flex-1 flex-col" data-region-units-form="1">
                        <?= csrf_field() ?>
                        <div class="min-h-0 flex-1 space-y-3 overflow-y-auto p-5">
                            <?php if ($allUnitsList === []): ?>
                                <p class="py-8 text-center text-sm text-slate-500">Belum ada unit MPZ yang terdaftar.</p>
                            <?php else: ?>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <input type="search" class="<?= $inputTw ?> sm:flex-1" placeholder="Cari nama MPZ, kategori, atau kota..." data-region-unit-search="1">
                                    <span class="rounded-full bg-soft-blue px-3 py-1 text-xs font-bold tabular-nums text-royal-blue"><span data-region-unit-count="1"><?= count($assignedSet) ?></span> dipilih</span>
                                </div>
                                <div class="max-h-80 divide-y divide-cool-gray/70 overflow-y-auto rounded-xl border border-cool-gray bg-white">
                                    <?php foreach ($allUnitsList as $u): ?>
                                        <?php
                                        $uid        = (int) $u['id'];
                                        $checked    = isset($assignedSet[$uid]);
                                        $otherRegId = (int) ($u['region_id'] ?? 0);
                                        $hasOther   = $otherRegId > 0 && $otherRegId !== $rid;
                                        $locText    = mpz_unit_location($u);
                                        $searchText = mb_strtolower(trim(($u['name'] ?? '') . ' ' . ($u['category_name'] ?? '') . ' ' . $locText . ' ' . ($u['region_name'] ?? '')));
                                        ?>
                                        <label
                                            class="flex cursor-pointer items-center gap-3 px-3.5 py-2.5 text-sm transition-colors hover:bg-row-hover <?= $checked ? 'bg-soft-blue/40' : '' ?>"
                                            data-region-unit-item="1"
                                            data-search="<?= esc($searchText) ?>"
                                        >
                                            <input type="checkbox" name="unit_ids[]" value="<?= $uid ?>" class="h-4 w-4 shrink-0 accent-royal-blue" <?= $checked ? 'checked' : '' ?> data-region-unit-check="1">
                                            <div class="min-w-0 flex-1">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="font-semibold text-midnight"><?= esc($u['name']) ?></span>
                                                    <?php if (! empty($u['category_name'])): ?>
                                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[0.68rem] font-semibold text-slate-700"><?= esc($u['category_name']) ?></span>
                                                    <?php endif; ?>
                                                    <?php if (($u['partnership_status'] ?? 'ACTIVE') !== 'ACTIVE'): ?>
                                                        <span class="rounded-full bg-err-bg px-2 py-0.5 text-[0.68rem] font-semibold text-err-ink">Nonaktif</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                                    <?php if ($locText !== ''): ?>
                                                        <span><?= esc($locText) ?></span>
                                                    <?php endif; ?>
                                                    <?php if ($checked): ?>
                                                        <span class="font-semibold text-ok-ink">Regional ini</span>
                                                    <?php elseif ($hasOther && ! empty($u['region_name'])): ?>
                                                        <span class="font-semibold text-warn-ink">Saat ini: <?= esc($u['region_name']) ?> (akan dipindah)</span>
                                                    <?php else: ?>
                                                        <span>Belum ada regional</span>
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
                            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan MPZ Regional</button>
                        </div>
                    </form>
                </dialog>

                <dialog id="edit-region-<?= $rid ?>" class="app-dialog mpz-quick-dialog w-[min(94vw,34rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="edit-reg-title-<?= $rid ?>">
                    <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
                        <h2 id="edit-reg-title-<?= $rid ?>" class="text-base font-bold text-midnight">Edit Regional</h2>
                        <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup"><span class="ms-icon">close</span></button>
                    </div>
                    <form method="post" action="<?= site_url('master/regional/' . $rid . '/update') ?>" class="space-y-4 p-5">
                        <?= csrf_field() ?>
                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-sm font-semibold text-midnight">Kode *</label>
                                <input type="text" name="code" class="<?= $inputTw ?> font-mono uppercase" value="<?= esc($rg['code']) ?>" maxlength="40" required>
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-semibold text-midnight">Tipe *</label>
                                <select name="relationship_type" class="<?= $inputTw ?>" required>
                                    <option value="MITRA" <?= ($rg['relationship_type'] ?? '') === 'MITRA' ? 'selected' : '' ?>>Mitra</option>
                                    <option value="CABANG" <?= ($rg['relationship_type'] ?? '') === 'CABANG' ? 'selected' : '' ?>>Cabang</option>
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="mb-1 block text-sm font-semibold text-midnight">Nama Regional *</label>
                                <input type="text" name="name" class="<?= $inputTw ?>" value="<?= esc($rg['name']) ?>" maxlength="120" required>
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-semibold text-midnight">Provinsi Utama</label>
                                <select name="province" class="<?= $inputTw ?>">
                                    <option value="">Lintas Provinsi / Opsional</option>
                                    <?php foreach ($provinces as $prov): ?>
                                        <option value="<?= esc($prov) ?>" <?= ($rg['province'] ?? '') === $prov ? 'selected' : '' ?>><?= esc($prov) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-semibold text-midnight">Warna Badge</label>
                                <select name="accent_color" class="<?= $inputTw ?>">
                                    <?php foreach ($accentOptions as $ck => $cl): ?>
                                        <option value="<?= esc($ck) ?>" <?= ($rg['accent_color'] ?? 'blue') === $ck ? 'selected' : '' ?>><?= esc($cl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="mb-1 block text-sm font-semibold text-midnight">Yayasan / Induk</label>
                                <input type="text" name="foundation_name" class="<?= $inputTw ?>" value="<?= esc((string) ($rg['foundation_name'] ?? '')) ?>" maxlength="160">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="mb-1 block text-sm font-semibold text-midnight">Deskripsi</label>
                                <textarea name="description" rows="2" class="<?= $inputTw ?>"><?= esc((string) ($rg['description'] ?? '')) ?></textarea>
                            </div>
                        </div>
                        <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                            <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan</button>
                        </div>
                    </form>
                </dialog>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($canManage): ?>
<dialog id="add-region-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,34rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="add-reg-title">
    <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
        <h2 id="add-reg-title" class="text-base font-bold text-midnight">Tambah Regional Baru</h2>
        <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup"><span class="ms-icon">close</span></button>
    </div>
    <form method="post" action="<?= site_url('master/regional') ?>" class="space-y-4 p-5">
        <?= csrf_field() ?>
        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
            <div>
                <label for="new_reg_code" class="mb-1 block text-sm font-semibold text-midnight">Kode *</label>
                <input type="text" id="new_reg_code" name="code" class="<?= $inputTw ?> font-mono uppercase" placeholder="REG-JABAR" maxlength="40" required>
            </div>
            <div>
                <label for="new_reg_type" class="mb-1 block text-sm font-semibold text-midnight">Tipe *</label>
                <select id="new_reg_type" name="relationship_type" class="<?= $inputTw ?>" required>
                    <option value="MITRA">Mitra</option>
                    <option value="CABANG">Cabang</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label for="new_reg_name" class="mb-1 block text-sm font-semibold text-midnight">Nama Regional *</label>
                <input type="text" id="new_reg_name" name="name" class="<?= $inputTw ?>" placeholder="Jawa Barat" maxlength="120" required>
            </div>
            <div>
                <label for="new_reg_prov" class="mb-1 block text-sm font-semibold text-midnight">Provinsi Utama</label>
                <select id="new_reg_prov" name="province" class="<?= $inputTw ?>">
                    <option value="">Lintas Provinsi / Opsional</option>
                    <?php foreach ($provinces as $prov): ?>
                        <option value="<?= esc($prov) ?>"><?= esc($prov) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="new_reg_color" class="mb-1 block text-sm font-semibold text-midnight">Warna Badge</label>
                <select id="new_reg_color" name="accent_color" class="<?= $inputTw ?>">
                    <?php foreach ($accentOptions as $ck => $cl): ?>
                        <option value="<?= esc($ck) ?>"><?= esc($cl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label for="new_reg_found" class="mb-1 block text-sm font-semibold text-midnight">Yayasan / Induk</label>
                <input type="text" id="new_reg_found" name="foundation_name" class="<?= $inputTw ?>" placeholder="Opsional" maxlength="160">
            </div>
            <div class="sm:col-span-2">
                <label for="new_reg_desc" class="mb-1 block text-sm font-semibold text-midnight">Deskripsi</label>
                <textarea id="new_reg_desc" name="description" rows="2" class="<?= $inputTw ?>" placeholder="Keterangan wilayah koordinasi"></textarea>
            </div>
            <?php if (! empty($allUnits ?? [])): ?>
                <div class="sm:col-span-2">
                    <label for="new_reg_units" class="mb-1 block text-sm font-semibold text-midnight">Unit MPZ di Regional Ini (Opsional)</label>
                    <select id="new_reg_units" name="unit_ids[]" multiple class="tw-select w-full" data-tom-select="1" data-placeholder="Cari dan pilih unit MPZ...">
                        <?php foreach ($allUnits as $u): ?>
                            <option value="<?= (int) $u['id'] ?>"><?= esc(mpz_unit_label($u)) ?><?= ! empty($u['region_name']) ? ' [Saat ini: ' . esc($u['region_name']) . ']' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
        </div>
        <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
            <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Regional</button>
        </div>
    </form>
</dialog>
<?php endif; ?>
<?= $this->endSection() ?>
