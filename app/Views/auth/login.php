<?= $this->extend('layouts/auth') ?>

<?= $this->section('bodyClass') ?>is-login-scene<?= $this->endSection() ?>
<?= $this->section('shellClass') ?>login-scene-shell<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="login-bg-stage" aria-hidden="true">
    <img
        src="<?= base_url('assets/img/login-illustration.webp?v=2') ?>"
        alt=""
        width="1400"
        height="948"
    >
</div>

<img
    src="<?= base_url('assets/img/logo-laz-alazhar.png') ?>"
    alt="Al Azhar Lembaga Amil Zakat"
    class="login-corner-logo"
    width="2000"
    height="480"
>

<section class="login-card login-card-navy" aria-labelledby="login-heading">
    <div class="login-navy-body">
        <h1 id="login-heading" class="login-navy-heading">Masuk ke Sistem</h1>
        <p class="login-navy-sub">Lembaga Amil Zakat Al Azhar</p>

        <div class="login-flash-wrap">
            <?= $this->include('partials/flash') ?>
        </div>

        <form id="loginForm" method="post" action="<?= site_url('login') ?>" hx-boost="false" novalidate>
            <?= csrf_field() ?>

            <div class="login-pill-field">
                <span class="ms-icon login-pill-icon" aria-hidden="true">person</span>
                <label for="identifier" class="sr-only">Username atau email</label>
                <input
                    type="text"
                    id="identifier"
                    name="identifier"
                    class="login-pill-input"
                    value="<?= esc((string) session()->getFlashdata('login_identifier')) ?>"
                    placeholder="Username atau email"
                    autocomplete="username"
                    autocapitalize="none"
                    spellcheck="false"
                    required
                >
            </div>

            <div class="login-pill-field">
                <span class="ms-icon login-pill-icon" aria-hidden="true">lock</span>
                <label for="password" class="sr-only">Kata sandi</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    class="login-pill-input"
                    placeholder="Kata Sandi"
                    autocomplete="current-password"
                    required
                >
                <button
                    type="button"
                    class="login-pill-trail"
                    data-toggle-password="password"
                    aria-pressed="false"
                    aria-label="Lihat kata sandi"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">visibility</span>
                </button>
            </div>

            <div class="login-meta-row">
                <label class="login-remember">
                    <input type="checkbox" id="remember_identifier">
                    <span>Ingat saya</span>
                </label>
                <button type="button" class="login-gold-btn-link" data-dialog-open="forgot-password-dialog">Lupa kata sandi?</button>
            </div>

            <button type="submit" class="btn-login-gold">
                <span>Masuk</span>
                <span class="ms-icon ms-icon-sm" aria-hidden="true">arrow_forward</span>
            </button>
        </form>

        <?php if (! empty($joinMpzEnabled)): ?>
            <p class="login-navy-foot">
                Belum punya akses unit MPZ?
                <a class="login-gold-link" href="<?= site_url('ajukan-akses') ?>">Gabung MPZ</a>
            </p>
        <?php endif; ?>
    </div>
</section>

<dialog id="forgot-password-dialog" class="app-dialog" aria-labelledby="forgot-dialog-title">
    <div class="dialog-head">
        <h2 id="forgot-dialog-title">Pemulihan Kata Sandi</h2>
        <button type="button" class="btn-icon" data-dialog-close="1" aria-label="Tutup dialog">
            <span class="ms-icon" aria-hidden="true">close</span>
        </button>
    </div>
    <div class="dialog-body">
        <p class="text-sm text-muted mb-2">
            Demi keamanan, sistem Kemitraan MPZ tidak menyimpan atau membagikan kata sandi terbuka. Jika lupa kata sandi, hubungi Admin LAZWAF Al Azhar agar kata sandi sementara baru dibuat dan info login dikirim ke email terdaftar Anda.
        </p>
        <p class="text-sm text-muted">
            <?= ! empty($joinMpzEnabled)
                ? 'Jika unit atau PIC Anda belum terdaftar, silakan kirim permohonan akses melalui formulir publik.'
                : 'Pendaftaran mandiri Gabung MPZ sedang ditutup sementara. Hubungi Admin LAZWAF Al Azhar untuk bantuan akses.' ?>
        </p>
        <div class="dialog-foot">
            <button type="button" class="btn btn-secondary" data-dialog-close="1">Tutup</button>
            <?php if (! empty($joinMpzEnabled)): ?>
                <a class="btn btn-primary" href="<?= site_url('ajukan-akses') ?>">Gabung MPZ</a>
            <?php endif; ?>
        </div>
    </div>
</dialog>
<?= $this->endSection() ?>
