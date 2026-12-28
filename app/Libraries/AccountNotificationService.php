<?php

namespace App\Libraries;

use Config\Email as EmailConfig;
use Config\Services;

class AccountNotificationService
{
    private AuditService $audit;

    public function __construct(?AuditService $audit = null)
    {
        $this->audit = $audit ?? new AuditService();
    }

    /**
     * Attempts to send account login credentials (login URL, username, temporary password) via email.
     * Never throws on missing SMTP config or transport error; returns status for graceful one-time fallback notice.
     * Never logs or persists plaintext passwords in audit events.
     *
     * @param array<string, mixed>      $recipient {user_id, full_name, email, username, password, role_label?, unit_name?}
     * @param array<string, mixed>      $meta      {mode?: 'create'|'reset'|'onboarding', send_email?: bool, must_change_password?: bool}
     * @param array<string, mixed>|null $actor
     *
     * @return array{sent: bool, status: string, message: string}
     */
    public function sendLoginInfo(array $recipient, array $meta = [], ?array $actor = null): array
    {
        $userId     = isset($recipient['user_id']) ? (string) $recipient['user_id'] : null;
        $fullName   = trim((string) ($recipient['full_name'] ?? 'Pengguna'));
        $email      = strtolower(trim((string) ($recipient['email'] ?? '')));
        $username   = trim((string) ($recipient['username'] ?? ''));
        $password   = (string) ($recipient['password'] ?? '');
        $roleLabel  = trim((string) ($recipient['role_label'] ?? 'Pengguna Portal'));
        $unitName   = trim((string) ($recipient['unit_name'] ?? ''));
        $mode       = (string) ($meta['mode'] ?? 'create');
        $sendEmail  = ! array_key_exists('send_email', $meta) || (bool) $meta['send_email'];
        $mustChange = ! array_key_exists('must_change_password', $meta) || (bool) $meta['must_change_password'];
        $loginUrl   = site_url('login');

        if (! $sendEmail) {
            $msg = 'Pengiriman email dilewati sesuai pilihan Anda. Salin info login sementara di bawah untuk dibagikan kepada pengguna.';
            $this->audit->log(
                'ACCOUNT_EMAIL_SKIPPED',
                'USER',
                $userId,
                'SKIPPED',
                'Pengiriman email dilewati oleh pengelola akses',
                ['email' => $email, 'mode' => $mode],
                $actor
            );

            return ['sent' => false, 'status' => 'SKIPPED', 'message' => $msg];
        }

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $msg = 'Alamat email tidak valid sehingga email info login tidak dikirim. Bagikan info login sementara di bawah secara manual.';
            $this->audit->log(
                'ACCOUNT_EMAIL_SKIPPED',
                'USER',
                $userId,
                'SKIPPED',
                'Alamat email tidak valid',
                ['email' => $email, 'mode' => $mode],
                $actor
            );

            return ['sent' => false, 'status' => 'SKIPPED', 'message' => $msg];
        }

        if (str_ends_with($email, '@mpz.local')) {
            $msg = 'Email internal placeholder (@mpz.local) tidak dapat menerima email keluar. Salin info login sementara di bawah secara manual.';
            $this->audit->log(
                'ACCOUNT_EMAIL_SKIPPED',
                'USER',
                $userId,
                'SKIPPED',
                'Email placeholder internal (@mpz.local)',
                ['email' => $email, 'mode' => $mode],
                $actor
            );

            return ['sent' => false, 'status' => 'SKIPPED', 'message' => $msg];
        }

        $emailCfg = config(EmailConfig::class);
        if (! $this->isEmailConfigured($emailCfg)) {
            $msg = 'Server email (SMTP) belum dikonfigurasi pada sistem. Akun tetap aktif dan info login sementara tersedia di bawah untuk Anda kirim manual.';
            $this->audit->log(
                'ACCOUNT_EMAIL_SKIPPED',
                'USER',
                $userId,
                'SKIPPED',
                'Konfigurasi email/SMTP belum lengkap',
                ['email' => $email, 'mode' => $mode],
                $actor
            );

            return ['sent' => false, 'status' => 'SKIPPED', 'message' => $msg];
        }

        $subject = match ($mode) {
            'reset'      => 'Reset Kata Sandi Portal Kemitraan MPZ Al Azhar',
            'onboarding' => 'Akun Portal Kemitraan MPZ Al Azhar Telah Aktif',
            default      => 'Info Login Portal Kemitraan MPZ Al Azhar',
        };

        $htmlBody = $this->renderHtmlBody($fullName, $roleLabel, $unitName, $loginUrl, $username, $email, $password, $mode, $mustChange);
        $textBody = $this->renderTextBody($fullName, $roleLabel, $unitName, $loginUrl, $username, $email, $password, $mode, $mustChange);

