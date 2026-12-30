<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
use App\Libraries\CollectionPolicy as Policy;
use App\Libraries\FinancialCalculator as Calc;

$id            = (int) $row['id'];
$path          = 'penghimpunan/' . $id;
$refSt         = (string) ($row['refund_status'] ?? 'NOT_READY');
$isRefundFinal = ! empty($isRefundFinal);
$displayLines  = $estimate['lines'] ?? $lines;
$displayTotals = $isRefundFinal ? $row : ($estimate['totals'] ?? $row);
$batch          = $batch ?? null;
$proofName      = (string) ($row['proof_file'] ?? '');
$proofExt       = strtolower((string) pathinfo($proofName, PATHINFO_EXTENSION));
$proofIsImage   = in_array($proofExt, ['jpg', 'jpeg', 'png', 'webp'], true);
$proofIsPdf     = $proofExt === 'pdf';
$proofInlineUrl = site_url($path . '/bukti?inline=1');
$proofDlUrl     = site_url($path . '/bukti');
?>
<div class="space-y-4" hx-history="false">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]"><?= esc($pageTitle) ?></h1>
            <p class="mt-0.5 text-sm text-slate-600">
                <?= esc($row['unit_name']) ?>
                <?php if (! empty($row['region_name'])): ?>
                    · Regional <?= esc($row['region_name']) ?>
                <?php endif; ?>
                <?php if (! empty($row['campaign_name'])): ?>
                    · Campaign <strong><?= esc($row['campaign_name']) ?></strong>
                <?php endif; ?>
                · Tanggal Setor <?= esc(mpz_format_date($row['deposit_date'])) ?>
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <?php if (! empty($canRefund) && $refSt === 'PENDING_REFUND'): ?>
                <a href="<?= site_url('pengembalian-dana/mpz/' . (int) $row['unit_id']) ?>" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">payments</span>
                    <span>Proses Pengembalian</span>
                </a>
            <?php endif; ?>
            <a href="<?= site_url($canVerify ? 'penghimpunan/verifikasi' : 'penghimpunan/riwayat') ?>" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">
                <span><?= $canVerify ? 'Antrean Verifikasi' : 'Kembali ke Penghimpunan' ?></span>
            </a>
        </div>
    </header>

    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-bold text-midnight">
                <?= esc(Policy::serviceLabel((string) $row['service_code'])) ?><?= $row['channel'] !== 'REGULAR' ? ' melalui ' . esc($row['channel']) : '' ?>
            </h2>
            <div class="flex flex-wrap items-center gap-2">
                <?= mpz_deposit_status($row['status']) ?>
                <?= mpz_refund_status($refSt) ?>
            </div>
        </div>

        <div class="overflow-x-auto rounded-xl border border-cool-gray">
            <table class="w-full border-collapse text-left text-sm">
                <thead class="bg-table-head text-xs font-bold text-slate-600">
                    <tr>
                        <th class="px-4 py-2.5">Akad / Rincian</th>
                        <th class="px-4 py-2.5 text-right">Setoran (H)</th>
                        <?php if ($isRefundFinal || $row['status'] === 'APPROVED'): ?>
                            <th class="px-4 py-2.5 text-right">% LAZ <?= $isRefundFinal ? '' : '(Est.)' ?></th>
                            <th class="px-4 py-2.5 text-right">Dikelola LAZ (L)</th>
                            <th class="px-4 py-2.5 text-right">Dana Kembali (K)</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-cool-gray/80">
                    <?php foreach ($displayLines as $line): ?>
                        <tr>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-semibold text-midnight"><?= esc($line['item_name']) ?></span>
                                    <?php if (! empty($line['campaign_name'])): ?>
                                        <span class="rounded-full bg-soft-blue px-2 py-0.5 text-[0.68rem] font-semibold text-royal-blue"><?= esc($line['campaign_name']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (! empty($line['description'])): ?>
                                    <div class="text-xs text-slate-600"><?= esc($line['description']) ?></div>
                                <?php endif; ?>
                                <?php if ($row['channel'] !== 'REGULAR'): ?>
                                    <div class="text-xs text-slate-500"><?= (int) $line['quantity'] ?> &times; <?= mpz_rupiah($line['price_rp']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums text-midnight"><?= mpz_rupiah($line['amount_rp']) ?></td>
                            <?php if ($isRefundFinal || $row['status'] === 'APPROVED'): ?>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-xs tabular-nums text-slate-700">
                                    <?= $line['bps'] === null ? '—' : Calc::formatBpsPercent((int) $line['bps']) ?>
                                    <?php if ($isRefundFinal && isset($line['default_bps']) && $line['default_bps'] !== null && (int) $line['bps'] !== (int) $line['default_bps']): ?>
                                        <span class="ml-1 rounded bg-warn-bg px-1.5 py-0.5 text-[0.65rem] font-semibold text-warn-ink">Custom</span>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums text-slate-700"><?= mpz_rupiah($line['laz_rp']) ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-mono font-semibold tabular-nums text-ok-ink"><?= mpz_rupiah($line['return_rp']) ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="bg-cloud-white font-bold">
                    <tr>
                        <th class="px-4 py-3 text-midnight">Total</th>
                        <th class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums text-midnight"><?= mpz_rupiah($displayTotals['amount_rp']) ?></th>
                        <?php if ($isRefundFinal || $row['status'] === 'APPROVED'): ?>
                            <th class="px-4 py-3 text-right text-xs font-medium text-slate-500"><?= $isRefundFinal ? 'Final' : 'Estimasi PRD' ?></th>
                            <th class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums text-slate-700"><?= mpz_rupiah($displayTotals['laz_rp']) ?></th>
                            <th class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums text-ok-ink"><?= mpz_rupiah($displayTotals['return_rp']) ?></th>
                        <?php endif; ?>
                    </tr>
                </tfoot>
            </table>
        </div>

        <?php if (! $isRefundFinal && $row['status'] === 'APPROVED' && $refSt === 'PENDING_REFUND'): ?>
            <p class="rounded-xl border border-info-bg bg-soft-blue px-3.5 py-2.5 text-xs text-info-ink">
                Angka pembagian di atas masih berupa <strong>estimasi tarif default PRD lama</strong>. Nilai final dan bukti transfer pengembalian akan muncul setelah diproses di <strong>Modul Pengembalian Dana</strong>.
            </p>
        <?php endif; ?>

        <?php if ($batch !== null): ?>
            <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 text-sm text-emerald-950 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <strong class="font-bold">Hasil Pengembalian Dana (Batch #<?= (int) $batch['id'] ?>)</strong>
                    <?= mpz_refund_status($batch['status']) ?>
                </div>
                <?php if (! empty($batch['transfer_date'])): ?>
                    <p class="text-xs">
                        Tanggal Transfer: <strong><?= esc(mpz_format_date($batch['transfer_date'])) ?></strong>
                        <?php if (! empty($batch['bank_name'])): ?>
                            · Tujuan: <strong><?= esc($batch['bank_name']) ?> &bull;&bull;&bull;&bull; <?= esc($batch['account_number_last4']) ?></strong>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
                <div class="flex flex-wrap gap-2">
                    <a href="<?= site_url('pengembalian-dana/batch/' . (int) $batch['id']) ?>" class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-emerald-300 bg-white px-3 text-xs font-semibold text-emerald-900 hover:bg-emerald-100">
                        <span>Lihat Detail Batch</span>
                    </a>
                    <?php if (! empty($batch['proof_file'])): ?>
                        <a href="<?= site_url('pengembalian-dana/batch/' . (int) $batch['id'] . '/bukti') ?>" hx-boost="false" class="inline-flex min-h-9 items-center gap-1 rounded-lg border-0 bg-emerald-700 px-3 text-xs font-semibold text-white hover:bg-emerald-800">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">download</span>
                            <span>Unduh Bukti TF Pengembalian</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($row['notes'] !== ''): ?>
            <p class="text-sm text-slate-700"><strong>Catatan:</strong> <?= nl2br(esc($row['notes'])) ?></p>
        <?php endif; ?>

        <div class="flex flex-wrap gap-2 pt-1">
            <?php if ($proofName !== ''): ?>
                <a href="<?= $proofInlineUrl ?>" target="_blank" rel="noopener" hx-boost="false" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">open_in_new</span>
                    <span>Buka Bukti TF</span>
                </a>
            <?php endif; ?>
            <a href="<?= $proofDlUrl ?>" hx-boost="false" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">download</span>
                <span>Unduh Bukti TF Setoran</span>
            </a>
            <?php if ($canChange): ?>
                <a href="<?= site_url($path . '/edit') ?>" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white hover:bg-royal-blue-hover">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">edit</span>
                    <span>Edit Setoran</span>
                </a>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($proofName !== ''): ?>
        <div class="grid grid-cols-1 gap-4 <?= $canVerify ? 'lg:grid-cols-[minmax(0,1.05fr)_minmax(0,0.95fr)]' : '' ?>">
            <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5 space-y-3" aria-label="Pratinjau bukti transfer">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-midnight">Pratinjau Bukti Transfer</h2>
                        <p class="text-xs text-slate-600">
                            <?= $proofIsImage ? 'Klik gambar untuk memperbesar ukuran penuh.' : 'Pratinjau dokumen PDF bukti transfer setoran.' ?>
                        </p>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <?php if ($proofIsImage): ?>
                            <button type="button" data-dialog-open="proof-lightbox-dialog" class="inline-flex min-h-9 cursor-pointer items-center gap-1 rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-midnight hover:bg-soft-blue">
                                <span class="ms-icon ms-icon-sm" aria-hidden="true">zoom_in</span>
                                <span>Perbesar</span>
                            </button>
                        <?php endif; ?>
                        <a href="<?= $proofInlineUrl ?>" target="_blank" rel="noopener" hx-boost="false" class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-royal-blue hover:bg-soft-blue">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">open_in_new</span>
                            <span>Tab Baru</span>
                        </a>
                    </div>
                </div>

                <?php if ($proofIsImage): ?>
                    <button type="button" data-dialog-open="proof-lightbox-dialog" class="group relative block w-full cursor-zoom-in overflow-hidden rounded-xl border border-cool-gray bg-slate-50 p-2 text-center focus-visible:outline-2 focus-visible:outline-royal-blue">
                        <img src="<?= $proofInlineUrl ?>" alt="Bukti transfer setoran #<?= $id ?>" loading="lazy" class="mx-auto max-h-[28rem] w-auto rounded-lg object-contain">
                    </button>
                <?php elseif ($proofIsPdf): ?>
                    <iframe src="<?= $proofInlineUrl ?>" title="Pratinjau bukti transfer PDF setoran #<?= $id ?>" class="h-[30rem] w-full rounded-xl border border-cool-gray bg-white"></iframe>
                <?php else: ?>
                    <p class="rounded-xl bg-slate-50 p-4 text-xs text-slate-600">Pratinjau tidak tersedia untuk format berkas ini. Silakan unduh berkas.</p>
                <?php endif; ?>
            </section>
    <?php endif; ?>

    <?php if ($canVerify): ?>
        <form action="<?= site_url($path . '/verifikasi') ?>" method="post" hx-boost="false" data-confirm="Simpan keputusan verifikasi setoran ini?" data-confirm-color="#2563eb" class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5 space-y-3.5 lg:self-start">
            <?= csrf_field() ?>
            <input type="hidden" name="revision" value="<?= (int) $row['revision'] ?>">
            <div>
                <h2 class="text-base font-bold text-midnight">Verifikasi Setoran (Tahap 2)</h2>
                <p class="text-xs text-slate-600">
                    Cocokkan bukti transfer setoran masuk dan nominal di atas.
                    <?= $row['channel'] === 'LAZ'
                        ? 'Qurban Melalui LAZ otomatis selesai (100% dikelola LAZ) saat disetujui.'
                        : 'Setoran yang disetujui otomatis masuk antrean Modul Pengembalian Dana.' ?>
                </p>
            </div>
            <div class="grid grid-cols-1 gap-3">
                <div>
                    <label for="ver_status" class="mb-1 block text-xs font-semibold text-slate-700">Keputusan *</label>
                    <select id="ver_status" name="status" class="h-11 w-full rounded-[10px] border border-slate-300 bg-white px-3 text-sm text-midnight" required>
                        <option value="">Pilih keputusan...</option>
                        <option value="APPROVED">Disetujui (Sah &amp; Terverifikasi)</option>
                        <option value="REJECTED">Tolak</option>
                    </select>
                </div>
                <div>
                    <label for="ver_note" class="mb-1 block text-xs font-semibold text-slate-700">Catatan (wajib utk Tolak)</label>
                    <input type="text" id="ver_note" name="note" maxlength="1000" placeholder="Alasan atau catatan verifikasi" class="min-h-11 w-full rounded-[10px] border border-slate-300 bg-white px-3.5 text-sm text-midnight">
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">fact_check</span>
                    <span>Simpan Keputusan</span>
                </button>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($proofName !== ''): ?>
        </div>
    <?php endif; ?>

    <?php if ($proofName !== '' && $proofIsImage): ?>
        <dialog id="proof-lightbox-dialog" class="app-dialog w-[min(96vw,72rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="proof-lb-title">
            <div class="flex items-center justify-between gap-3 border-b border-cool-gray px-5 py-3.5">
                <h2 id="proof-lb-title" class="text-sm font-bold text-midnight">Bukti Transfer Setoran #<?= $id ?></h2>
                <div class="flex items-center gap-2">
                    <a href="<?= $proofDlUrl ?>" hx-boost="false" class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-midnight hover:bg-soft-blue">
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">download</span>
                        <span>Unduh</span>
                    </a>
                    <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup pratinjau">
                        <span class="ms-icon" aria-hidden="true">close</span>
                    </button>
                </div>
            </div>
            <div class="max-h-[82vh] overflow-auto bg-slate-900/5 p-4 text-center">
                <img src="<?= $proofInlineUrl ?>" alt="Bukti transfer setoran #<?= $id ?> ukuran penuh" class="mx-auto h-auto max-w-full rounded-lg object-contain">
            </div>
        </dialog>
    <?php endif; ?>

    <section class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card sm:p-5 space-y-3">
        <h2 class="text-base font-bold text-midnight">Riwayat Status</h2>
        <div class="divide-y divide-cool-gray/80">
            <?php foreach ($events as $event): ?>
                <div class="py-2.5 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <?= mpz_deposit_status($event['status']) ?>
                        <span class="font-semibold text-midnight"><?= esc($event['full_name'] ?? 'Pengguna') ?></span>
                        <span class="text-xs text-slate-500"><?= esc(mpz_format_date($event['created_at'] . ' UTC', true)) ?> WIB</span>
                    </div>
                    <?php if ($event['note'] !== ''): ?>
                        <p class="mt-1 text-xs text-slate-600"><?= nl2br(esc($event['note'])) ?></p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if ($canChange): ?>
        <details class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <summary class="cursor-pointer text-sm font-bold text-err-ink">Batalkan pengajuan</summary>
            <form method="post" action="<?= site_url($path . '/batal') ?>" hx-boost="false" data-confirm="Batalkan setoran ini? Tindakan tidak dapat dibatalkan." class="mt-3 space-y-3">
                <?= csrf_field() ?>
                <input type="hidden" name="revision" value="<?= (int) $row['revision'] ?>">
                <div>
                    <label for="cancel_note" class="mb-1 block text-xs font-semibold text-slate-700">Alasan pembatalan *</label>
                    <textarea id="cancel_note" name="note" maxlength="1000" required rows="2" class="w-full rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight"></textarea>
                </div>
                <button type="submit" class="inline-flex min-h-10 cursor-pointer items-center rounded-[10px] border border-err-ink/30 bg-err-bg px-4 text-xs font-semibold text-err-ink hover:bg-red-200">Batalkan Pengajuan</button>
            </form>
        </details>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
