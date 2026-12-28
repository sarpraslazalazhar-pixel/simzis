<?= $this->extend('layouts/auth') ?>

<?= $this->section('bodyClass') ?>bg-cloud-white font-sans text-midnight antialiased items-start! p-0!<?= $this->endSection() ?>
<?= $this->section('shellClass') ?>mx-auto w-full max-w-4xl px-4 py-6 sm:px-6 sm:py-10<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$isOpen  = ! isset($isOpen) || ! empty($isOpen);
$inputTw = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
?>
<?php if (! $isOpen): ?>
    <div class="mx-auto max-w-lg py-10">
        <section class="space-y-4 rounded-2xl border border-cool-gray bg-white p-6 text-center shadow-card sm:p-8" aria-labelledby="join-closed-title">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-600" aria-hidden="true">
                <span class="ms-icon ms-icon-lg">door_front</span>
            </div>
            <div class="space-y-1.5">
                <p class="text-xs font-bold uppercase tracking-wider text-royal-blue">LAZWAF Al Azhar</p>
                <h1 id="join-closed-title" class="text-xl font-bold tracking-tight text-midnight sm:text-2xl">Pendaftaran Gabung MPZ Ditutup Sementara</h1>
                <p class="text-sm text-slate-600">
                    Saat ini formulir pengajuan mandiri mitra MPZ sedang dinonaktifkan oleh Admin LAZWAF. Jika unit Anda membutuhkan akses portal, silakan hubungi tim Admin LAZWAF Al Azhar.
                </p>
            </div>

            <?= $this->include('partials/flash') ?>

            <div class="pt-2">
                <a
                    href="<?= site_url('login') ?>"
                    class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">arrow_back</span>
                    <span>Kembali ke Halaman Masuk</span>
                </a>
            </div>
        </section>
    </div>
<?php else: ?>
<div class="mpz-page space-y-5">
    <header class="flex flex-col gap-3 rounded-2xl border border-cool-gray bg-white p-5 shadow-card sm:flex-row sm:items-center sm:justify-between sm:p-6">
        <div class="flex min-w-0 items-start gap-3.5">
            <img
                src="<?= base_url('assets/img/logo-mpz.png') ?>"
                alt="Logo Sistem Layanan Terpadu"
                class="h-12 w-12 shrink-0 rounded-xl border border-cool-gray bg-white object-contain p-1"
                width="48"
                height="48"
            >
            <div class="min-w-0">
                <p class="text-xs font-bold uppercase tracking-wider text-royal-blue">LAZWAF Al Azhar</p>
                <h1 class="mt-0.5 text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Gabung MPZ</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Lengkapi data mitra berikut. Setelah tim LAZWAF memvalidasi permohonan Anda, akun login MPZ akan dibuat dan info masuk dikirim ke email terdaftar.
                </p>
            </div>
        </div>
        <a
            href="<?= site_url('login') ?>"
            class="inline-flex min-h-11 shrink-0 items-center justify-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue hover:border-royal-blue/40 focus-visible:outline-2 focus-visible:outline-royal-blue"
        >
            <span class="ms-icon ms-icon-sm" aria-hidden="true">arrow_back</span>
            <span>Halaman Masuk</span>
        </a>
    </header>

    <?= $this->include('partials/flash') ?>

    <form class="space-y-4" method="post" action="<?= site_url('ajukan-akses') ?>" hx-boost="false">
        <?= csrf_field() ?>

        <?= view('mpz/mitra_fields', [
            'prefix'           => 'join_mpz',
            'categorySelectId' => 'join_mpz_category_id',
            'categories'       => $categories,
            'categoryMeta'     => $categoryMeta ?? [],
            'selectedCat'      => old('category_id', ''),
            'nameVal'          => old('name', ''),
            'affiliationType'  => old('affiliation_type', 'INTERNAL'),
            'internalType'     => old('internal_type', ''),
            'provinces'        => $provinces ?? [],
            'provinceVal'      => old('province', ''),
            'cityVal'          => old('city', ''),
            'districtVal'      => old('district', ''),
            'subdistrictVal'   => old('subdistrict', ''),
            'postalVal'        => old('postal_code', ''),
            'addressVal'       => old('address', ''),
            'picNameVal'       => old('pic_name', ''),
            'phoneVal'         => old('phone', ''),
            'emailVal'         => old('email', ''),
            'compact'          => false,
            'showAffiliation'  => false,
            'requireContact'   => true,
            'wilayahBaseUrl'   => site_url('ajukan-akses/wilayah'),
        ], ['saveData' => false]) ?>

        <?= view('mpz/bank_fields', [
            'prefix'      => 'join_mpz',
            'isEdit'      => false,
            'bankNameVal' => old('bank_name', ''),
            'holderVal'   => old('account_holder', ''),
            'primaryBank' => null,
            'compact'     => false,
            'inputTw'     => $inputTw,
        ], ['saveData' => false]) ?>

        <footer class="flex flex-col-reverse gap-2 rounded-2xl border border-cool-gray bg-white px-5 py-4 shadow-card sm:flex-row sm:items-center sm:justify-between">
            <p class="text-xs text-slate-600">Kolom bertanda <span aria-hidden="true" class="font-semibold text-err-ink">*</span> wajib diisi.</p>
            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="<?= site_url('login') ?>"
                    class="inline-flex min-h-11 flex-1 items-center justify-center rounded-[10px] border border-slate-300 bg-white px-5 text-sm font-semibold text-midnight transition-colors hover:bg-soft-blue focus-visible:outline-2 focus-visible:outline-royal-blue sm:flex-none"
                >Kembali ke Halaman Masuk</a>
                <button
                    type="submit"
                    class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-6 text-sm font-semibold text-white transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2 sm:flex-none"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">send</span>
                    <span>Kirim Permohonan Gabung MPZ</span>
                </button>
            </div>
        </footer>
    </form>
</div>
<?php endif; ?>
<?= $this->endSection() ?>
