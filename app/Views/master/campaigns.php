<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$inputTw = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
?>
<div class="mx-auto max-w-7xl space-y-5">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Data Campaign</h1>
            <p class="mt-0.5 text-sm text-slate-600">Daftar campaign penghimpunan dari Al Azhar Peduli maupun lokal beserta pemetaan layanannya untuk pilihan per baris akad di transaksi.</p>
        </div>
        <?php if ($canManage): ?>
            <div class="flex flex-wrap items-center gap-2">
                <form method="post" action="<?= site_url('master/campaign/sinkronkan') ?>" hx-boost="false" data-confirm="Tarik daftar campaign terbaru dari donasi.alazharpeduli.or.id? Pilihan Layanan yang sudah Anda atur tidak akan tertimpa." data-confirm-btn="Ya, Sinkronkan" data-confirm-color="#2563eb">
                    <?= csrf_field() ?>
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border border-royal-blue/30 bg-soft-blue px-4 text-sm font-semibold text-royal-blue hover:bg-blue-100">
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">sync</span>
                        <span>Sinkronkan dari Al Azhar Peduli</span>
                    </button>
                </form>
                <button type="button" data-dialog-open="add-campaign-dialog" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card hover:bg-royal-blue-hover">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                    <span>Tambah Campaign</span>
                </button>
            </div>
        <?php endif; ?>
    </header>

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Total Campaign</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-midnight"><?= (int) $stats['total'] ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Campaign Aktif</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-700"><?= (int) $stats['active'] ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Dari Al Azhar Peduli</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-royal-blue"><?= (int) ($stats['synced'] ?? 0) ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Realisasi MPZ Terverifikasi</p>
            <p class="mt-1 text-lg font-bold tabular-nums text-midnight"><?= esc(mpz_rupiah((int) $stats['realized_sum'])) ?></p>
        </article>
    </section>

    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
        <form method="get" action="<?= site_url('master/campaign') ?>" class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,0.85fr)_minmax(0,0.75fr)_minmax(0,0.7fr)_auto]">
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Cari Campaign</label>
                <input type="search" name="q" class="<?= $inputTw ?>" value="<?= esc($filters['q']) ?>" placeholder="Kode, nama, atau kategori...">
            </div>
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Layanan</label>
                <select name="service_code" class="<?= $inputTw ?>">
                    <option value="">Semua Filter Layanan</option>
                    <option value="ALL" <?= ($filters['service_code'] ?? '') === 'ALL' ? 'selected' : '' ?>>Berlaku Semua Layanan</option>
                    <?php foreach ($services as $sk => $sl): ?>
                        <option value="<?= esc($sk) ?>" <?= ($filters['service_code'] ?? '') === $sk ? 'selected' : '' ?>><?= esc($sl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Pilar Akad</label>
                <select name="akad_group" class="<?= $inputTw ?>">
                    <option value="">Semua Pilar</option>
                    <?php foreach ($groups as $gk => $gl): ?>
                        <option value="<?= esc($gk) ?>" <?= $filters['akad_group'] === $gk ? 'selected' : '' ?>><?= esc($gl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Status</label>
                <select name="status" class="<?= $inputTw ?>">
                    <option value="">Semua Status</option>
                    <?php foreach ($statuses as $sk => $sl): ?>
                        <option value="<?= esc($sk) ?>" <?= $filters['status'] === $sk ? 'selected' : '' ?>><?= esc($sl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">Filter</button>
                <a href="<?= site_url('master/campaign') ?>" class="inline-flex min-h-11 items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">Reset</a>
            </div>
        </form>
    </section>

    <section class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <?php if ($campaigns === []): ?>
            <div class="col-span-full rounded-2xl border border-cool-gray bg-white p-10 text-center shadow-card">
                <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-soft-blue text-royal-blue" aria-hidden="true">
                    <span class="ms-icon">campaign</span>
                </div>
                <p class="text-sm font-bold text-midnight">Belum ada data campaign</p>
                <p class="mt-1 text-xs text-slate-600">
                    <?= $canManage
                        ? 'Klik "Sinkronkan dari Al Azhar Peduli" untuk menarik daftar campaign dari donasi.alazharpeduli.or.id atau tambahkan campaign manual.'
                        : 'Belum ada campaign yang sesuai filter.' ?>
                </p>
            </div>
        <?php else: ?>
            <?php foreach ($campaigns as $cp): ?>
                <?php
                $cid      = (int) $cp['id'];
                $isSynced = ($cp['source'] ?? 'LOCAL') === 'ALAZHAR_PEDULI';
                $svcCode  = (string) ($cp['service_code'] ?? '');
                $svcLabel = $svcCode !== '' ? ($services[$svcCode] ?? $svcCode) : 'Semua Layanan';
                ?>
                <article class="flex flex-col justify-between gap-4 rounded-2xl border border-cool-gray bg-white p-5 shadow-card">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-mono text-xs font-semibold text-slate-500"><?= esc($cp['code']) ?></span>
                                    <?php if ($isSynced): ?>
                                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[0.65rem] font-bold text-emerald-900">Al Azhar Peduli</span>
                                    <?php else: ?>
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[0.65rem] font-semibold text-slate-600">Lokal</span>
                                    <?php endif; ?>
                                </div>
                                <h2 class="mt-1 text-base font-bold text-midnight"><?= esc($cp['name']) ?></h2>
                            </div>
                            <?= mpz_badge_html((string) ($cp['status'] ?? 'ACTIVE')) ?>
                        </div>

                        <div class="flex flex-wrap gap-1.5 text-xs">
                            <span class="rounded-full <?= $svcCode !== '' ? 'bg-soft-blue text-royal-blue' : 'bg-slate-100 text-slate-700' ?> px-2.5 py-0.5 font-semibold">
                                Layanan: <?= esc($svcLabel) ?>
                            </span>
                            <?php if (! empty($cp['akad_group'])): ?>
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 font-semibold text-slate-700"><?= esc($groups[$cp['akad_group']] ?? $cp['akad_group']) ?></span>
                            <?php endif; ?>
                            <?php if (! empty($cp['akad_item_name'])): ?>
                                <span class="rounded-full bg-violet-100 px-2.5 py-0.5 font-semibold text-violet-900"><?= esc($cp['akad_item_name']) ?></span>
                            <?php endif; ?>
                            <?php if (! empty($cp['external_category'])): ?>
                                <span class="rounded-full bg-amber-100 px-2.5 py-0.5 font-medium text-amber-900">Kategori: <?= esc($cp['external_category']) ?></span>
                            <?php endif; ?>
                            <?php if (! empty($cp['starts_at']) || ! empty($cp['ends_at'])): ?>
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-slate-600"><?= esc($cp['starts_at'] ?: '—') ?> s.d. <?= esc($cp['ends_at'] ?: '—') ?></span>
                            <?php endif; ?>
                        </div>

                        <?php if (! empty($cp['description'])): ?>
                            <p class="text-sm text-slate-600"><?= esc($cp['description']) ?></p>
                        <?php endif; ?>

                        <div class="flex items-center justify-between rounded-xl bg-cloud-white px-3.5 py-2.5 text-xs">
                            <span class="font-semibold text-slate-600">Realisasi MPZ (<?= (int) $cp['tx_count'] ?> transaksi)</span>
                            <span class="font-mono font-bold tabular-nums text-royal-blue"><?= esc(mpz_rupiah((int) $cp['realized_rp'])) ?></span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-cool-gray/70 pt-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="<?= site_url('penghimpunan/riwayat?campaign_id=' . $cid) ?>" class="inline-flex min-h-9 items-center gap-1 rounded-lg px-2 text-xs font-semibold text-royal-blue hover:bg-soft-blue">
                                <span class="ms-icon ms-icon-sm" aria-hidden="true">receipt_long</span>
                                <span>Lihat Transaksi</span>
                            </a>
                            <?php if (! empty($cp['external_url'])): ?>
                                <a href="<?= esc($cp['external_url']) ?>" target="_blank" rel="noopener noreferrer" hx-boost="false" class="inline-flex min-h-9 items-center gap-1 rounded-lg px-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 hover:text-midnight">
                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">open_in_new</span>
                                    <span>Halaman Donasi</span>
                                </a>
                            <?php endif; ?>
                        </div>
                        <?php if ($canManage): ?>
                            <div class="flex items-center gap-1.5">
                                <button type="button" data-dialog-open="edit-campaign-<?= $cid ?>" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-warn-bg text-warn-ink hover:bg-amber-200" title="Edit / Atur Layanan"><span class="ms-icon ms-icon-sm">edit</span></button>
                                <form method="post" action="<?= site_url('master/campaign/' . $cid . '/hapus') ?>" class="inline" data-confirm="<?= esc('Hapus campaign ' . $cp['name'] . '?') ?>" data-confirm-btn="Ya, Hapus">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-err-bg text-err-ink hover:bg-red-200" title="Hapus"><span class="ms-icon ms-icon-sm">delete</span></button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</div>

<?php if ($canManage): ?>
    <?php foreach ($campaigns as $cp): ?>
        <?php $cid = (int) $cp['id']; ?>
        <dialog id="edit-campaign-<?= $cid ?>" class="app-dialog mpz-quick-dialog w-[min(94vw,38rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog">
            <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
                <h2 class="text-base font-bold text-midnight">Edit Campaign</h2>
                <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1"><span class="ms-icon">close</span></button>
            </div>
            <form method="post" action="<?= site_url('master/campaign/' . $cid . '/update') ?>" class="space-y-4 p-5">
                <?= csrf_field() ?>
                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Kode *</label>
                        <input type="text" name="code" class="<?= $inputTw ?> font-mono uppercase" value="<?= esc($cp['code']) ?>" maxlength="50" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Status *</label>
                        <select name="status" class="<?= $inputTw ?>" required>
                            <?php foreach ($statuses as $sk => $sl): ?>
                                <option value="<?= esc($sk) ?>" <?= ($cp['status'] ?? '') === $sk ? 'selected' : '' ?>><?= esc($sl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Nama Campaign *</label>
                        <input type="text" name="name" class="<?= $inputTw ?>" value="<?= esc($cp['name']) ?>" maxlength="160" required>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Khusus Layanan</label>
                        <select name="service_code" class="<?= $inputTw ?>">
                            <option value="">Semua Layanan</option>
                            <?php foreach ($services as $sk => $sl): ?>
                                <option value="<?= esc($sk) ?>" <?= ($cp['service_code'] ?? '') === $sk ? 'selected' : '' ?>><?= esc($sl) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="mt-1 text-[0.7rem] text-slate-500">Menentukan di layanan mana campaign ini tampil pada dropdown per baris akad transaksi.</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Pilar Akad</label>
                        <select name="akad_group" class="<?= $inputTw ?>">
                            <option value="">Lintas Pilar</option>
                            <?php foreach ($groups as $gk => $gl): ?>
                                <option value="<?= esc($gk) ?>" <?= ($cp['akad_group'] ?? '') === $gk ? 'selected' : '' ?>><?= esc($gl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Akad Spesifik (Opsional)</label>
                        <select name="akad_item_id" class="<?= $inputTw ?>">
                            <option value="0">Semua akad di pilar</option>
                            <?php foreach ($akadItems as $ai): ?>
                                <option value="<?= (int) $ai['id'] ?>" <?= (int) ($cp['akad_item_id'] ?? 0) === (int) $ai['id'] ? 'selected' : '' ?>><?= esc($ai['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Tanggal Mulai</label>
                        <input type="date" name="starts_at" class="<?= $inputTw ?>" value="<?= esc((string) ($cp['starts_at'] ?? '')) ?>">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-midnight">Tanggal Selesai</label>
                        <input type="date" name="ends_at" class="<?= $inputTw ?>" value="<?= esc((string) ($cp['ends_at'] ?? '')) ?>">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-midnight">Deskripsi</label>
                        <textarea name="description" rows="2" class="<?= $inputTw ?>"><?= esc((string) ($cp['description'] ?? '')) ?></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                    <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan</button>
                </div>
            </form>
        </dialog>
    <?php endforeach; ?>

    <dialog id="add-campaign-dialog" class="app-dialog mpz-quick-dialog w-[min(94vw,38rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog">
        <div class="flex items-center justify-between border-b border-cool-gray px-5 py-4">
            <h2 class="text-base font-bold text-midnight">Tambah Campaign Baru</h2>
            <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1"><span class="ms-icon">close</span></button>
        </div>
        <form method="post" action="<?= site_url('master/campaign') ?>" class="space-y-4 p-5">
            <?= csrf_field() ?>
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Kode *</label>
                    <input type="text" name="code" class="<?= $inputTw ?> font-mono uppercase" placeholder="CMP-PALESTINA" maxlength="50" required>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Status *</label>
                    <select name="status" class="<?= $inputTw ?>" required>
                        <option value="ACTIVE">Aktif</option>
                        <option value="DRAFT">Draf</option>
                        <option value="CLOSED">Ditutup</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-midnight">Nama Campaign *</label>
                    <input type="text" name="name" class="<?= $inputTw ?>" placeholder="Peduli Palestina / Beasiswa Al Azhar" maxlength="160" required>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-midnight">Khusus Layanan</label>
                    <select name="service_code" class="<?= $inputTw ?>">
                        <option value="">Semua Layanan</option>
                        <?php foreach ($services as $sk => $sl): ?>
                            <option value="<?= esc($sk) ?>"><?= esc($sl) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="mt-1 text-[0.7rem] text-slate-500">Pilih layanan khusus agar campaign otomatis terfilter saat input transaksi.</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Pilar Akad</label>
                    <select name="akad_group" class="<?= $inputTw ?>">
                        <option value="">Lintas Pilar</option>
                        <?php foreach ($groups as $gk => $gl): ?>
                            <option value="<?= esc($gk) ?>"><?= esc($gl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Akad Spesifik (Opsional)</label>
                    <select name="akad_item_id" class="<?= $inputTw ?>">
                        <option value="0">Semua akad di pilar</option>
                        <?php foreach ($akadItems as $ai): ?>
                            <option value="<?= (int) $ai['id'] ?>"><?= esc($ai['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Tanggal Mulai</label>
                    <input type="date" name="starts_at" class="<?= $inputTw ?>">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-midnight">Tanggal Selesai</label>
                    <input type="date" name="ends_at" class="<?= $inputTw ?>">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-midnight">Deskripsi</label>
                    <textarea name="description" rows="2" class="<?= $inputTw ?>" placeholder="Tujuan dan ruang lingkup campaign"></textarea>
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-cool-gray pt-3">
                <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Campaign</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
<?= $this->endSection() ?>
