<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
use App\Libraries\CollectionPolicy as Policy;
use App\Libraries\FinancialCalculator as Calc;
$items = Policy::items($service);
?>
<div class="col-page">
    <header><h1>Perjanjian &amp; Tarif MPZ</h1><p>Pilih unit, layanan, dan tanggal untuk melihat pembagian dana yang berlaku.</p></header>
    <?php if (! $units): ?><p class="col-notice">Belum ada unit MPZ aktif dalam cakupan Anda.</p>
    <?php else: ?>
        <form class="col-panel col-fields" id="agreement-filter" action="<?= site_url('program/perjanjian') ?>" method="get">
            <label>Unit MPZ<select name="unit_id" data-tom-select="1" required>
                <?php foreach ($units as $u): ?><option value="<?= $u['id'] ?>" <?= $unit === (int) $u['id'] ? 'selected' : '' ?>><?= esc(mpz_unit_label($u)) ?></option><?php endforeach ?>
            </select></label>
            <label>Layanan<select name="service">
                <?php foreach (Policy::SERVICES as $key => $name): ?><option value="<?= $key ?>" <?= $key === $service ? 'selected' : '' ?>><?= esc($name) ?></option><?php endforeach ?>
            </select></label>
            <label>Pada tanggal<input type="date" name="date" value="<?= esc($date) ?>" required></label>
            <button class="btn btn-secondary">Tampilkan</button>
        </form>
        <p class="col-notice" hidden id="agreement-message">Klik Tampilkan untuk memuat tarif sesuai pilihan baru.</p>
        <form class="col-panel" id="agreement-form" action="<?= site_url('program/perjanjian') ?>" method="post" data-confirm="Simpan versi tarif baru untuk <?= esc($units[$unit]['name']) ?> pada layanan <?= esc(Policy::SERVICES[$service]) ?>?" data-confirm-color="#2563eb">
            <?= csrf_field() ?>
            <input type="hidden" name="unit_id" value="<?= $unit ?>">
            <input type="hidden" name="service" value="<?= $service ?>">
            <div class="col-between">
                <div><h2><?= esc($units[$unit]['name']) ?> · <?= esc(Policy::SERVICES[$service]) ?></h2>
                <p><?= $current['id'] ? 'Berlaku sejak ' . esc(mpz_format_date($current['effective_from'])) : 'Belum ada perjanjian pada tanggal ini.' ?></p></div>
                <?php if ($canManage): ?><label>Mulai berlaku<input name="effective_from" type="date" required value="<?= esc(old('effective_from', $date, false)) ?>"></label><?php endif ?>
            </div>
            <?php if ($service === 'QURBAN'): ?>
                <label class="col-check"><input type="checkbox" name="allow_local" value="1" <?= $current['allow_local'] ? 'checked' : '' ?> <?= $canManage ? '' : 'disabled' ?>> Izinkan penyaluran Qurban melalui MPZ</label>
                <p>Tarif di bawah berlaku untuk penyaluran melalui MPZ. Jalur LAZ selalu dikelola LAZ 100%.</p>
            <?php endif ?>
            <div>
                <div class="col-rate col-head"><span><?= $service === 'QURBAN' ? 'Hewan' : 'Akad' ?></span><span>Porsi LAZ (%)</span><span>Hak MPZ</span></div>
                <?php foreach ($items as $key => $name): $bps = $current['rates'][$key] ?? null; ?>
                    <div class="col-rate">
                        <label for="rate-<?= $key ?>"><?= esc($name) ?></label>
                        <input data-rate id="rate-<?= $key ?>" name="rates[<?= $key ?>]" inputmode="decimal" pattern="[0-9]{1,3}([.,][0-9]{1,2})?" placeholder="Kosong"
                            value="<?= $bps === null ? '' : esc(Calc::formatBpsInput($bps)) ?>" <?= $canManage ? '' : 'readonly' ?>>
                        <output><?= $bps === null ? '—' : Calc::formatBpsPercent(10000 - $bps) ?></output>
                    </div>
                <?php endforeach ?>
            </div>
            <p>Kosong berarti tarif belum disepakati. Isi 0 jika seluruh dana menjadi hak MPZ. Tarif baru tidak mengubah setoran yang sudah disetujui.</p>
            <?php if ($canManage): ?><div><button class="btn btn-primary">Simpan versi perjanjian</button></div><?php endif ?>
        </form>
        <?php if ($versions): ?>
            <section class="col-panel" id="agreement-history"><h2>Riwayat perjanjian</h2>
            <?php foreach ($versions as $version): ?>
                <details>
                    <summary>Mulai <?= esc(mpz_format_date($version['effective_from'])) ?> · Versi #<?= $version['id'] ?></summary>
                    <?php if ($service === 'QURBAN'): ?><p>Penyaluran lewat MPZ <?= $version['allow_local'] ? 'diizinkan' : 'tidak diizinkan' ?></p><?php endif ?>
                    <?php foreach ($items as $key => $label): ?>
                        <p><?= esc($label) ?> · <?= isset($version['rates'][$key]) ? Calc::formatBpsPercent($version['rates'][$key]) . ' untuk LAZ' : 'Belum ditetapkan' ?></p>
                    <?php endforeach ?>
                </details>
            <?php endforeach ?>
            </section>
        <?php endif ?>
    <?php endif ?>
</div>
<?= $this->endSection() ?>
