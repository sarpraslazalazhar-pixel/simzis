<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
use App\Libraries\CollectionPolicy as Policy;
use App\Libraries\FinancialCalculator as Calc;
?>
<div class="space-y-4" hx-history="false">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]"><?= esc($pageTitle) ?></h1>
            <p class="mt-0.5 text-sm text-slate-600">
                <?= esc($batch['unit_name']) ?> · Diproses <?= esc(mpz_format_date($batch['created_at'] . ' UTC', true)) ?> WIB oleh <?= esc($batch['actor_name'] ?? 'Admin') ?>
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <?php if (! empty($batch['proof_file'])): ?>
                <a href="<?= site_url('pengembalian-dana/batch/' . (int) $batch['id'] . '/bukti') ?>" hx-boost="false" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border-0 bg-emerald-700 px-4 text-sm font-semibold text-white hover:bg-emerald-800">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">download</span>
                    <span>Unduh Bukti TF Pengembalian</span>
                </a>
            <?php endif; ?>
            <a href="<?= site_url('pengembalian-dana?tab=riwayat') ?>" class="inline-flex min-h-11 items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">Kembali ke Riwayat</a>
        </div>
    </header>

    <section class="grid grid-cols-1 gap-3 sm:grid-cols-4">
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <div class="text-xs font-semibold text-slate-600">Status</div>
            <div class="mt-1.5"><?= mpz_refund_status($batch['status']) ?></div>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <div class="text-xs font-semibold text-slate-600">Total Setoran (H)</div>
            <div class="mt-1 font-mono text-lg font-bold tabular-nums text-midnight"><?= mpz_rupiah($batch['amount_rp']) ?></div>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <div class="text-xs font-semibold text-slate-600">Dikelola LAZ (L)</div>
            <div class="mt-1 font-mono text-lg font-bold tabular-nums text-slate-800"><?= mpz_rupiah($batch['laz_rp']) ?></div>
        </article>
        <article class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 shadow-card">
            <div class="text-xs font-semibold text-emerald-900">Dana Kembali (K)</div>
            <div class="mt-1 font-mono text-lg font-bold tabular-nums text-ok-ink"><?= mpz_rupiah($batch['return_rp']) ?></div>
        </article>
    </section>

    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5 space-y-2 text-sm">
        <h2 class="text-base font-bold text-midnight">Informasi Transfer</h2>
        <?php if (! empty($batch['transfer_date'])): ?>
            <p>Tanggal Transfer: <strong><?= esc(mpz_format_date($batch['transfer_date'])) ?></strong></p>
        <?php else: ?>
            <p>Tidak ada transfer pengembalian (100% dikelola LAZ).</p>
        <?php endif; ?>
        <?php if (! empty($batch['bank_name'])): ?>
            <p>Rekening Tujuan: <strong><?= esc($batch['bank_name']) ?> &bull;&bull;&bull;&bull; <?= esc($batch['account_number_last4']) ?></strong> (<?= esc($batch['account_holder'] ?? '') ?>)</p>
        <?php endif; ?>
        <?php if (! empty($batch['notes'])): ?>
            <p class="rounded-xl bg-cloud-white px-3.5 py-2.5 text-xs text-slate-700"><?= nl2br(esc($batch['notes'])) ?></p>
        <?php endif; ?>
    </section>

    <?php if (! empty($batch['proof_file'])): ?>
        <?php
        $bProofExt  = strtolower((string) pathinfo((string) $batch['proof_file'], PATHINFO_EXTENSION));
        $bIsImg     = in_array($bProofExt, ['jpg', 'jpeg', 'png', 'webp'], true);
        $bInlineUrl = site_url('pengembalian-dana/batch/' . (int) $batch['id'] . '/bukti?inline=1');
        ?>
        <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5 space-y-3" aria-label="Pratinjau bukti transfer pengembalian">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-bold text-midnight">Pratinjau Bukti Transfer Pengembalian</h2>
                <a href="<?= $bInlineUrl ?>" target="_blank" rel="noopener" hx-boost="false" class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-royal-blue hover:bg-soft-blue">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">open_in_new</span>
                    <span>Tab Baru</span>
                </a>
            </div>
            <?php if ($bIsImg): ?>
                <a href="<?= $bInlineUrl ?>" target="_blank" rel="noopener" hx-boost="false" class="block overflow-hidden rounded-xl border border-cool-gray bg-slate-50 p-2 text-center">
                    <img src="<?= $bInlineUrl ?>" alt="Bukti transfer pengembalian batch #<?= (int) $batch['id'] ?>" loading="lazy" class="mx-auto max-h-[26rem] w-auto rounded-lg object-contain">
                </a>
            <?php elseif ($bProofExt === 'pdf'): ?>
                <iframe src="<?= $bInlineUrl ?>" title="Pratinjau bukti transfer PDF batch #<?= (int) $batch['id'] ?>" class="h-[28rem] w-full rounded-xl border border-cool-gray bg-white"></iframe>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php foreach ($deposits as $dep): ?>
        <section class="overflow-hidden rounded-2xl border border-cool-gray bg-white shadow-card">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-cool-gray bg-cloud-white px-4 py-3">
                <a href="<?= site_url('penghimpunan/' . (int) $dep['id']) ?>" class="font-bold text-midnight hover:text-royal-blue hover:underline">
                    Setoran #<?= (int) $dep['id'] ?> · <?= esc(Policy::serviceLabel((string) $dep['service_code'])) ?> (<?= esc(mpz_format_date($dep['deposit_date'])) ?>)
                </a>
                <span class="font-mono text-xs font-bold tabular-nums text-ok-ink">Kembali: <?= mpz_rupiah($dep['return_rp']) ?></span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead class="bg-table-head text-xs font-bold text-slate-600">
                        <tr>
                            <th class="px-4 py-2.5">Akad / Rincian</th>
                            <th class="px-4 py-2.5 text-right">Setoran (H)</th>
                            <th class="px-4 py-2.5 text-right">% LAZ</th>
                            <th class="px-4 py-2.5 text-right">Dikelola LAZ (L)</th>
                            <th class="px-4 py-2.5 text-right">Dana Kembali (K)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-cool-gray/80">
                        <?php foreach ($dep['lines'] as $ln): ?>
                            <tr>
                                <td class="px-4 py-2.5">
                                    <div class="flex flex-wrap items-center gap-1.5 font-semibold text-midnight">
                                        <span><?= esc($ln['item_name']) ?></span>
                                        <?php if (! empty($ln['campaign_name'])): ?>
                                            <span class="rounded-full bg-soft-blue px-2 py-0.5 text-[0.65rem] font-semibold text-royal-blue"><?= esc($ln['campaign_name']) ?></span>
                                        <?php endif; ?>
                                        <?php if (isset($ln['default_bps']) && $ln['default_bps'] !== null && (int) $ln['bps'] !== (int) $ln['default_bps']): ?>
                                            <span class="rounded bg-warn-bg px-1.5 py-0.5 text-[0.65rem] font-semibold text-warn-ink">Custom</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (! empty($ln['description'])): ?>
                                        <div class="text-xs text-slate-600"><?= esc($ln['description']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right font-mono tabular-nums"><?= mpz_rupiah($ln['amount_rp']) ?></td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right font-mono text-xs tabular-nums"><?= $ln['bps'] === null ? '—' : Calc::formatBpsPercent((int) $ln['bps']) ?></td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right font-mono tabular-nums text-slate-700"><?= mpz_rupiah($ln['laz_rp']) ?></td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right font-mono font-bold tabular-nums text-ok-ink"><?= mpz_rupiah($ln['return_rp']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endforeach; ?>
</div>
<?= $this->endSection() ?>
