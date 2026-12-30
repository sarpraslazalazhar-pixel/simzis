<?php

namespace App\Controllers;

use App\Libraries\BankAccountCrypto;
use App\Models\AppSettingModel;
use App\Models\MpzBankAccountModel;
use App\Models\MpzCategoryModel;
use App\Models\MpzUnitModel;
use App\Models\OnboardingRequestModel;
use App\Models\RegionMembershipModel;
use Config\Database;

class OnboardingController extends BaseController
{
    public function publicForm(): string
    {
        $enabled = (new AppSettingModel())->isBoolEnabled(AppSettingModel::KEY_ONBOARDING_PUBLIC, true);
        if (! $enabled) {
            return view('onboarding/public_form', [
                'pageTitle'     => 'Gabung MPZ Ditutup Sementara',
                'isOpen'        => false,
                'categories'    => [],
                'categoryMeta'  => [],
                'provinces'     => [],
                'loadTomSelect' => false,
                'shellWide'     => false,
            ], ['saveData' => false]);
        }

        $categories = (new MpzCategoryModel())
            ->where('is_active', 1)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('name', 'ASC')
            ->findAll();

        return view('onboarding/public_form', [
            'pageTitle'     => 'Gabung MPZ',
            'isOpen'        => true,
            'categories'    => $categories,
            'categoryMeta'  => mpz_build_category_form_meta($categories),
            'provinces'     => mpz_indonesian_provinces(),
            'loadTomSelect' => true,
            'shellWide'     => true,
        ], ['saveData' => false]);
    }

