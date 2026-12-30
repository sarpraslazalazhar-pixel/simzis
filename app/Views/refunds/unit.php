<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
use App\Libraries\CollectionPolicy as Policy;
use App\Libraries\FinancialCalculator as Calc;

$canManage = ! empty($canManage);
$inputTw   = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight';
$selectTw  = 'h-11 w-full rounded-[10px] border border-slate-300 bg-white pl-3 pr-8 text-sm text-midnight';
?>
<div class="space-y-4" hx-history="false">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Pengembalian Dana</h1>
            <p class="mt-0.5 text-sm text-slate-600">
                Unit: <strong class="text-midnight"><?= esc($unit['name']) ?></strong><?php $unitLoc = mpz_unit_location($unit); ?><?= $unitLoc !== '' ? ' · ' . esc($unitLoc) : '' ?>
            </p>
        </div>
        <a href="<?= site_url('pengembalian-dana') ?>" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">
            <span class="ms-icon ms-icon-sm" aria-hidden="true">arrow_back</span>
            <span>Kembali ke Antrean</span>
        </a>
    </header>

    <?php if ($deposits === []): ?>
        <div class="rounded-2xl border border-cool-gray bg-white p-10 text-center shadow-card">
            <p class="text-sm font-bold text-midnight">Tidak ada transaksi menunggu pengembalian untuk unit ini.</p>
            <a href="<?= site_url('pengembalian-dana?tab=riwayat') ?>" class="mt-4 inline-flex min-h-11 items-center rounded-[10px] bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">Lihat Riwayat Batch</a>
        </div>
    <?php else: ?>
        <form
            id="refund-batch-form"
            method="post"
            action="<?= site_url('pengembalian-dana/mpz/' . (int) $unit['id'] . '/proses') ?>"
            enctype="multipart/form-data"
            hx-boost="false"
            class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]"
            data-confirm="Simpan dan kunci hasil pengembalian dana untuk batch transaksi terpilih?"
            data-confirm-btn="Ya, Proses Pengembalian"
            data-confirm-color="#15803d"
        >
            <?= csrf_field() ?>

            <div class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-info-bg bg-soft-blue px-4 py-2.5 text-xs text-info-ink">
                    <span>Centang 1 atau beberapa transaksi milik <strong><?= esc($unit['name']) ?></strong>. Persentase otomatis terisi <strong>default PRD lama</strong> dan bisa diubah langsung per baris.</span>
                    <button type="button" id="refund-reset-defaults" class="cursor-pointer font-bold text-royal-blue hover:underline">Reset ke Default PRD</button>
                </div>

                <?php foreach ($deposits as $dep): ?>
                    <?php $did = (int) $dep['id']; ?>
                    <article class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card" data-refund-deposit="<?= $did ?>">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray bg-cloud-white px-4 py-3">
                            <label class="flex cursor-pointer items-center gap-2.5">
                                <?php if ($canManage): ?>
                                    <input type="checkbox" name="deposit_ids[]" value="<?= $did ?>" checked data-refund-dep-check="<?= $did ?>" class="h-4 w-4 accent-royal-blue">
                                <?php endif; ?>
                                <span>
                                    <strong class="text-sm text-midnight">Setoran #<?= $did ?> · <?= esc(Policy::serviceLabel((string) $dep['service_code'])) ?></strong>
                                    <span class="ml-2 text-xs text-slate-600"><?= esc(mpz_format_date($dep['deposit_date'])) ?></span>
                                </span>
                            </label>
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-xs font-bold tabular-nums text-midnight"><?= mpz_rupiah($dep['amount_rp']) ?></span>
                                <a href="<?= site_url('penghimpunan/' . $did) ?>" class="text-xs font-semibold text-royal-blue hover:underline">Detail</a>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full border-collapse text-left text-sm">
                                <thead class="bg-table-head text-[0.72rem] font-bold text-slate-600">
                                    <tr>
                                        <th class="px-4 py-2">Akad / Rincian</th>
                                        <th class="px-3 py-2 text-right">Setoran (H)</th>
                                        <th class="w-32 px-3 py-2 text-right">% Dikelola LAZ</th>
                                        <th class="px-3 py-2 text-right">% Kembali MPZ</th>
                                        <th class="px-3 py-2 text-right">Dikelola LAZ (L)</th>
                                        <th class="px-4 py-2 text-right">Dana Kembali (K)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-cool-gray/70">
                                    <?php foreach ($dep['lines'] as $ln): ?>
                                        <?php
                                        $lid    = (int) $ln['id'];
                                        $defBps = (int) $ln['default_bps'];
                                        $defPct = str_replace('.', ',', rtrim(rtrim(number_format($defBps / 100, 2, '.', ''), '0'), '.'));
                                        if ($defPct === '') {
                                            $defPct = '0';
                                        }
                                        ?>
                                        <tr data-refund-line="<?= $lid ?>" data-dep-id="<?= $did ?>" data-amount="<?= (int) $ln['amount_rp'] ?>" data-default-bps="<?= $defBps ?>">
                                            <td class="px-4 py-2.5">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="font-semibold text-midnight"><?= esc($ln['item_name']) ?></span>
                                                    <?php if (! empty($ln['campaign_name'])): ?>
                                                        <span class="rounded-full bg-soft-blue px-2 py-0.5 text-[0.65rem] font-semibold text-royal-blue"><?= esc($ln['campaign_name']) ?></span>
                                                    <?php endif; ?>
                                                    <span data-custom-badge class="hidden rounded bg-warn-bg px-1.5 py-0.5 text-[0.65rem] font-semibold text-warn-ink">Custom</span>
                                                </div>
                                                <?php if (! empty($ln['description'])): ?>
                                                    <div class="text-xs text-slate-600"><?= esc($ln['description']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-mono text-xs tabular-nums text-midnight"><?= mpz_rupiah($ln['amount_rp']) ?></td>
                                            <td class="px-3 py-2.5 text-right">
                                                <?php if ($canManage): ?>
                                                    <div class="inline-flex items-center justify-end gap-1">
                                                        <input
                                                            type="text"
                                                            inputmode="decimal"
                                                            name="custom_bps[<?= $lid ?>]"
                                                            value="<?= esc($defPct) ?>"
                                                            data-refund-laz-pct
                                                            class="h-9 w-20 rounded-lg border border-slate-300 bg-white px-2 text-right font-mono text-xs font-semibold tabular-nums text-midnight focus:border-royal-blue focus:outline-none focus:ring-2 focus:ring-royal-blue/20"
                                                            aria-label="Persen dikelola LAZ untuk <?= esc($ln['item_name']) ?>"
                                                        >
                                                        <span class="text-xs font-semibold text-slate-600">%</span>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="font-mono text-xs"><?= esc(Calc::formatBpsPercent($defBps)) ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-mono text-xs font-semibold tabular-nums text-slate-700" data-refund-mpz-pct>
                                                <?= esc(Calc::formatBpsPercent(10000 - $defBps)) ?>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-mono text-xs tabular-nums text-slate-700" data-refund-laz-rp>
                                                <?= mpz_rupiah($ln['laz_rp']) ?>
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-2.5 text-right font-mono text-xs font-bold tabular-nums text-ok-ink" data-refund-ret-rp>
                                                <?= mpz_rupiah($ln['return_rp']) ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <!-- Sticky Summary & Transfer Card -->
            <aside class="space-y-3 xl:sticky xl:top-6 xl:self-start">
                <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5 space-y-3">
                    <h2 class="text-base font-bold text-midnight">Ringkasan Batch</h2>
                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between gap-2 text-slate-700">
                            <span>Transaksi dipilih</span>
                            <strong id="rb-count" class="tabular-nums text-midnight"><?= count($deposits) ?></strong>
                        </div>
                        <div class="flex justify-between gap-2 text-slate-700">
                            <span>Total Setoran (H)</span>
                            <strong id="rb-amount" class="font-mono tabular-nums text-midnight">Rp 0</strong>
                        </div>
                        <div class="flex justify-between gap-2 text-slate-700">
                            <span>Dikelola LAZ (L)</span>
                            <strong id="rb-laz" class="font-mono tabular-nums text-slate-800">Rp 0</strong>
                        </div>
                        <div class="border-t border-cool-gray pt-2.5">
                            <div class="text-xs font-semibold text-slate-600">Total Pengembalian Batch (K)</div>
                            <div id="rb-return" class="mt-0.5 font-mono text-2xl font-bold tabular-nums text-ok-ink">Rp 0</div>
                        </div>
                    </div>

                    <?php if ($canManage): ?>
                        <div id="rb-transfer-fields" class="space-y-3 border-t border-cool-gray pt-3">
                            <div>
                                <label for="rb_account" class="mb-1 block text-xs font-semibold text-slate-700">Rekening Tujuan MPZ *</label>
                                <?php if ($verifiedAccounts === []): ?>
                                    <p class="rounded-lg bg-warn-bg px-3 py-2 text-xs text-warn-ink">
                                        Belum ada rekening untuk unit ini. Tambahkan rekening di <a href="<?= site_url('mpz/' . (int) $unit['id'] . '#rekening-pengembalian') ?>" class="font-bold underline">Profil MPZ</a>.
                                    </p>
                                <?php else: ?>
                                    <select id="rb_account" name="account_id" class="<?= $selectTw ?>" required>
                                        <option value="">Pilih rekening tujuan...</option>
                                        <?php foreach ($verifiedAccounts as $acc): ?>
                                            <option value="<?= (int) $acc['id'] ?>">
                                                <?= esc($acc['bank_name'] . ' •••• ' . $acc['account_number_last4'] . ' (' . $acc['account_holder'] . ')') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </div>
                            <div>
                                <label for="rb_date" class="mb-1 block text-xs font-semibold text-slate-700">Tanggal Transfer Pengembalian *</label>
                                <input type="date" id="rb_date" name="transfer_date" value="<?= date('Y-m-d') ?>" class="<?= $inputTw ?>" required>
                            </div>
                            <div>
                                <label for="rb_proof" class="mb-1 block text-xs font-semibold text-slate-700">Bukti Transfer Pengembalian *</label>
                                <input type="file" id="rb_proof" name="proof" accept="image/jpeg,image/png,image/webp,application/pdf" class="block w-full cursor-pointer rounded-[10px] border border-dashed border-slate-300 bg-slate-50 px-3 py-2 text-xs text-slate-700 file:mr-2 file:cursor-pointer file:rounded file:border-0 file:bg-soft-blue file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-royal-blue" required>
                                <p class="mt-1 text-[0.7rem] text-slate-500">JPG, PNG, WebP, atau PDF maks. 5 MB (gambar otomatis dikompres ke WebP).</p>
                            </div>
                        </div>

                        <p id="rb-zero-note" class="hidden rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-950">
                            Total pengembalian <strong>Rp0</strong> (100% dikelola LAZ). Tidak memerlukan rekening maupun bukti transfer.
                        </p>

                        <div>
                            <label for="rb_notes" class="mb-1 block text-xs font-semibold text-slate-700">Catatan (Opsional)</label>
                            <textarea id="rb_notes" name="notes" rows="2" maxlength="1000" class="<?= $inputTw ?>" placeholder="Catatan penyesuaian tarif / transfer..."></textarea>
                        </div>

                        <button type="submit" id="rb-submit-btn" class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-emerald-700 px-4 text-sm font-semibold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-55">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">check_circle</span>
                            <span>Simpan Pengembalian Dana</span>
                        </button>
                    <?php else: ?>
                        <p class="rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-700">Mode baca saja. Hanya Admin LAZ / Superadmin yang dapat memproses pengembalian dana.</p>
                    <?php endif; ?>
                </section>
            </aside>
        </form>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
