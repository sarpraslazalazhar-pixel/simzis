<?php

namespace App\Controllers;

use App\Libraries\MpzPicAccessService;
use App\Models\AppSettingModel;
use App\Models\UserModel;

class AuthController extends BaseController
{
    public function loginForm(): string
    {
        return view('auth/login', [
            'pageTitle'      => 'Masuk Portal',
            'joinMpzEnabled' => (new AppSettingModel())->isBoolEnabled(AppSettingModel::KEY_ONBOARDING_PUBLIC, true),
        ], ['saveData' => false]);
    }

    public function login()
    {
        $identifier = $this->request->getPost('identifier');
        $password   = $this->request->getPost('password');
        $rules      = [
            'identifier' => 'required|max_length[191]',
            'password'   => 'required',
        ];

        $safeIdentifier = is_string($identifier) ? trim($identifier) : '';
        if ($safeIdentifier !== '' && (! is_string($password) || trim($password) === '')) {
            return redirect()->back()
                ->with('login_identifier', $safeIdentifier)
                ->with('error', 'Masukkan kata sandi Anda.');
        }

        if (! is_string($identifier) || ! is_string($password) || ! $this->validate($rules)) {
            return redirect()->back()
                ->with('login_identifier', $safeIdentifier)
                ->with('error', 'Masukkan username atau email dan kata sandi Anda.');
        }

        $result = $this->auth->attemptLogin($identifier, $password);
        if (! $result['ok']) {
            return redirect()->back()->with('login_identifier', trim($identifier))->with('error', $result['error']);
        }

        if (! empty($result['user']['must_change_password'])) {
            return redirect()->to('/ganti-password')
                ->with('error', 'Demi keamanan, silakan ganti kata sandi sementara Anda sebelum melanjutkan.');
        }

        return redirect()->to('/beranda')->with('success', 'Selamat datang kembali, ' . ($result['user']['full_name'] ?? 'Pengguna') . '.');
    }

    public function changePasswordForm(): string
    {
        $user   = $this->auth->currentUser();
        $forced = ! empty($user['must_change_password']);

        if ($forced) {
            return view('auth/change_password', [
                'pageTitle'   => 'Ganti Kata Sandi Sementara',
                'currentUser' => $user,
                'forced'      => true,
                'narrowShell' => true,
            ]);
        }

        return $this->renderView('auth/change_password', [
            'pageTitle'  => 'Ganti Password',
            'activeMenu' => '',
            'forced'     => false,
        ]);
    }

    public function changePassword()
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return redirect()->to('/login');
        }

        $userModel = new UserModel();
        $row       = $userModel->find((int) $user['id']);
        if ($row === null) {
            return redirect()->to('/login');
        }

        $forced          = ! empty($user['must_change_password']);
        $currentPassword = (string) ($this->request->getPost('current_password') ?? '');
        $newPassword     = (string) ($this->request->getPost('new_password') ?? '');
        $confirmPassword = (string) ($this->request->getPost('password_confirmation') ?? '');

        if (! $forced) {
            if ($currentPassword === '' || ! password_verify($currentPassword, (string) $row['password_hash'])) {
                return redirect()->to('/ganti-password')->with('error', 'Kata sandi saat ini tidak sesuai.');
            }
        }

        $pwError = (new MpzPicAccessService($this->audit))->validatePasswordPolicy($newPassword);
        if ($pwError !== null) {
            return redirect()->to('/ganti-password')->with('error', str_replace('PIC ', '', $pwError));
        }

        if ($confirmPassword !== $newPassword) {
            return redirect()->to('/ganti-password')->with('error', 'Konfirmasi kata sandi baru tidak cocok.');
        }

        if (password_verify($newPassword, (string) $row['password_hash'])) {
            return redirect()->to('/ganti-password')->with('error', 'Kata sandi baru harus berbeda dari kata sandi sebelumnya.');
        }

        $userModel->update((int) $user['id'], [
            'password_hash'         => password_hash($newPassword, PASSWORD_DEFAULT),
            'must_change_password'  => 0,
            'failed_login_attempts' => 0,
            'locked_until'          => null,
        ]);
        // Rotate session ID after credential change to invalidate any stale session fixation token.
        session()->regenerate(true);
        $this->auth->resetCache();

        $this->audit->log(
            'AUTH_PASSWORD_CHANGE',
            'USER',
            (string) $user['id'],
            'SUCCESS',
            $forced ? 'Pengguna mengganti kata sandi sementara saat login pertama' : 'Pengguna mengganti kata sandi sendiri',
            ['forced' => $forced],
            $user
        );

        return redirect()->to('/beranda')->with('success', 'Kata sandi berhasil diperbarui. Selamat datang, ' . ($user['full_name'] ?? 'Pengguna') . '.');
    }

    public function logout()
    {
        $this->auth->logout();
        return redirect()->to('/login')->with('success', 'Anda telah keluar dari sistem.');
    }
}
