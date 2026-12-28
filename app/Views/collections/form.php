<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="space-y-4" hx-history="false">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]"><?= esc($pageTitle) ?></h1>
            <p class="mt-0.5 text-sm text-slate-600">Catat setoran penuh ke LAZ (tanpa potongan % LAZ). Verifikasi dan pengembalian dana diproses pada tahap terpisah.</p>
        </div>
        <a href="<?= site_url('penghimpunan/riwayat') ?>" class="inline-flex min-h-11 items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">
            <span class="ms-icon ms-icon-sm" aria-hidden="true">arrow_back</span>
            <span>Kembali ke Penghimpunan</span>
        </a>
    </header>

    <?php if (! $units || ! $services): ?>
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950">
            <?= ! $units ? 'Tidak ada unit MPZ aktif yang dapat Anda gunakan.' : 'Belum ada layanan aktif. Hubungi Admin LAZ.' ?>
        </div>
    <?php else: ?>
        <?= $this->include('collections/_form_fields', [
            'units'       => $units,
            'services'    => $services,
            'catalog'     => $catalog,
            'row'         => $row,
            'initialRows' => $initialRows ?? [],
            'formOrigin'  => 'standalone',
        ]) ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
