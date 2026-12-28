<?php

namespace App\Controllers;

use App\Libraries\MpzPicAccessService;
use App\Models\MpzUnitModel;

class MpzPicController extends BaseController
{
    /**
     * Only unlinking an existing PIC assignment is allowed from Data MPZ.
     * Creating or inviting accounts must go through Manajemen Pengguna.
     */
    public function revokeAssignment(int $unitId, int $assignmentId)
    {
        if (! $this->auth->canAccessUnit($unitId)) {
            return $this->forbiddenResponse('Anda tidak memiliki izin mencabut akses PIC pada unit MPZ ini.', 'MPZ_UNIT', (string) $unitId);
        }

        if ((new MpzUnitModel())->find($unitId) === null) {
            return redirect()->to('/mpz')->with('error', 'Unit MPZ tidak ditemukan.');
        }

        $reason = trim((string) ($this->request->getPost('reason') ?? ''));

        try {
            (new MpzPicAccessService($this->audit))->revokePicAssignment(
                $unitId,
                $assignmentId,
                $reason,
                $this->auth->currentUser()
            );
        } catch (\Throwable $e) {
            return redirect()->to('/mpz/' . $unitId)
                ->with('active_mpz_tab', 'pic')
                ->with('error', $e->getMessage());
        }

        return redirect()->to('/mpz/' . $unitId)
            ->with('active_mpz_tab', 'pic')
            ->with('success', 'Akses login PIC pada unit ini telah dicabut dan langsung berlaku.');
    }
}