        try {
            $mailer = Services::email($emailCfg, false);
            $mailer->clear(true);
            $mailer->setFrom($emailCfg->fromEmail, $emailCfg->fromName !== '' ? $emailCfg->fromName : 'Kemitraan MPZ LAZWAF Al Azhar');
            $mailer->setTo($email);
            $mailer->setSubject($subject);
            $mailer->setMailType('html');
            $mailer->setMessage($htmlBody);
            $mailer->setAltMessage($textBody);

            $sent = $mailer->send(false);
            if (! $sent) {
                $this->audit->log(
                    'ACCOUNT_EMAIL_FAILED',
                    'USER',
                    $userId,
                    'FAILURE',
                    'Transport email gagal mengirim info login',
                    ['email' => $email, 'mode' => $mode],
                    $actor
                );

                return [
                    'sent'    => false,
                    'status'  => 'FAILED',
                    'message' => 'Pengiriman email info login gagal. Akun tetap aktif dan info login sementara tersedia di bawah untuk Anda kirim manual.',
                ];
            }

            $this->audit->log(
                'ACCOUNT_EMAIL_SENT',
                'USER',
                $userId,
                'SUCCESS',
                'Info login berhasil dikirim ke email pengguna',
                ['email' => $email, 'mode' => $mode],
                $actor
            );

            return [
                'sent'    => true,
                'status'  => 'SENT',
                'message' => 'Info login telah dikirim ke ' . $email . '.',
            ];
        } catch (\Throwable $e) {
            $this->audit->log(
                'ACCOUNT_EMAIL_FAILED',
                'USER',
                $userId,
                'FAILURE',
                'Terjadi kendala saat mengirim email info login',
                ['email' => $email, 'mode' => $mode, 'error_type' => $e::class],
                $actor
            );

            return [
                'sent'    => false,
                'status'  => 'FAILED',
                'message' => 'Pengiriman email info login gagal. Akun tetap aktif dan info login sementara tersedia di bawah untuk Anda kirim manual.',
            ];
        }
    }

    /**
     * Builds a one-time flash notice array containing copyable login info.
     *
     * @param array<string, mixed> $recipient
     * @param array{sent: bool, status: string, message: string} $emailResult
     *
     * @return array<string, mixed>
     */
    public function buildCredentialsNotice(array $recipient, array $emailResult, bool $mustChangePassword = true): array
    {
        $fullName  = trim((string) ($recipient['full_name'] ?? 'Pengguna'));
        $username  = trim((string) ($recipient['username'] ?? ''));
        $email     = strtolower(trim((string) ($recipient['email'] ?? '')));
        $password  = (string) ($recipient['password'] ?? '');
        $unitName  = trim((string) ($recipient['unit_name'] ?? ''));
        $roleLabel = trim((string) ($recipient['role_label'] ?? 'Pengguna Portal'));
        $loginUrl  = site_url('login');

        $pwLabel = $mustChangePassword ? 'Password Sementara' : 'Password';
        $lines = [
            'Assalamu\'alaikum ' . $fullName . ',',
            '',
            'Berikut info login Portal Kemitraan MPZ LAZWAF Al Azhar Anda:',
            'URL Login : ' . $loginUrl,
            'Username  : ' . $username,
            'Email     : ' . $email,
            $pwLabel . ($mustChangePassword ? ' : ' : '  : ') . $password,
        ];
        if ($unitName !== '') {
            $lines[] = 'Unit MPZ  : ' . $unitName;
        }
        if ($mustChangePassword) {
            $lines[] = '';
            $lines[] = 'Saat pertama kali masuk, sistem akan meminta Anda mengganti kata sandi sementara tersebut.';
        }

        return [
            'full_name'            => $fullName,
            'username'             => $username,
            'email'                => $email,
            'password'             => $password,
            'role_label'           => $roleLabel,
            'unit_name'            => $unitName,
            'login_url'            => $loginUrl,
            'must_change_password' => $mustChangePassword,
            'email_sent'           => (bool) $emailResult['sent'],
            'email_status'         => (string) $emailResult['status'],
            'email_message'        => (string) $emailResult['message'],
            'copy_text'            => implode("\n", $lines),
        ];
    }

    private function isEmailConfigured(EmailConfig $cfg): bool
    {
        if (trim($cfg->fromEmail) === '') {
            return false;
        }

        return match (strtolower(trim($cfg->protocol))) {
            'smtp'     => trim($cfg->SMTPHost) !== '',
            'sendmail' => trim($cfg->mailPath) !== '',
            'mail'     => true,
            default    => false,
        };
    }

    private function renderHtmlBody(
        string $fullName,
        string $roleLabel,
        string $unitName,
        string $loginUrl,
        string $username,
        string $email,
        string $password,
        string $mode,
        bool $mustChange
    ): string {
        $heading = match ($mode) {
            'reset'      => 'Kata Sandi Sementara Telah Diperbarui',
            'onboarding' => 'Permohonan Akses Disetujui',
            default      => 'Akun Portal Anda Telah Dibuat',
        };
        $intro = match ($mode) {
            'reset'      => 'Pengelola akses LAZWAF Al Azhar telah mengatur ulang kata sandi sementara akun Anda.',
            'onboarding' => 'Permohonan akses kemitraan MPZ Anda telah disetujui dan akun Anda kini aktif.',
            default      => 'Akun login Anda pada Portal Kemitraan MPZ LAZWAF Al Azhar telah aktif.',
        };

        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $pwLabel = $mustChange ? 'Password Sementara' : 'Password';
        $unitRow = $unitName !== ''
            ? '<tr><td style="padding:6px 0;color:#475569;font-size:13px;">Unit MPZ</td><td style="padding:6px 0;color:#0f172a;font-size:13px;font-weight:600;">' . $e($unitName) . '</td></tr>'
            : '';
        $reminder = $mustChange
            ? '<p style="margin:16px 0 0;padding:12px;border-radius:8px;background:#fef3c7;color:#92400e;font-size:13px;">Demi keamanan, Anda wajib mengganti kata sandi sementara ini saat pertama kali masuk.</p>'
            : '<p style="margin:16px 0 0;padding:12px;border-radius:8px;background:#eff6ff;color:#1e3a8a;font-size:13px;">Anda dapat langsung masuk menggunakan info di atas dan mengganti kata sandi kapan saja melalui menu Ganti Password.</p>';

        return '<!DOCTYPE html><html lang="id"><body style="margin:0;padding:24px;background:#f4f7fb;font-family:Arial,sans-serif;color:#0f172a;">'
            . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #dbe4f0;border-radius:12px;padding:24px;">'
            . '<h1 style="margin:0 0 8px;font-size:18px;color:#0f172a;">' . $e($heading) . '</h1>'
            . '<p style="margin:0 0 16px;font-size:14px;color:#334155;">Assalamu\'alaikum ' . $e($fullName) . ',<br>' . $e($intro) . '</p>'
            . '<table style="width:100%;border-collapse:collapse;background:#f8fafc;border-radius:8px;padding:12px;display:table;">'
            . '<tr><td style="padding:6px 0;color:#475569;font-size:13px;">Peran</td><td style="padding:6px 0;color:#0f172a;font-size:13px;font-weight:600;">' . $e($roleLabel) . '</td></tr>'
            . $unitRow
            . '<tr><td style="padding:6px 0;color:#475569;font-size:13px;">URL Login</td><td style="padding:6px 0;font-size:13px;"><a href="' . $e($loginUrl) . '" style="color:#1d4ed8;font-weight:600;">' . $e($loginUrl) . '</a></td></tr>'
            . '<tr><td style="padding:6px 0;color:#475569;font-size:13px;">Username</td><td style="padding:6px 0;color:#0f172a;font-size:13px;font-family:monospace;font-weight:700;">' . $e($username) . '</td></tr>'
            . '<tr><td style="padding:6px 0;color:#475569;font-size:13px;">Email</td><td style="padding:6px 0;color:#0f172a;font-size:13px;">' . $e($email) . '</td></tr>'
            . '<tr><td style="padding:6px 0;color:#475569;font-size:13px;">' . $pwLabel . '</td><td style="padding:6px 0;color:#0f172a;font-size:13px;font-family:monospace;font-weight:700;">' . $e($password) . '</td></tr>'
            . '</table>'
            . $reminder
            . '<p style="margin:20px 0 0;font-size:12px;color:#64748b;">Jika Anda tidak merasa meminta akses ini, segera hubungi Admin LAZWAF Al Azhar.</p>'
            . '</div></body></html>';
    }

    private function renderTextBody(
        string $fullName,
        string $roleLabel,
        string $unitName,
        string $loginUrl,
        string $username,
        string $email,
        string $password,
        string $mode,
        bool $mustChange
    ): string {
        $intro = match ($mode) {
            'reset'      => 'Kata sandi sementara akun Portal Kemitraan MPZ LAZWAF Al Azhar Anda telah diatur ulang.',
            'onboarding' => 'Permohonan akses kemitraan MPZ Anda telah disetujui dan akun Anda kini aktif.',
            default      => 'Akun login Anda pada Portal Kemitraan MPZ LAZWAF Al Azhar telah dibuat.',
        };

        $lines = [
            'Assalamu\'alaikum ' . $fullName . ',',
            $intro,
            '',
            'Peran              : ' . $roleLabel,
        ];
        if ($unitName !== '') {
            $lines[] = 'Unit MPZ           : ' . $unitName;
        }
        $lines[] = 'URL Login          : ' . $loginUrl;
        $lines[] = 'Username           : ' . $username;
        $lines[] = 'Email              : ' . $email;
        $lines[] = ($mustChange ? 'Password Sementara : ' : 'Password           : ') . $password;
        if ($mustChange) {
            $lines[] = '';
            $lines[] = 'Demi keamanan, Anda wajib mengganti kata sandi sementara ini saat pertama kali masuk.';
        } else {
            $lines[] = '';
            $lines[] = 'Anda dapat langsung masuk menggunakan info di atas dan mengganti kata sandi kapan saja melalui menu Ganti Password.';
        }
        $lines[] = '';
        $lines[] = 'Jika Anda tidak merasa meminta akses ini, segera hubungi Admin LAZWAF Al Azhar.';

        return implode("\n", $lines);
    }
}
