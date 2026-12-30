<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
use App\Libraries\CollectionPolicy as Policy;

$url      = site_url('penghimpunan/' . ($queue ? 'verifikasi' : 'riwayat'));
$statuses = $queue ? array_intersect_key(Policy::STATUS, array_flip(['SUBMITTED', 'REVISION'])) : Policy::STATUS;
$selectTw = 'h-11 w-full rounded-[10px] border border-slate-300 bg-white pl-3 pr-8 text-sm text-midnight hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$inputTw  = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
$canSubmit       = ! empty($canSubmit);
$canVerify       = ! empty($canVerify);
$openCreateModal = ! empty($openCreateModal);
?>
<div class="space-y-4" hx-history="false">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]"><?= esc($pageTitle) ?></h1>
            <p class="mt-0.5 text-sm text-slate-600">
                <?= $queue
                    ? 'Periksa bukti transfer setoran masuk dan nominal penuh tanpa input persentase LAZ.'
                    : 'Daftar riwayat setoran dan pantauan status verifikasi serta pengembalian dana.' ?>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($canSubmit && ! empty($units) && ! empty($services)): ?>
                <button
                    type="button"
                    data-dialog-open="deposit-create-dialog"
                    class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">add</span>
                    <span>Input Ziswaf</span>
                </button>
            <?php endif; ?>
            <?php if (! $queue && ! empty($canRefund)): ?>
                <a href="<?= site_url('pengembalian-dana') ?>" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">payments</span>
                    <span>Pengembalian Dana</span>
                </a>
            <?php endif; ?>
        </div>
    </header>

    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5" aria-label="Filter setoran">
        <form action="<?= $url ?>" method="get" class="space-y-3">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="sm:col-span-2">
                    <label for="dep_f_q" class="mb-1 block text-xs font-semibold text-slate-700">Cari Setoran</label>
                    <input type="search" id="dep_f_q" name="q" class="<?= $inputTw ?>" placeholder="Nama unit MPZ atau keterangan..." value="<?= esc($filters['q']) ?>" data-shortcut-search="1">
                </div>
                <div>
                    <label for="dep_f_from" class="mb-1 block text-xs font-semibold text-slate-700">Dari Tanggal</label>
                    <input type="date" id="dep_f_from" name="from" class="<?= $inputTw ?>" value="<?= esc($filters['from']) ?>">
                </div>
                <div>
                    <label for="dep_f_until" class="mb-1 block text-xs font-semibold text-slate-700">Sampai Tanggal</label>
                    <input type="date" id="dep_f_until" name="until" class="<?= $inputTw ?>" value="<?= esc($filters['until']) ?>">
                </div>
            </div>
            <div class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <label for="dep_f_svc" class="mb-1 block text-xs font-semibold text-slate-700">Layanan</label>
                    <select id="dep_f_svc" name="service" class="<?= $selectTw ?>">
                        <option value="">Semua</option>
                        <?php foreach (($allServices ?? Policy::serviceLabels(false)) as $key => $name): ?>
                            <option value="<?= esc($key) ?>" <?= $filters['service'] === $key ? 'selected' : '' ?>><?= esc($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="dep_f_st" class="mb-1 block text-xs font-semibold text-slate-700">Status Verifikasi</label>
                    <select id="dep_f_st" name="status" class="<?= $selectTw ?>">
                        <option value="">Semua</option>
                        <?php foreach ($statuses as $key => $name): ?>
                            <option value="<?= $key ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>><?= esc($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if (! $queue): ?>
                    <div>
                        <label for="dep_f_ref" class="mb-1 block text-xs font-semibold text-slate-700">Status Pengembalian</label>
                        <select id="dep_f_ref" name="refund_status" class="<?= $selectTw ?>">
                            <option value="">Semua</option>
                            <?php foreach (Policy::REFUND_STATUS as $key => $name): ?>
                                <option value="<?= $key ?>" <?= ($filters['refund_status'] ?? '') === $key ? 'selected' : '' ?>><?= esc($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div>
                    <label for="dep_f_aff" class="mb-1 block text-xs font-semibold text-slate-700">Kanal</label>
                    <select id="dep_f_aff" name="affiliation" class="<?= $selectTw ?>">
                        <option value="">Semua</option>
                        <option value="INTERNAL" <?= $filters['affiliation'] === 'INTERNAL' ? 'selected' : '' ?>>Internal</option>
                        <option value="EXTERNAL" <?= $filters['affiliation'] === 'EXTERNAL' ? 'selected' : '' ?>>Eksternal</option>
                    </select>
                </div>
                <div>
                    <label for="dep_f_reg" class="mb-1 block text-xs font-semibold text-slate-700">Regional</label>
                    <select id="dep_f_reg" name="region_id" class="<?= $selectTw ?>">
                        <option value="">Semua Regional</option>
                        <?php foreach (($regionsList ?? []) as $rg): ?>
                            <option value="<?= (int) $rg['id'] ?>" <?= (int) ($filters['region_id'] ?? 0) === (int) $rg['id'] ? 'selected' : '' ?>><?= esc($rg['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="dep_f_cmp" class="mb-1 block text-xs font-semibold text-slate-700">Campaign</label>
                    <select id="dep_f_cmp" name="campaign_id" class="<?= $selectTw ?>">
                        <option value="">Semua Campaign</option>
                        <?php foreach (($campaignsList ?? []) as $cp): ?>
                            <option value="<?= (int) $cp['id'] ?>" <?= (int) ($filters['campaign_id'] ?? 0) === (int) $cp['id'] ? 'selected' : '' ?>><?= esc($cp['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">Terapkan</button>
                    <a href="<?= $url ?>" class="inline-flex min-h-11 items-center justify-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">Reset</a>
                </div>
            </div>
        </form>
    </section>

    <?php if ($canVerify && $rows !== []): ?>
        <form id="bulk-verify-form" method="post" action="<?= site_url('penghimpunan/verifikasi/massal') ?>" hx-boost="false" class="hidden rounded-2xl border border-royal-blue/30 bg-soft-blue p-4 shadow-card">
            <?= csrf_field() ?>
            <div data-verify-hidden-ids="1"></div>
            <div class="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                <div class="text-sm font-semibold text-midnight">
                    <span id="verify-bulk-count" class="tabular-nums font-bold text-royal-blue">0</span> setoran dipilih untuk verifikasi massal
                </div>
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <select name="status" class="h-10 rounded-[10px] border border-slate-300 bg-white px-3 text-xs font-semibold text-midnight" required>
                        <option value="APPROVED">Disetujui</option>
                        <option value="REJECTED">Tolak</option>
                    </select>
                    <input type="text" name="note" maxlength="1000" placeholder="Catatan (wajib utk Tolak)" class="h-10 rounded-[10px] border border-slate-300 bg-white px-3 text-xs text-midnight">
                    <button type="submit" class="inline-flex min-h-10 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-royal-blue px-4 text-xs font-semibold text-white hover:bg-royal-blue-hover">Proses Massal</button>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray px-4 py-3 sm:px-5">
            <h2 class="text-sm font-bold text-midnight"><?= $count ?> setoran</h2>
        </div>

        <?php if ($rows === []): ?>
            <div class="px-4 py-12 text-center">
                <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-soft-blue text-royal-blue" aria-hidden="true">
                    <span class="ms-icon">receipt_long</span>
                </div>
                <p class="text-sm font-bold text-midnight"><?= $queue ? 'Tidak ada antrean verifikasi' : 'Belum ada setoran yang sesuai' ?></p>
                <p class="mt-1 text-xs text-slate-600"><?= $queue ? 'Seluruh pengajuan sudah diperiksa.' : 'Klik tombol Input Ziswaf untuk menambahkan setoran baru.' ?></p>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead class="bg-table-head text-xs font-bold text-slate-600">
                        <tr>
                            <?php if ($canVerify): ?>
                                <th class="w-10 px-4 py-3">
                                    <input type="checkbox" data-verify-check-all="1" class="h-4 w-4 cursor-pointer accent-royal-blue" aria-label="Pilih semua setoran menunggu verifikasi">
                                </th>
                            <?php endif; ?>
                            <th class="px-4 py-3">Tanggal Setor</th>
                            <th class="px-4 py-3">Unit MPZ &amp; Layanan</th>
                            <th class="px-4 py-3 text-right">Total Setoran</th>
                            <?php if (! $queue): ?>
                                <th class="px-4 py-3">Pengembalian</th>
                            <?php endif; ?>
                            <th class="px-4 py-3">Status Verifikasi</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-cool-gray/80">
                        <?php foreach ($rows as $r): ?>
                            <?php $refSt = (string) ($r['refund_status'] ?? 'NOT_READY'); ?>
                            <tr class="transition-colors hover:bg-row-hover">
                                <?php if ($canVerify): ?>
                                    <td class="px-4 py-3.5">
                                        <?php if ($r['status'] === 'SUBMITTED'): ?>
                                            <input type="checkbox" value="<?= (int) $r['id'] ?>" data-verify-check="1" class="h-4 w-4 cursor-pointer accent-royal-blue" aria-label="Pilih setoran #<?= (int) $r['id'] ?>">
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs tabular-nums text-slate-700">
                                    <div><?= esc(mpz_format_date($r['deposit_date'])) ?></div>
                                    <div class="font-mono text-slate-500">#<?= (int) $r['id'] ?></div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-semibold text-midnight"><?= esc($r['name']) ?></div>
                                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-600">
                                        <span><?= esc(Policy::serviceLabel((string) $r['service_code']) . ($r['channel'] === 'REGULAR' ? '' : ' · ' . $r['channel'])) ?></span>
                                        <?php if (! empty($r['region_name'])): ?>
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[0.68rem] font-medium text-slate-700"><?= esc($r['region_name']) ?></span>
                                        <?php endif; ?>
                                        <?php foreach (($r['campaign_names'] ?? (! empty($r['campaign_name']) ? [$r['campaign_name']] : [])) as $cName): ?>
                                            <span class="rounded-full bg-soft-blue px-2 py-0.5 text-[0.68rem] font-semibold text-royal-blue"><?= esc($cName) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right font-mono text-sm font-semibold tabular-nums text-midnight">
                                    <?= mpz_rupiah($r['amount_rp']) ?>
                                </td>
                                <?php if (! $queue): ?>
                                    <td class="px-4 py-3.5">
                                        <div class="space-y-0.5">
                                            <?= mpz_refund_status($refSt) ?>
                                            <?php if ($refSt === 'REFUNDED' && $r['return_rp'] !== null): ?>
                                                <div class="font-mono text-[0.72rem] font-semibold text-ok-ink"><?= mpz_rupiah($r['return_rp']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                <?php endif; ?>
                                <td class="px-4 py-3.5"><?= mpz_deposit_status($r['status']) ?></td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <a href="<?= site_url('penghimpunan/' . (int) $r['id'] . '/bukti?inline=1') ?>" target="_blank" rel="noopener" hx-boost="false" class="inline-flex h-10 w-10 items-center justify-center rounded-[10px] border border-slate-300 bg-white text-slate-700 hover:bg-soft-blue hover:text-royal-blue" title="Lihat bukti transfer" aria-label="Lihat bukti transfer setoran #<?= (int) $r['id'] ?>">
                                            <span class="ms-icon ms-icon-sm" aria-hidden="true">image</span>
                                        </a>
                                        <a href="<?= site_url('penghimpunan/' . (int) $r['id']) ?>" class="inline-flex min-h-10 items-center gap-1 rounded-[10px] border border-slate-300 bg-white px-3 text-xs font-semibold text-royal-blue hover:bg-soft-blue">
                                            <span><?= $queue && $r['status'] === 'SUBMITTED' ? 'Periksa' : 'Detail' ?></span>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($count > 20): ?>
                <div class="flex items-center justify-between gap-2 border-t border-cool-gray px-4 py-3 sm:px-5">
                    <span class="text-xs text-slate-600">Halaman <?= $page ?> dari <?= (int) ceil($count / 20) ?></span>
                    <div class="flex gap-2">
                        <?php foreach ([$page - 1 => 'Sebelumnya', $page + 1 => 'Berikutnya'] as $target => $label): ?>
                            <?php if ($target >= 1 && $target <= ceil($count / 20)): ?>
                                <a class="inline-flex min-h-10 items-center rounded-[10px] border border-slate-300 bg-white px-3 text-xs font-semibold text-midnight hover:bg-soft-blue" href="<?= esc($url . '?' . http_build_query($filters + ['page' => $target])) ?>"><?= $label ?></a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>

<?php if ($canSubmit && ! empty($units) && ! empty($services)): ?>
    <!-- Popup Input Ziswaf Modal -->
    <dialog
        id="deposit-create-dialog"
        class="app-dialog mpz-quick-dialog w-[min(96vw,56rem)] rounded-2xl border-0 bg-cloud-white p-0 shadow-dialog"
        aria-labelledby="dep-modal-title"
        <?= $openCreateModal ? 'data-dialog-reopen="1"' : '' ?>
    >
        <div class="flex shrink-0 items-center justify-between gap-4 rounded-t-2xl border-b border-cool-gray bg-white px-5 py-4">
            <div class="flex min-w-0 items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-soft-blue text-royal-blue" aria-hidden="true">
                    <span class="ms-icon ms-icon-sm">volunteer_activism</span>
                </span>
                <div class="min-w-0">
                    <h2 id="dep-modal-title" class="text-base font-bold text-midnight">Input Setoran ZISWAF</h2>
                    <p class="mt-0.5 truncate text-xs text-slate-600">Catat setoran penuh dan bukti transfer ke LAZ (tanpa persentase LAZ).</p>
                </div>
            </div>
            <button type="button" class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
                <span class="ms-icon" aria-hidden="true">close</span>
            </button>
        </div>

        <?= $this->include('collections/_form_fields', [
            'units'       => $units,
            'services'    => $services,
            'catalog'     => $catalog,
            'row'         => null,
            'initialRows' => [],
            'formOrigin'  => 'history_popup',
        ]) ?>
    </dialog>
<?php endif; ?>
<?= $this->endSection() ?>
