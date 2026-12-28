<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-error" role="alert">
        <span class="ms-icon" aria-hidden="true">error</span>
        <div class="alert-body"><?= esc((string) session()->getFlashdata('error')) ?></div>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('warning')): ?>
    <div class="alert alert-info" role="status">
        <span class="ms-icon" aria-hidden="true">warning</span>
        <div class="alert-body"><?= esc((string) session()->getFlashdata('warning')) ?></div>
    </div>
<?php endif; ?>

<?php $credNotice = session()->getFlashdata('account_credentials_notice'); ?>
<?php if (is_array($credNotice)): ?>
    <?php
    $emailSent    = ! empty($credNotice['email_sent']);
    $emailMessage = (string) ($credNotice['email_message'] ?? '');
    $mustChange   = ! array_key_exists('must_change_password', $credNotice) || ! empty($credNotice['must_change_password']);
    $noticeId     = 'credentialsCopyText';
    ?>
    <section
        class="mb-4 rounded-2xl border <?= $emailSent ? 'border-emerald-200 bg-emerald-50/80' : 'border-amber-200 bg-amber-50/90' ?> p-4 shadow-card sm:p-5"
        role="status"
        aria-labelledby="cred-notice-title"
    >
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0 space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg <?= $emailSent ? 'bg-ok-bg text-ok-ink' : 'bg-warn-bg text-warn-ink' ?>" aria-hidden="true">
                        <span class="ms-icon ms-icon-sm"><?= $emailSent ? 'mark_email_read' : 'key' ?></span>
                    </span>
                    <h2 id="cred-notice-title" class="text-sm font-bold text-midnight"><?= $mustChange ? 'Info Login Sementara (Tampil Sekali)' : 'Info Login Akun (Tampil Sekali)' ?></h2>
                    <span class="rounded-full px-2.5 py-0.5 text-[0.7rem] font-semibold <?= $emailSent ? 'bg-ok-bg text-ok-ink' : 'bg-warn-bg text-warn-ink' ?>">
                        <?= $emailSent ? 'Email Terkirim' : 'Salin Manual' ?>
                    </span>
                </div>
                <?php if ($emailMessage !== ''): ?>
                    <p class="text-xs text-slate-700"><?= esc($emailMessage) ?></p>
                <?php endif; ?>
                <dl class="grid grid-cols-1 gap-x-6 gap-y-1.5 rounded-xl border border-cool-gray bg-white p-3 text-xs sm:grid-cols-2">
                    <div>
                        <dt class="font-medium text-slate-600">URL Login</dt>
                        <dd class="break-all font-mono font-semibold text-royal-blue"><?= esc((string) ($credNotice['login_url'] ?? '')) ?></dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-600">Username</dt>
                        <dd class="font-mono font-bold text-midnight"><?= esc((string) ($credNotice['username'] ?? '')) ?></dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-600">Email</dt>
                        <dd class="break-all font-medium text-midnight"><?= esc((string) ($credNotice['email'] ?? '')) ?></dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-600"><?= $mustChange ? 'Password Sementara' : 'Password' ?></dt>
                        <dd class="font-mono font-bold text-midnight"><?= esc((string) ($credNotice['password'] ?? '')) ?></dd>
                    </div>
                </dl>
                <p class="text-xs text-slate-600"><?= $mustChange ? 'Password sementara tidak disimpan terbuka dan tidak tampil lagi setelah halaman dimuat ulang. Pengguna wajib menggantinya saat login pertama.' : 'Password tidak disimpan terbuka dan tidak tampil lagi setelah halaman dimuat ulang. Pengguna dapat langsung masuk menggunakan info di atas.' ?></p>
                <pre id="<?= $noticeId ?>" class="sr-only"><?= esc((string) ($credNotice['copy_text'] ?? '')) ?></pre>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <button
                    type="button"
                    class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue sm:w-auto"
                    data-copy-target="<?= $noticeId ?>"
                >
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">content_copy</span>
                    <span>Salin Info Login</span>
                </button>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php if (session()->getFlashdata('success')): ?>
    <?php $successMsg = (string) session()->getFlashdata('success'); ?>
    <div id="toast-stack" class="toast-stack" aria-live="polite" data-swal-toast="success" data-swal-message="<?= esc($successMsg) ?>">
        <div class="toast-item" role="status" data-auto-dismiss="1">
            <div class="toast-content">
                <span class="ms-icon ms-icon-sm" aria-hidden="true">check_circle</span>
                <span><?= esc($successMsg) ?></span>
            </div>
            <button type="button" class="toast-dismiss" data-toast-close="1" aria-label="Tutup pemberitahuan">Tutup</button>
        </div>
    </div>
<?php endif; ?>
