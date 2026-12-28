<?php
$forced  = ! empty($forced);
$inputTw = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 pr-10 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
?>
<?= $this->extend($forced ? 'layouts/auth' : 'layouts/app') ?>

<?= $this->section('content') ?>
<?php if ($forced): ?>
    <section class="auth-panel auth-panel-standalone mx-auto max-w-md rounded-2xl border border-cool-gray bg-white p-6 shadow-card sm:p-8" aria-labelledby="change-pw-title">
        <div class="mb-5 flex items-start gap-3">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-warn-bg text-warn-ink" aria-hidden="true">
                <span class="ms-icon">lock_reset</span>
            </span>
            <div>
                <h1 id="change-pw-title" class="text-xl font-bold tracking-tight text-midnight">Ganti Kata Sandi Sementara</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Akun <strong><?= esc($currentUser['username'] ?? $currentUser['email'] ?? '') ?></strong> wajib membuat kata sandi baru sebelum mengakses portal.
                </p>
            </div>
        </div>

        <?= $this->include('partials/flash') ?>

        <form method="post" action="<?= site_url('ganti-password') ?>" hx-boost="false" class="space-y-4">
            <?= csrf_field() ?>

            <div>
                <label for="new_password" class="mb-1 block text-sm font-semibold text-midnight">Kata Sandi Baru *</label>
                <div class="relative flex items-center">
                    <input type="password" id="new_password" name="new_password" class="<?= $inputTw ?>" minlength="8" maxlength="128" autocomplete="new-password" placeholder="Minimal 8 karakter" required>
                    <button type="button" class="absolute right-1.5 inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-slate-600 hover:bg-soft-blue hover:text-royal-blue" data-toggle-password="new_password" aria-pressed="false" aria-label="Lihat kata sandi baru">
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">visibility</span>
                    </button>
                </div>
            </div>

            <div>
                <label for="password_confirmation" class="mb-1 block text-sm font-semibold text-midnight">Ulangi Kata Sandi Baru *</label>
                <div class="relative flex items-center">
                    <input type="password" id="password_confirmation" name="password_confirmation" class="<?= $inputTw ?>" minlength="8" maxlength="128" autocomplete="new-password" placeholder="Ketik ulang kata sandi baru" required>
                    <button type="button" class="absolute right-1.5 inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-slate-600 hover:bg-soft-blue hover:text-royal-blue" data-toggle-password="password_confirmation" aria-pressed="false" aria-label="Lihat konfirmasi kata sandi baru">
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">visibility</span>
                    </button>
                </div>
                <p class="mt-1.5 text-xs text-slate-600">Gunakan minimal 8 karakter yang berbeda dari kata sandi sementara.</p>
            </div>

            <button type="submit" class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue focus-visible:outline-offset-2">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">check_circle</span>
                <span>Simpan Kata Sandi &amp; Lanjutkan</span>
            </button>
        </form>

        <form method="post" action="<?= site_url('logout') ?>" hx-boost="false" class="mt-4 border-t border-cool-gray pt-4 text-center">
            <?= csrf_field() ?>
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">logout</span>
                <span>Keluar Akun</span>
            </button>
        </form>
    </section>
<?php else: ?>
    <div class="mx-auto max-w-xl space-y-5">
        <header>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Ganti Password</h1>
            <p class="mt-1 text-sm text-slate-600">Perbarui kata sandi akun Anda secara berkala untuk menjaga keamanan portal.</p>
        </header>

        <section class="rounded-2xl border border-cool-gray bg-white p-5 shadow-card sm:p-6">
            <form method="post" action="<?= site_url('ganti-password') ?>" hx-boost="false" class="space-y-4">
                <?= csrf_field() ?>

                <div>
                    <label for="current_password" class="mb-1 block text-sm font-semibold text-midnight">Kata Sandi Saat Ini *</label>
                    <div class="relative flex items-center">
                        <input type="password" id="current_password" name="current_password" class="<?= $inputTw ?>" autocomplete="current-password" placeholder="Masukkan kata sandi aktif Anda" required>
                        <button type="button" class="absolute right-1.5 inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-slate-600 hover:bg-soft-blue hover:text-royal-blue" data-toggle-password="current_password" aria-pressed="false" aria-label="Lihat kata sandi saat ini">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">visibility</span>
                        </button>
                    </div>
                </div>

                <div>
                    <label for="new_password" class="mb-1 block text-sm font-semibold text-midnight">Kata Sandi Baru *</label>
                    <div class="relative flex items-center">
                        <input type="password" id="new_password" name="new_password" class="<?= $inputTw ?>" minlength="8" maxlength="128" autocomplete="new-password" placeholder="Minimal 8 karakter" required>
                        <button type="button" class="absolute right-1.5 inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-slate-600 hover:bg-soft-blue hover:text-royal-blue" data-toggle-password="new_password" aria-pressed="false" aria-label="Lihat kata sandi baru">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">visibility</span>
                        </button>
                    </div>
                </div>

                <div>
                    <label for="password_confirmation" class="mb-1 block text-sm font-semibold text-midnight">Ulangi Kata Sandi Baru *</label>
                    <div class="relative flex items-center">
                        <input type="password" id="password_confirmation" name="password_confirmation" class="<?= $inputTw ?>" minlength="8" maxlength="128" autocomplete="new-password" placeholder="Ketik ulang kata sandi baru" required>
                        <button type="button" class="absolute right-1.5 inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-slate-600 hover:bg-soft-blue hover:text-royal-blue" data-toggle-password="password_confirmation" aria-pressed="false" aria-label="Lihat konfirmasi kata sandi baru">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">visibility</span>
                        </button>
                    </div>
                    <p class="mt-1.5 text-xs text-slate-600">Gunakan minimal 8 karakter yang berbeda dari kata sandi sebelumnya.</p>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-cool-gray pt-4">
                    <a href="<?= site_url('beranda') ?>" class="inline-flex min-h-11 items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue">Batal</a>
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">
                        <span class="ms-icon ms-icon-sm" aria-hidden="true">check_circle</span>
                        <span>Simpan Password</span>
                    </button>
                </div>
            </form>
        </section>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
