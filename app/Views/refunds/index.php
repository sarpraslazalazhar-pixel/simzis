<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$selectTw = 'h-11 w-full rounded-[10px] border border-slate-300 bg-white pl-3 pr-8 text-sm text-midnight';
$inputTw  = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500';
$canManage = ! empty($canManage);
?>
<div class="space-y-4" hx-history="false">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Pengembalian Dana</h1>
            <p class="mt-0.5 text-sm text-slate-600">
                 Pilih transaksi terverifikasi milik 1 MPZ, sesuaikan persen bila perlu (default PRD lama), lalu catat transfer kembali.
            </p>
        </div>
        <a href="<?= site_url('penghimpunan/riwayat') ?>" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">
            <span class="ms-icon ms-icon-sm" aria-hidden="true">volunteer_activism</span>
            <span>Lihat Penghimpunan</span>
        </a>
    </header>

    <nav class="inline-flex flex-wrap items-center gap-1 rounded-xl bg-slate-200/70 p-1" aria-label="Tab pengembalian dana">
        <a
            href="<?= site_url('pengembalian-dana?tab=antrean') ?>"
            class="inline-flex min-h-11 items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition-colors <?= $activeTab === 'antrean' ? 'bg-white text-royal-blue shadow-card' : 'text-slate-700 hover:bg-white/60' ?>"
            <?= $activeTab === 'antrean' ? 'aria-current="page"' : '' ?>
        >
            <span class="ms-icon ms-icon-sm" aria-hidden="true">pending_actions</span>
            <span>Antrean Pengembalian</span>
            <span class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[0.7rem] font-bold tabular-nums <?= $activeTab === 'antrean' ? 'bg-soft-blue text-royal-blue' : 'bg-white/80 text-slate-700' ?>"><?= (int) $pendingCount ?></span>
        </a>
        <a
            href="<?= site_url('pengembalian-dana?tab=riwayat') ?>"
            class="inline-flex min-h-11 items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition-colors <?= $activeTab === 'riwayat' ? 'bg-white text-royal-blue shadow-card' : 'text-slate-700 hover:bg-white/60' ?>"
            <?= $activeTab === 'riwayat' ? 'aria-current="page"' : '' ?>
        >
            <span class="ms-icon ms-icon-sm" aria-hidden="true">history</span>
            <span>Riwayat Pengembalian</span>
            <span class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[0.7rem] font-bold tabular-nums <?= $activeTab === 'riwayat' ? 'bg-soft-blue text-royal-blue' : 'bg-white/80 text-slate-700' ?>"><?= (int) $batchCount ?></span>
        </a>
    </nav>

    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5">
        <form method="get" action="<?= site_url('pengembalian-dana') ?>" class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,0.8fr)_auto]">
            <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
            <div>
                <label for="ref_q" class="mb-1 block text-xs font-semibold text-slate-700">Cari Unit MPZ</label>
                <input type="search" id="ref_q" name="q" value="<?= esc($filters['q']) ?>" placeholder="Nama unit MPZ..." class="<?= $inputTw ?>" data-shortcut-search="1">
            </div>
            <div>
                <label for="ref_aff" class="mb-1 block text-xs font-semibold text-slate-700">Kanal</label>
                <select id="ref_aff" name="affiliation" class="<?= $selectTw ?>">
                    <option value="">Semua</option>
                    <option value="INTERNAL" <?= $filters['affiliation'] === 'INTERNAL' ? 'selected' : '' ?>>Internal</option>
                    <option value="EXTERNAL" <?= $filters['affiliation'] === 'EXTERNAL' ? 'selected' : '' ?>>Eksternal</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">Filter</button>
                <a href="<?= site_url('pengembalian-dana?tab=' . $activeTab) ?>" class="inline-flex min-h-11 items-center justify-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">Reset</a>
            </div>
        </form>
    </section>

    <?php if ($activeTab === 'antrean'): ?>
        <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray px-4 py-3 sm:px-5">
                <h2 class="text-sm font-bold text-midnight">MPZ Menunggu Pengembalian Dana</h2>
                <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= count($unitGroups) ?> unit</span>
            </div>

            <?php if ($unitGroups === []): ?>
                <div class="px-4 py-12 text-center">
                    <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-ok-bg text-ok-ink" aria-hidden="true">
                        <span class="ms-icon">task_alt</span>
                    </div>
                    <p class="text-sm font-bold text-midnight">Tidak ada antrean pengembalian dana</p>
                    <p class="mt-1 text-xs text-slate-600">Setoran yang sudah disetujui di Verifikasi Setoran akan muncul otomatis di sini.</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead class="bg-table-head text-xs font-bold text-slate-600">
                            <tr>
                                <th class="px-4 py-3">Unit MPZ</th>
                                <th class="px-4 py-3">Kategori &amp; Kanal</th>
                                <th class="px-4 py-3 text-center">Transaksi</th>
                                <th class="px-4 py-3 text-right">Total Setoran (H)</th>
                                <th class="px-4 py-3 text-right">Est. Dana Kembali</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-cool-gray/80">
                            <?php foreach ($unitGroups as $g): ?>
                                <tr class="transition-colors hover:bg-row-hover">
                                    <td class="px-4 py-3.5">
                                        <div class="font-semibold text-midnight"><?= esc($g['unit_name']) ?></div>
                                        <?php if (($g['unit_location'] ?? '') !== ''): ?>
                                            <div class="text-xs text-slate-500"><?= esc($g['unit_location']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5 text-xs">
                                        <div class="font-medium text-midnight"><?= esc($g['category_name']) ?></div>
                                        <div class="mt-0.5"><?= mpz_badge_html($g['affiliation_type']) ?></div>
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        <span class="inline-flex min-w-7 items-center justify-center rounded-full bg-warn-bg px-2.5 py-0.5 text-xs font-bold tabular-nums text-warn-ink"><?= (int) $g['pending_count'] ?></span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-right font-mono tabular-nums text-midnight"><?= mpz_rupiah($g['amount_rp']) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-right font-mono font-bold tabular-nums text-ok-ink"><?= mpz_rupiah($g['est_return_rp']) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-right">
                                        <a href="<?= site_url('pengembalian-dana/mpz/' . (int) $g['unit_id']) ?>" class="inline-flex min-h-10 items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-3.5 text-xs font-semibold text-white hover:bg-royal-blue-hover">
                                            <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= $canManage ? 'payments' : 'visibility' ?></span>
                                            <span><?= $canManage ? 'Proses Pengembalian' : 'Lihat Rincian' ?></span>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray px-4 py-3 sm:px-5">
                <h2 class="text-sm font-bold text-midnight">Riwayat Batch Pengembalian Dana</h2>
                <span class="rounded-full bg-soft-blue px-2.5 py-0.5 text-xs font-bold tabular-nums text-royal-blue"><?= count($batches) ?> batch</span>
            </div>

            <?php if ($batches === []): ?>
                <div class="px-4 py-12 text-center text-sm text-slate-600">Belum ada pengembalian dana yang selesai diproses.</div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead class="bg-table-head text-xs font-bold text-slate-600">
                            <tr>
                                <th class="px-4 py-3">Batch &amp; Tanggal TF</th>
                                <th class="px-4 py-3">Unit MPZ</th>
                                <th class="px-4 py-3 text-center">Tx</th>
                                <th class="px-4 py-3 text-right">Dikelola LAZ (L)</th>
                                <th class="px-4 py-3 text-right">Dana Kembali (K)</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-cool-gray/80">
                            <?php foreach ($batches as $b): ?>
                                <tr class="transition-colors hover:bg-row-hover">
                                    <td class="whitespace-nowrap px-4 py-3.5 text-xs tabular-nums">
                                        <div class="font-mono font-bold text-midnight">#<?= (int) $b['id'] ?></div>
                                        <div class="text-slate-600"><?= ! empty($b['transfer_date']) ? esc(mpz_format_date($b['transfer_date'])) : 'Tanpa transfer' ?></div>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <div class="font-semibold text-midnight"><?= esc($b['unit_name']) ?></div>
                                        <?php if (! empty($b['bank_name'])): ?>
                                            <div class="text-xs text-slate-600"><?= esc($b['bank_name']) ?> &bull;&bull;&bull;&bull; <?= esc($b['account_number_last4']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5 text-center font-semibold tabular-nums text-midnight"><?= (int) $b['deposit_count'] ?></td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-right font-mono tabular-nums text-slate-700"><?= mpz_rupiah($b['laz_rp']) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-right font-mono font-bold tabular-nums text-ok-ink"><?= mpz_rupiah($b['return_rp']) ?></td>
                                    <td class="px-4 py-3.5"><?= mpz_refund_status($b['status']) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <a href="<?= site_url('pengembalian-dana/batch/' . (int) $b['id']) ?>" class="inline-flex min-h-9 items-center rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-royal-blue hover:bg-soft-blue">Detail</a>
                                            <?php if (! empty($b['proof_file'])): ?>
                                                <a href="<?= site_url('pengembalian-dana/batch/' . (int) $b['id'] . '/bukti') ?>" hx-boost="false" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-300 bg-white text-midnight hover:bg-soft-blue" title="Unduh Bukti TF" aria-label="Unduh bukti transfer batch #<?= (int) $b['id'] ?>">
                                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">download</span>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