    public function submitPublic()
    {
        if (! (new AppSettingModel())->isBoolEnabled(AppSettingModel::KEY_ONBOARDING_PUBLIC, true)) {
            return redirect()->to('/ajukan-akses')
                ->with('error', 'Pendaftaran Gabung MPZ sedang ditutup sementara oleh Admin LAZWAF.');
        }

        $post = $this->request->getPost();
        $post = is_array($post) ? $post : [];

        $categoryId = (int) ($post['category_id'] ?? 0);
        $category   = $categoryId > 0 ? (new MpzCategoryModel())->where('is_active', 1)->find($categoryId) : null;

        $dataToValidate = [
            'category_id' => $categoryId > 0 ? (string) $categoryId : '',
            'name'        => trim((string) ($post['name'] ?? '')),
            'address'     => trim((string) ($post['address'] ?? '')),
            'postal_code' => trim((string) ($post['postal_code'] ?? '')),
            'province'    => trim((string) ($post['province'] ?? '')),
            'city'        => trim((string) ($post['city'] ?? '')),
            'district'    => trim((string) ($post['district'] ?? '')),
            'subdistrict' => trim((string) ($post['subdistrict'] ?? '')),
            'pic_name'    => trim((string) ($post['pic_name'] ?? '')),
            'phone'       => trim((string) ($post['phone'] ?? '')),
            'email'       => strtolower(trim((string) ($post['email'] ?? ''))),
        ];

        $rules = [
            'category_id' => 'required|is_natural_no_zero',
            'name'        => 'required|min_length[3]|max_length[180]',
            'address'     => 'required|min_length[3]|max_length[1000]',
            'postal_code' => 'permit_empty|regex_match[/^\d{5}$/]',
            'province'    => 'permit_empty|max_length[100]',
            'city'        => 'permit_empty|max_length[100]',
            'district'    => 'permit_empty|max_length[100]',
            'subdistrict' => 'permit_empty|max_length[100]',
            'pic_name'    => 'required|min_length[2]|max_length[150]',
            'phone'       => 'permit_empty|max_length[40]|regex_match[/^' . mpz_phone_pattern() . '$/D]',
            'email'       => 'required|valid_email|max_length[191]',
        ];

        $messages = [
            'category_id' => [
                'required'           => 'Kategori MPZ wajib dipilih.',
                'is_natural_no_zero' => 'Kategori MPZ wajib dipilih.',
            ],
            'name' => [
                'required'   => 'Nama Mitra wajib diisi.',
                'min_length' => 'Nama Mitra minimal 3 karakter.',
                'max_length' => 'Nama Mitra maksimal 180 karakter.',
            ],
            'address' => [
                'required'   => 'Alamat wajib diisi.',
                'min_length' => 'Alamat minimal 3 karakter.',
                'max_length' => 'Alamat maksimal 1000 karakter.',
            ],
            'postal_code' => [
                'regex_match' => 'Kodepos harus terdiri dari 5 digit angka.',
            ],
            'pic_name' => [
                'required'   => 'Nama Kontak (PIC) wajib diisi.',
                'min_length' => 'Nama Kontak (PIC) minimal 2 karakter.',
                'max_length' => 'Nama Kontak (PIC) maksimal 150 karakter.',
            ],
            'phone' => [
                'regex_match' => 'Nomor telepon hanya boleh berisi angka, spasi, +, -, titik, dan tanda kurung.',
            ],
            'email' => [
                'required'    => 'Email aktif wajib diisi untuk menerima info login.',
                'valid_email' => 'Format email tidak valid.',
                'max_length'  => 'Email maksimal 191 karakter.',
            ],
        ];

        if (! $this->validateData($dataToValidate, $rules, $messages)) {
            return $this->redirectBackWithSafeInput(implode(' ', $this->validator->getErrors()));
        }

        if ($category === null) {
            return $this->redirectBackWithSafeInput('Kategori MPZ tidak valid.');
        }

        // Affiliation is determined strictly by LAZ reviewers during onboarding approval.
        $bankName      = trim((string) ($post['bank_name'] ?? ''));
        $accountNumber = trim((string) ($post['account_number'] ?? ''));
        $accountHolder = trim((string) ($post['account_holder'] ?? ''));
        $bankPayload   = [
            'bank_name'               => null,
            'bank_account_number_enc' => null,
            'bank_account_last4'      => null,
            'bank_account_holder'     => null,
        ];

        if ($bankName !== '' || $accountNumber !== '' || $accountHolder !== '') {
            if (mb_strlen($bankName) < 2 || mb_strlen($bankName) > 100) {
                return $this->redirectBackWithSafeInput('Nama Bank wajib diisi (2–100 karakter) jika ingin mencatat rekening.');
            }
            if ($accountNumber === '') {
                return $this->redirectBackWithSafeInput('Nomer Rekening wajib diisi (6–30 digit angka) jika ingin mencatat rekening.');
            }
            if (mb_strlen($accountHolder) < 2 || mb_strlen($accountHolder) > 150) {
                return $this->redirectBackWithSafeInput('Nama Pemilik Rekening wajib diisi (2–150 karakter) jika ingin mencatat rekening.');
            }

            try {
                $crypto = (new BankAccountCrypto())->encrypt($accountNumber);
            } catch (\Throwable $e) {
                $msg = $e instanceof \InvalidArgumentException
                    ? $e->getMessage()
                    : 'Gagal memproses nomor rekening. Silakan kosongkan kolom rekening atau coba kembali nanti.';

                return $this->redirectBackWithSafeInput($msg);
            }

            $bankPayload = [
                'bank_name'               => $bankName,
                'bank_account_number_enc' => $crypto['encrypted'],
                'bank_account_last4'      => $crypto['last4'],
                'bank_account_holder'     => $accountHolder,
            ];
        }

        $model    = new OnboardingRequestModel();
        $existing = $model
            ->where('applicant_email', $dataToValidate['email'])
            ->where('proposed_unit_name', $dataToValidate['name'])
            ->whereIn('status', ['SUBMITTED', 'REVISION_REQUESTED'])
            ->first();

        if ($existing !== null) {
            return $this->redirectBackWithSafeInput(
                'Permohonan untuk email dan lembaga tersebut masih diproses dengan kode ' . $existing['request_code'] . '.'
            );
        }

        $requestCode = 'ONB-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $id          = $model->insert([
            'request_code'            => $requestCode,
            'unit_id'                 => null,
            'proposed_unit_name'      => $dataToValidate['name'],
            'proposed_category_id'    => $categoryId,
            'proposed_region_id'      => null,
            'affiliation_type'        => null,
            'internal_type'           => null,
            'address'                 => $dataToValidate['address'],
            'postal_code'             => $dataToValidate['postal_code'] !== '' ? $dataToValidate['postal_code'] : null,
            'province'                => $dataToValidate['province'] !== '' ? $dataToValidate['province'] : null,
            'city'                    => $dataToValidate['city'] !== '' ? $dataToValidate['city'] : null,
            'district'                => $dataToValidate['district'] !== '' ? $dataToValidate['district'] : null,
            'subdistrict'             => $dataToValidate['subdistrict'] !== '' ? $dataToValidate['subdistrict'] : null,
            'applicant_name'          => $dataToValidate['pic_name'],
            'applicant_title'         => null,
            'applicant_email'         => $dataToValidate['email'],
            'applicant_phone'         => $dataToValidate['phone'] !== '' ? $dataToValidate['phone'] : null,
            'bank_name'               => $bankPayload['bank_name'],
            'bank_account_number_enc' => $bankPayload['bank_account_number_enc'],
            'bank_account_last4'      => $bankPayload['bank_account_last4'],
            'bank_account_holder'     => $bankPayload['bank_account_holder'],
            'notes'                   => null,
            'status'                  => 'SUBMITTED',
        ], true);

        $this->audit->log(
            'ONBOARDING_SUBMIT',
            'ONBOARDING_REQUEST',
            (string) $id,
            'SUCCESS',
            'Permohonan Gabung MPZ dikirim',
            [
                'request_code'  => $requestCode,
                'email'         => $dataToValidate['email'],
                'category_id'   => $categoryId,
                'bank_included' => $bankPayload['bank_account_last4'] !== null,
            ]
        );

        return redirect()->to('/ajukan-akses')->with(
            'success',
            'Permohonan Gabung MPZ berhasil dikirim dengan nomor pelacakan ' . $requestCode . '. Tim LAZWAF akan memvalidasi data sebelum membuat akun dan mengirim info login ke email Anda.'
        );
    }

    public function index(): string
    {
        $statusFilter = strtoupper(trim((string) $this->request->getGet('status')));
        $q            = trim((string) $this->request->getGet('q'));

        if (! in_array($statusFilter, ['SUBMITTED', 'REVISION_REQUESTED', 'APPROVED', 'REJECTED'], true)) {
            $statusFilter = '';
        }

        $db      = Database::connect();
        $countRow = $db->table('onboarding_requests')
            ->select(
                "COUNT(*) AS total_all, "
                . "SUM(CASE WHEN status = 'SUBMITTED' THEN 1 ELSE 0 END) AS total_submitted, "
                . "SUM(CASE WHEN status = 'REVISION_REQUESTED' THEN 1 ELSE 0 END) AS total_revision, "
                . "SUM(CASE WHEN status = 'APPROVED' THEN 1 ELSE 0 END) AS total_approved, "
                . "SUM(CASE WHEN status = 'REJECTED' THEN 1 ELSE 0 END) AS total_rejected",
                false
            )
            ->get()
            ->getRowArray() ?: [];

        $builder = $db->table('onboarding_requests o')
            ->select(
                'o.id, o.request_code, o.unit_id, o.proposed_unit_name, o.proposed_category_id, o.proposed_region_id, '
                . 'o.affiliation_type, o.internal_type, o.address, o.postal_code, o.province, o.city, o.district, o.subdistrict, '
                . 'o.applicant_name, o.applicant_title, o.applicant_email, o.applicant_phone, '
                . 'o.bank_name, o.bank_account_last4, o.bank_account_holder, o.notes, '
                . 'o.status, o.review_note, o.reviewed_by, o.reviewed_at, o.created_at, o.updated_at, '
                . 'c.name AS category_name, c.code AS category_code, c.entity_group, '
                . 'r.name AS region_name, u.name AS existing_unit_name, u.code AS existing_unit_code, '
                . 'rv.full_name AS reviewer_name'
            )
            ->join('mpz_categories c', 'c.id = o.proposed_category_id')
            ->join('regions r', 'r.id = o.proposed_region_id', 'left')
            ->join('mpz_units u', 'u.id = o.unit_id', 'left')
            ->join('users rv', 'rv.id = o.reviewed_by', 'left');

        if ($statusFilter !== '') {
            $builder->where('o.status', $statusFilter);
        }

        if ($q !== '') {
            $builder->groupStart()
                ->like('o.request_code', $q)
                ->orLike('o.applicant_name', $q)
                ->orLike('o.applicant_email', $q)
                ->orLike('o.proposed_unit_name', $q)
                ->orLike('o.city', $q)
                ->orLike('o.province', $q)
                ->orLike('u.name', $q)
                ->groupEnd();
        }

        $requests = $builder->orderBy('o.created_at', 'DESC')->get()->getResultArray();

        $approvedUnitIds = [];
        foreach ($requests as $req) {
            if (($req['status'] ?? '') === 'APPROVED' && ! empty($req['unit_id'])) {
                $approvedUnitIds[] = (int) $req['unit_id'];
            }
        }

        $unitsWithAccount = [];
        if ($approvedUnitIds !== []) {
            $accRows = $db->table('user_role_assignments ura')
                ->select('ura.scope_unit_id')
                ->join('roles r', 'r.id = ura.role_id')
                ->join('users u_acc', 'u_acc.id = ura.user_id')
                ->where('ura.revoked_at', null)
                ->where('ura.scope_type', 'UNIT')
                ->where('r.code', 'mpz')
                ->where('u_acc.deleted_at', null)
                ->where('u_acc.status', 'ACTIVE')
                ->whereIn('ura.scope_unit_id', array_values(array_unique($approvedUnitIds)))
                ->get()
                ->getResultArray();

            foreach ($accRows as $row) {
                $unitsWithAccount[(int) $row['scope_unit_id']] = true;
            }
        }

        $channels = $db->tableExists('channels')
            ? $db->table('channels')->where('is_active', 1)->orderBy('parent_type', 'DESC')->orderBy('sort_order', 'ASC')->get()->getResultArray()
            : [];
        $regions  = $db->table('regions')->where('status', 'ACTIVE')->orderBy('name', 'ASC')->get()->getResultArray();

        return $this->renderView('onboarding/index', [
            'pageTitle'         => 'Antrean Onboarding MPZ',
            'activeMenu'        => 'onboarding',
            'requests'          => $requests,
            'channels'          => $channels,
            'regions'           => $regions,
            'unitsWithAccount'  => $unitsWithAccount,
            'canCreateAccount'  => $this->auth->hasAnyPermission(['users.manage', 'mpz_users.manage']),
            'statusFilter'      => $statusFilter,
            'q'                 => $q,
            'publicFormEnabled' => (new AppSettingModel())->isBoolEnabled(AppSettingModel::KEY_ONBOARDING_PUBLIC, true),
            'counts'            => [
                'all'                => (int) ($countRow['total_all'] ?? 0),
                'SUBMITTED'          => (int) ($countRow['total_submitted'] ?? 0),
                'REVISION_REQUESTED' => (int) ($countRow['total_revision'] ?? 0),
                'APPROVED'           => (int) ($countRow['total_approved'] ?? 0),
                'REJECTED'           => (int) ($countRow['total_rejected'] ?? 0),
            ],
        ]);
    }

    public function togglePublicForm()
    {
        $rawEnabled = (string) ($this->request->getPost('enabled') ?? '');
        if (! in_array($rawEnabled, ['0', '1'], true)) {
            return redirect()->to('/akses/onboarding')->with('error', 'Pilihan status formulir Gabung MPZ tidak valid.');
        }

        $enabled = $rawEnabled === '1';
        $actor   = $this->auth->currentUser();
        (new AppSettingModel())->setValue(
            AppSettingModel::KEY_ONBOARDING_PUBLIC,
            $enabled ? '1' : '0',
            isset($actor['id']) ? (int) $actor['id'] : null
        );

        $this->audit->log(
            'ONBOARDING_PUBLIC_TOGGLE',
            'SETTING',
            AppSettingModel::KEY_ONBOARDING_PUBLIC,
            'SUCCESS',
            $enabled ? 'Formulir publik Gabung MPZ diaktifkan' : 'Formulir publik Gabung MPZ dinonaktifkan',
            ['enabled' => $enabled],
            $actor
        );

        $message = $enabled
            ? 'Formulir publik Gabung MPZ berhasil diaktifkan.'
            : 'Formulir publik Gabung MPZ berhasil dinonaktifkan. Pengunjung tidak dapat mengirim pengajuan baru hingga diaktifkan kembali.';

        return redirect()->to('/akses/onboarding')->with('success', $message);
    }

    public function decide(int $id)
    {
        $decision   = strtoupper(trim((string) $this->request->getPost('decision')));
        $reviewNote = trim((string) $this->request->getPost('review_note'));
        $actor      = $this->auth->currentUser();

        if (! in_array($decision, ['APPROVED', 'REJECTED'], true)) {
            return redirect()->back()->with('error', 'Keputusan tidak valid.');
        }

        if ($decision === 'REJECTED' && $reviewNote === '') {
            return redirect()->back()->with('error', 'Catatan alasan wajib diisi saat menolak permohonan.');
        }

        $model   = new OnboardingRequestModel();
        $request = $model->find($id);
        if ($request === null) {
            return redirect()->to('/akses/onboarding')->with('error', 'Permohonan tidak ditemukan.');
        }

        if (! in_array($request['status'], ['SUBMITTED', 'REVISION_REQUESTED'], true)) {
            return redirect()->back()->with('error', 'Permohonan ini sudah diputuskan sebelumnya.');
        }

        if ($decision !== 'APPROVED') {
            $model->update($id, [
                'status'      => $decision,
                'review_note' => $reviewNote,
                'reviewed_by' => $actor['id'],
                'reviewed_at' => gmdate('Y-m-d H:i:s'),
            ]);

            $this->audit->log(
                'ONBOARDING_' . $decision,
                'ONBOARDING_REQUEST',
                (string) $id,
                'SUCCESS',
                $reviewNote,
                ['request_code' => $request['request_code']],
                $actor
            );

            return redirect()->to('/akses/onboarding')->with('success', 'Permohonan ' . $request['request_code'] . ' telah ditolak.');
        }

        $db = Database::connect();
        $db->transBegin();

        try {
            $unitId              = (int) ($request['unit_id'] ?? 0);
            $createdUnit         = false;
            $bankAdded           = null;
            $decidedAffiliation  = null;
            $decidedInternalType = null;

            if ($unitId <= 0) {
                $createdUnit = true;
                $category    = (new MpzCategoryModel())->find($request['proposed_category_id']);
                $post        = $this->request->getPost();
                $post        = is_array($post) ? $post : [];

                $channelId    = null;
                $affType      = 'INTERNAL';
                $internalType = null;
                $postedChanId = (int) ($post['channel_id'] ?? 0);

                if ($postedChanId > 0 && $db->tableExists('channels')) {
                    $chRow = $db->table('channels')->where('id', $postedChanId)->where('is_active', 1)->get(1)->getRowArray();
                    if ($chRow === null) {
                        $db->transRollback();

                        return redirect()->to('/akses/onboarding')->with('error', 'Kanal kemitraan tidak valid atau sudah nonaktif.');
                    }
                    $channelId    = (int) $chRow['id'];
                    $affType      = strtoupper((string) ($chRow['parent_type'] ?? 'INTERNAL')) === 'EXTERNAL' ? 'EXTERNAL' : 'INTERNAL';
                    $sub          = strtoupper(trim((string) ($chRow['sub_type'] ?? '')));
                    $internalType = $affType === 'EXTERNAL' ? null : ($sub !== '' ? $sub : null);
                } else {
                    $primaryMeta = mpz_primary_category_meta((string) ($category['code'] ?? ''), (string) ($category['entity_group'] ?? ''));
                    if (in_array($primaryMeta['group'], ['YAYASAN', 'KOMUNITAS'], true)) {
                        $affType      = 'EXTERNAL';
                        $internalType = null;
                    } else {
                        $affInput = mpz_resolve_affiliation_input([
                            'affiliation_submitted' => '1',
                            'affiliation_type'      => $post['affiliation_type'] ?? '',
                            'internal_type'         => $post['internal_type'] ?? '',
                        ], null, $category);
                        if (! $affInput['ok']) {
                            $db->transRollback();

                            return redirect()->to('/akses/onboarding')->with('error', (string) $affInput['error']);
                        }
                        $affType      = $affInput['affiliation_type'];
                        $internalType = $affInput['internal_type'];
                    }
                    if ($db->tableExists('channels')) {
                        $chCode = $affType === 'EXTERNAL' ? 'EXTERNAL' : ($internalType === 'CABANG' ? 'INTERNAL_CABANG' : 'INTERNAL_MITRA');
                        $chRow  = $db->table('channels')->where('code', $chCode)->get(1)->getRowArray();
                        $channelId = $chRow !== null ? (int) $chRow['id'] : null;
                    }
                }

                $postedRegionId = (int) ($post['region_id'] ?? 0);
                $regionId       = $postedRegionId > 0 ? $postedRegionId : (! empty($request['proposed_region_id']) ? (int) $request['proposed_region_id'] : null);

                $decidedAffiliation  = $affType;
                $decidedInternalType = $internalType;

                $unitModel = new MpzUnitModel();
                $seq       = $unitModel->withDeleted()->countAllResults() + 1;
                $unitCode  = strtoupper(preg_replace('/[^A-Z0-9]+/', '', (string) ($category['code'] ?? 'MPZ'))) . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
                while ($unitModel->where('code', $unitCode)->first() !== null) {
                    $seq++;
                    $unitCode = strtoupper(preg_replace('/[^A-Z0-9]+/', '', (string) ($category['code'] ?? 'MPZ'))) . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
                }

                $unitId = (int) $unitModel->insert([
                    'code'               => $unitCode,
                    'name'               => $request['proposed_unit_name'],
                    'category_id'        => (int) $request['proposed_category_id'],
                    'channel_id'         => $channelId,
                    'affiliation_type'   => $affType,
                    'internal_type'      => $internalType,
                    'region_id'          => $regionId,
                    'leader_title'       => $category['default_leader_title'] ?? 'Pimpinan Lembaga',
                    'pic_name'           => $request['applicant_name'],
                    'pic_title'          => $request['applicant_title'] ?: null,
                    'phone'              => $request['applicant_phone'] ?: null,
                    'email'              => $request['applicant_email'],
                    'address'            => $request['address'] ?: null,
                    'postal_code'        => $request['postal_code'] ?: null,
                    'province'           => $request['province'] ?: null,
                    'city'               => $request['city'] ?: null,
                    'district'           => $request['district'] ?: null,
                    'subdistrict'        => $request['subdistrict'] ?: null,
                    'partnership_status' => 'ACTIVE',
                    'active_from'        => date('Y-m-d'),
                    'created_by'         => $actor['id'],
                    'updated_by'         => $actor['id'],
                ], true);

                if ($regionId !== null && $regionId > 0) {
                    (new RegionMembershipModel())->insert([
                        'region_id'     => $regionId,
                        'unit_id'       => $unitId,
                        'valid_from'    => date('Y-m-d'),
                        'change_reason' => 'Pemetaan awal dari onboarding ' . $request['request_code'],
                        'created_by'    => $actor['id'],
                    ]);
                }

                if (
                    ! empty($request['bank_name'])
                    && ! empty($request['bank_account_number_enc'])
                    && ! empty($request['bank_account_last4'])
                    && ! empty($request['bank_account_holder'])
                ) {
                    $bankId = (int) (new MpzBankAccountModel())->insert([
                        'unit_id'              => $unitId,
                        'bank_name'            => (string) $request['bank_name'],
                        'account_number_enc'   => (string) $request['bank_account_number_enc'],
                        'account_number_last4' => (string) $request['bank_account_last4'],
                        'account_holder'       => (string) $request['bank_account_holder'],
                        'is_primary'           => 1,
                        'verification_status'  => 'VERIFIED',
                        'is_active'            => 1,
                        'created_by'           => $actor['id'],
                        'verified_by'          => $actor['id'],
                        'verified_at'          => gmdate('Y-m-d H:i:s'),
                    ], true);

                    if ($bankId > 0) {
                        $bankAdded = [
                            'bank_account_id' => $bankId,
                            'bank_name'       => (string) $request['bank_name'],
                            'last4'           => (string) $request['bank_account_last4'],
                        ];
                    }
                }
            }

            $unitRow        = (new MpzUnitModel())->find($unitId);
            $unitName       = (string) ($unitRow['name'] ?? $request['proposed_unit_name'] ?? '');
            $reviewNoteText = $reviewNote !== ''
                ? $reviewNote
                : ($createdUnit
                    ? 'Disetujui dan unit Data MPZ telah dibuat. Menunggu pembuatan akun login di Manajemen Pengguna.'
                    : 'Disetujui. Menunggu pembuatan akun login di Manajemen Pengguna.');

            $onbUpdate = [
                'unit_id'       => $unitId,
                'status'        => 'APPROVED',
                'review_note'   => $reviewNoteText,
                'reviewed_by'   => $actor['id'],
                'reviewed_at'   => gmdate('Y-m-d H:i:s'),
                'invitation_id' => null,
            ];
            if ($decidedAffiliation !== null) {
                $onbUpdate['affiliation_type'] = $decidedAffiliation;
                $onbUpdate['internal_type']    = $decidedInternalType;
            }
            $model->update($id, $onbUpdate);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi persetujuan gagal disimpan.');
            }
            $db->transCommit();

            if ($bankAdded !== null) {
                $this->audit->log(
                    'BANK_ACCOUNT_CREATE',
                    'MPZ_UNIT',
                    (string) $unitId,
                    'SUCCESS',
                    'Rekening pengembalian disalin dari permohonan onboarding ' . $request['request_code'],
                    $bankAdded,
                    $actor
                );
            }

            $this->audit->log(
                'ONBOARDING_APPROVED',
                'ONBOARDING_REQUEST',
                (string) $id,
                'SUCCESS',
                $createdUnit
                    ? 'Permohonan disetujui dan unit Data MPZ dibuat (menunggu pembuatan akun)'
                    : 'Permohonan disetujui (menunggu pembuatan akun)',
                [
                    'request_code'    => $request['request_code'],
                    'unit_id'         => $unitId,
                    'account_created' => false,
                    'bank_copied'     => $bankAdded !== null,
                ],
                $actor
            );

            $bankSuffix = $bankAdded !== null ? ' Rekening ****' . $bankAdded['last4'] . ' ikut dicatat (menunggu verifikasi).' : '';
            $successMsg = $createdUnit
                ? 'Permohonan ' . $request['request_code'] . ' disetujui dan unit Data MPZ (' . $unitName . ') berhasil dibuat.' . $bankSuffix
                : 'Permohonan ' . $request['request_code'] . ' disetujui untuk unit ' . $unitName . '.' . $bankSuffix;
            $successMsg .= ' Akun login belum dibuat — buka Manajemen Pengguna (centang kirim email) saat siap mengirimkan akses login.';

            return redirect()->to('/akses/onboarding')->with('success', $successMsg);
        } catch (\Throwable $e) {
            $db->transRollback();

            return redirect()->back()->with('error', 'Gagal memproses persetujuan: ' . $e->getMessage());
        }
    }

    private function redirectBackWithSafeInput(string $error)
    {
        $post = $this->request->getPost();
        if (is_array($post)) {
            unset($post['account_number'], $post[csrf_token()]);
        } else {
            $post = [];
        }

        return redirect()->to('/ajukan-akses')
            ->with('_ci_old_input', ['get' => [], 'post' => $post])
            ->with('error', $error);
    }
}
