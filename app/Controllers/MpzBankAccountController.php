<?php

namespace App\Controllers;

use App\Libraries\BankAccountCrypto;
use App\Models\MpzBankAccountModel;
use App\Models\MpzUnitModel;
use Config\Database;

class MpzBankAccountController extends BaseController
{
    public function store(int $unitId)
    {
        if (! $this->auth->canAccessUnit($unitId, 'bank_accounts.manage')) {
            return $this->forbiddenResponse('Anda tidak memiliki izin menambah rekening untuk unit ini.', 'MPZ_UNIT', (string) $unitId);
        }

        $unit = (new MpzUnitModel())->find($unitId);
        if ($unit === null) {
            return redirect()->to('/mpz')->with('error', 'Unit MPZ tidak ditemukan.');
        }

        $rules = [
            'bank_name'      => 'required|min_length[2]|max_length[100]',
            'account_number' => 'required|min_length[6]|max_length[40]',
            'account_holder' => 'required|min_length[2]|max_length[150]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->with('error', implode(' ', $this->validator->getErrors()));
        }

        try {
            $crypto = (new BankAccountCrypto())->encrypt((string) $this->request->getPost('account_number'));
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $isPrimary = $this->request->getPost('is_primary') ? 1 : 0;
        $actor     = $this->auth->currentUser();
        $model     = new MpzBankAccountModel();

        $db = Database::connect();
        $db->transBegin();
        try {
            if ($isPrimary === 1) {
                $model->where('unit_id', $unitId)->set(['is_primary' => 0])->update();
            }

            $nowUtc    = gmdate('Y-m-d H:i:s');
            $accountId = (int) $model->insert([
                'unit_id'              => $unitId,
                'bank_name'            => trim((string) $this->request->getPost('bank_name')),
                'account_number_enc'   => $crypto['encrypted'],
                'account_number_last4' => $crypto['last4'],
                'account_holder'       => trim((string) $this->request->getPost('account_holder')),
                'is_primary'           => $isPrimary,
                'verification_status'  => 'VERIFIED',
                'is_active'            => 1,
                'created_by'           => $actor['id'],
                'verified_by'          => $actor['id'],
                'verified_at'          => $nowUtc,
            ], true);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Gagal menyimpan rekening.');
            }
            $db->transCommit();

            $this->audit->log(
                'BANK_ACCOUNT_CREATE',
                'MPZ_UNIT',
                (string) $unitId,
                'SUCCESS',
                'Penambahan rekening pengembalian',
                ['bank_account_id' => $accountId, 'bank_name' => trim((string) $this->request->getPost('bank_name')), 'last4' => $crypto['last4']],
                $actor
            );

            return redirect()->to('/mpz/' . $unitId)
                ->with('active_mpz_tab', 'rekening')
                ->with('success', 'Rekening ' . $crypto['masked'] . ' berhasil disimpan (terenkripsi).');
        } catch (\Throwable $e) {
            $db->transRollback();
            return redirect()->back()->with('error', 'Gagal menambahkan rekening: ' . $e->getMessage());
        }
    }

    public function verify(int $unitId, int $accountId)
    {
        if (! $this->auth->canAccessUnit($unitId, 'bank_accounts.verify')) {
            return $this->forbiddenResponse('Anda tidak memiliki izin memverifikasi rekening unit ini.', 'MPZ_UNIT', (string) $unitId);
        }

        $model   = new MpzBankAccountModel();
        $account = $model->where('unit_id', $unitId)->find($accountId);
        if ($account === null) {
            return redirect()->to('/mpz/' . $unitId)->with('error', 'Rekening tidak ditemukan.');
        }

        $actor    = $this->auth->currentUser();
        $decision = strtoupper(trim((string) $this->request->getPost('decision')));
        $note     = trim((string) $this->request->getPost('verification_note'));

        if (! in_array($decision, ['VERIFIED', 'REJECTED'], true)) {
            return redirect()->back()->with('error', 'Keputusan verifikasi rekening tidak valid.');
        }

        if ($decision === 'REJECTED' && $note === '') {
            return redirect()->back()->with('error', 'Catatan alasan wajib diisi saat menolak rekening.');
        }

        // Separation of duties: the user who registered the account cannot verify it.
        if (! empty($account['created_by']) && (int) $account['created_by'] === (int) $actor['id']) {
            $this->audit->log(
                'BANK_ACCOUNT_VERIFY_SOD_BLOCK',
                'MPZ_UNIT',
                (string) $unitId,
                'DENIED',
                'Pencatat rekening tidak boleh memverifikasi rekening yang sama',
                ['bank_account_id' => $accountId],
                $actor
            );

            return redirect()->to('/mpz/' . $unitId)
                ->with('active_mpz_tab', 'rekening')
                ->with('error', 'Ditolak oleh pemisahan tugas: Anda tidak dapat memverifikasi rekening yang Anda daftarkan sendiri.');
        }

        $model->update($accountId, [
            'verification_status' => $decision,
            'verification_note'   => $note !== '' ? $note : null,
            'verified_by'         => $actor['id'],
            'verified_at'         => gmdate('Y-m-d H:i:s'),
        ]);

        $this->audit->log(
            'BANK_ACCOUNT_' . $decision,
            'MPZ_UNIT',
            (string) $unitId,
            'SUCCESS',
            $note !== '' ? $note : 'Verifikasi rekening pengembalian',
            ['bank_account_id' => $accountId, 'last4' => $account['account_number_last4']],
            $actor
        );

        return redirect()->to('/mpz/' . $unitId)
            ->with('active_mpz_tab', 'rekening')
            ->with('success', 'Status rekening ****' . $account['account_number_last4'] . ' diperbarui menjadi ' . ($decision === 'VERIFIED' ? 'Terverifikasi' : 'Ditolak') . '.');
    }
}
