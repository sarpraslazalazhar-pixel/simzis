<?php

namespace App\Controllers;

use App\Libraries\BankAccountCrypto;
use App\Libraries\MpzPicAccessService;
use App\Models\MpzBankAccountModel;
use App\Models\MpzCategoryModel;
use App\Models\MpzUnitModel;
use App\Models\RegionMembershipModel;
use App\Models\RegionModel;
use Config\Database;

class MpzUnitController extends BaseController
{
    public function index(): string
    {
        $filters    = $this->readListFilters();
        $allowed    = $this->auth->accessibleUnitIds();
        $unitModel  = $this->buildFilteredUnitModel($filters, $allowed);
        $units      = $unitModel->paginate($filters['per_page']);
        $categories = (new MpzCategoryModel())->orderBy('sort_order', 'ASC')->orderBy('name', 'ASC')->findAll();
        $activeCats = array_values(array_filter($categories, static fn (array $c): bool => (int) ($c['is_active'] ?? 0) === 1));
        $regions    = (new RegionModel())->where('status', 'ACTIVE')->orderBy('name', 'ASC')->findAll();
        $channels   = Database::connect()->tableExists('channels')
            ? Database::connect()->table('channels')->where('is_active', 1)->orderBy('parent_type', 'DESC')->orderBy('sort_order', 'ASC')->get()->getResultArray()
            : [];

        return $this->renderView('mpz/index', [
            'pageTitle'          => 'Database MPZ',
            'activeMenu'         => 'mpz',
            'units'              => $units,
            'pager'              => $unitModel->pager,
            'quickCounts'        => $this->computeQuickCounts($filters, $allowed),
            'categories'         => $categories,
            'activeCategories'   => $activeCats,
            'regions'            => $regions,
            'channels'           => $channels,
            'unpartneredSchools' => $this->loadUnpartneredSchools(),
            'provinces'          => mpz_indonesian_provinces(),
            'createCategoryMeta' => $this->buildCategoryFormMeta($activeCats),
            'editCategoryMeta'   => $this->buildCategoryFormMeta($categories),
            'filters'            => $filters,
        ]);
    }

    public function exportCsv()
    {
        $filters = $this->readListFilters();
        $allowed = $this->auth->accessibleUnitIds();
        $rows    = $this->buildFilteredUnitModel($filters, $allowed)->findAll();

        $sanitize = static function (?string $value): string {
            $text = (string) ($value ?? '');
            if ($text !== '' && preg_match('/^[=+\-@\t\r]/', $text) === 1) {
                return "'" . $text;
            }

            return $text;
        };

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return redirect()->to('/mpz')->with('error', 'Gagal menyiapkan berkas ekspor CSV.');
        }

        // UTF-8 BOM so Microsoft Excel reads Indonesian characters cleanly.
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [
            'Kategori',
            'Nama MPZ',
            'Afiliasi',
            'Kanal',
            'Jenis Internal',
            'Yayasan Pengelola',
            'Regional',
            'Alamat',
            'Kodepos',
            'Provinsi',
            'Kota',
            'Kecamatan',
            'Kelurahan',
            'Sebutan Pimpinan',
            'Nama Pimpinan',
            'Nama Kontak (PIC)',
            'Telepon',
            'Email',
            'Username PIC',
            'Rekening Terverifikasi',
            'Status Kemitraan',
        ]);

        foreach ($rows as $row) {
            fputcsv($handle, [
                $sanitize((string) ($row['category_name'] ?? $row['category_code'] ?? '')),
                $sanitize((string) ($row['name'] ?? '')),
                $sanitize((string) (mpz_affiliation_types()[strtoupper((string) ($row['affiliation_type'] ?? 'INTERNAL'))] ?? ($row['affiliation_type'] ?? 'Internal'))),
                $sanitize((string) ($row['channel_name'] ?? '')),
                $sanitize(strtoupper((string) ($row['affiliation_type'] ?? '')) === 'EXTERNAL' ? '' : (mpz_internal_types()[strtoupper((string) ($row['internal_type'] ?? ''))] ?? '')),
                $sanitize((string) ($row['foundation_name'] ?? '')),
                $sanitize((string) ($row['region_name'] ?? '')),
                $sanitize((string) ($row['address'] ?? '')),
                $sanitize((string) ($row['postal_code'] ?? '')),
                $sanitize((string) ($row['province'] ?? '')),
                $sanitize((string) ($row['city'] ?? '')),
                $sanitize((string) ($row['district'] ?? '')),
                $sanitize((string) ($row['subdistrict'] ?? '')),
                $sanitize((string) ($row['leader_title'] ?? '')),
                $sanitize((string) ($row['leader_name'] ?? '')),
                $sanitize((string) ($row['pic_name'] ?? '')),
                $sanitize((string) ($row['phone'] ?? '')),
                $sanitize((string) ($row['email'] ?? '')),
                $sanitize((string) ($row['primary_pic_username'] ?? '')),
                ((int) ($row['verified_bank_count'] ?? 0)) > 0 ? 'Ya' : 'Belum',
                $sanitize((string) (mpz_partnership_statuses()[$row['partnership_status']]['label'] ?? ($row['partnership_status'] ?? ''))),
            ]);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        $this->audit->log(
            'MPZ_UNIT_EXPORT',
            'MPZ_UNIT',
            null,
            'SUCCESS',
            'Ekspor daftar Data MPZ ke CSV',
            ['row_count' => count($rows), 'quick' => $filters['quick'], 'pic_status' => $filters['pic_status'], 'bank_status' => $filters['bank_status'], 'affiliation' => $filters['affiliation'], 'province' => $filters['province']],
            $this->auth->currentUser()
        );

        $filename = 'data-mpz-' . date('Ymd-His') . '.csv';

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($csv);
    }

    public function create(): string
    {
        $categories = (new MpzCategoryModel())->where('is_active', 1)->orderBy('sort_order', 'ASC')->orderBy('name', 'ASC')->findAll();
        $regions    = (new RegionModel())->where('status', 'ACTIVE')->orderBy('name', 'ASC')->findAll();
        $channels   = Database::connect()->tableExists('channels')
            ? Database::connect()->table('channels')->where('is_active', 1)->orderBy('parent_type', 'DESC')->orderBy('sort_order', 'ASC')->get()->getResultArray()
            : [];

        return $this->renderView('mpz/form', [
            'pageTitle'          => 'Tambah Data MPZ',
            'activeMenu'         => 'mpz',
            'mode'               => 'create',
            'unit'               => null,
            'primaryPicUsername' => '',
            'activePicCount'     => 0,
            'categories'         => $categories,
            'regions'            => $regions,
            'channels'           => $channels,
            'unpartneredSchools' => $this->loadUnpartneredSchools(),
            'categoryMeta'       => $this->buildCategoryFormMeta($categories),
            'provinces'          => mpz_indonesian_provinces(),
        ]);
    }

    public function store()
    {
        $formSource     = (string) ($this->request->getPost('mpz_form_source') ?? '');
        $fromModal      = $formSource === 'index_modal';
        $foundationName = $this->request->getPost('foundation_name') ?? '';
        if (! is_string($foundationName)) {
            return $this->redirectBackWithSafeInput('Nama yayasan harus berupa teks.', $fromModal ? 'add-mpz-dialog' : null);
        }

        $categoryId = (int) ($this->request->getPost('category_id') ?? 0);
        $category   = $categoryId > 0 ? (new MpzCategoryModel())->find($categoryId) : null;

        $leaderTitleInput = trim((string) ($this->request->getPost('leader_title') ?? ''));
        $leaderTitle      = $leaderTitleInput !== ''
            ? $leaderTitleInput
            : (string) ($category['default_leader_title'] ?? 'Pimpinan Lembaga');

        $statusInput = strtoupper(trim((string) ($this->request->getPost('partnership_status') ?? '')));
        $status      = $statusInput !== '' ? $statusInput : 'ACTIVE';

        $emailRaw = trim((string) ($this->request->getPost('email') ?? ''));
        if ($emailRaw !== '' && ! $this->isValidEmailList($emailRaw)) {
            return $this->redirectBackWithSafeInput('Format email tidak valid.', $fromModal ? 'add-mpz-dialog' : null);
        }

        $affiliation = $this->resolveChannelAndAffiliation(null, $category);
        if (! $affiliation['ok']) {
            return $this->redirectBackWithSafeInput((string) $affiliation['error'], $fromModal ? 'add-mpz-dialog' : null);
        }

        $dataToValidate = [
            'name'               => trim((string) ($this->request->getPost('name') ?? '')),
            'foundation_name'    => trim($foundationName),
            'category_id'        => $categoryId > 0 ? (string) $categoryId : '',
            'region_id'          => (string) ($this->request->getPost('region_id') ?? ''),
            'leader_title'       => $leaderTitle,
            'leader_name'        => trim((string) ($this->request->getPost('leader_name') ?? '')),
            'pic_name'           => trim((string) ($this->request->getPost('pic_name') ?? '')),
            'pic_title'          => trim((string) ($this->request->getPost('pic_title') ?? '')),
            'phone'              => trim((string) ($this->request->getPost('phone') ?? '')),
            'email'              => $emailRaw,
            'province'           => trim((string) ($this->request->getPost('province') ?? '')),
            'city'               => trim((string) ($this->request->getPost('city') ?? '')),
            'regency'            => trim((string) ($this->request->getPost('regency') ?? '')),
            'district'           => trim((string) ($this->request->getPost('district') ?? '')),
            'subdistrict'        => trim((string) ($this->request->getPost('subdistrict') ?? '')),
            'postal_code'        => trim((string) ($this->request->getPost('postal_code') ?? '')),
            'address'            => trim((string) ($this->request->getPost('address') ?? '')),
            'sk_number'          => trim((string) ($this->request->getPost('sk_number') ?? '')),
            'partnership_status' => $status,
        ];

        $rules = [
            'name'               => 'required|min_length[3]|max_length[180]',
            'foundation_name'    => 'permit_empty|max_length[160]',
            'category_id'        => 'required|is_natural_no_zero',
            'region_id'          => 'permit_empty|is_natural',
            'leader_title'       => 'required|max_length[80]',
            'leader_name'        => 'permit_empty|max_length[150]',
            'pic_name'           => 'permit_empty|max_length[150]',
            'pic_title'          => 'permit_empty|max_length[100]',
            'phone'              => 'permit_empty|max_length[40]|regex_match[/^' . mpz_phone_pattern() . '$/D]',
            'email'              => 'permit_empty|max_length[191]',
            'province'           => 'permit_empty|max_length[100]',
            'city'               => 'permit_empty|max_length[100]',
            'regency'            => 'permit_empty|max_length[100]',
            'district'           => 'permit_empty|max_length[100]',
            'subdistrict'        => 'permit_empty|max_length[100]',
            'postal_code'        => 'permit_empty|regex_match[/^\d{5}$/]',
            'address'            => 'required|min_length[3]|max_length[1000]',
            'sk_number'          => 'permit_empty|max_length[120]',
            'partnership_status' => 'required|in_list[DRAFT,ACTIVE,SUSPENDED,INACTIVE]',
        ];

        $messages = [
            'name' => [
                'required'   => 'Nama MPZ wajib diisi.',
                'min_length' => 'Nama MPZ minimal 3 karakter.',
                'max_length' => 'Nama MPZ maksimal 180 karakter.',
            ],
            'category_id' => [
                'required'           => 'Kategori MPZ wajib dipilih.',
                'is_natural_no_zero' => 'Kategori MPZ wajib dipilih.',
            ],
            'foundation_name' => [
                'is_not_unique' => 'Yayasan pengelola harus dipilih dari Master Yayasan.',
            ],
            'phone' => [
                'regex_match' => 'Nomor telepon hanya boleh berisi angka, spasi, +, -, titik, dan tanda kurung.',
            ],
            'postal_code' => [
                'regex_match' => 'Kodepos harus terdiri dari 5 digit angka.',
            ],
            'address' => [
                'required'   => 'Alamat wajib diisi.',
                'min_length' => 'Alamat minimal 3 karakter.',
                'max_length' => 'Alamat maksimal 1000 karakter.',
            ],
            'partnership_status' => [
                'required' => 'Status kemitraan wajib dipilih.',
                'in_list'  => 'Status kemitraan tidak valid.',
            ],
        ];

        if (! $this->validateData($dataToValidate, $rules, $messages)) {
            return $this->redirectBackWithSafeInput(implode(' ', $this->validator->getErrors()), $fromModal ? 'add-mpz-dialog' : null);
        }

        if ($category === null) {
            return $this->redirectBackWithSafeInput('Kategori MPZ tidak ditemukan.', $fromModal ? 'add-mpz-dialog' : null);
        }

        $regionId = (int) ($this->request->getPost('region_id') ?? 0);
        if ($regionId > 0 && (new RegionModel())->find($regionId) === null) {
            return $this->redirectBackWithSafeInput('Wilayah tidak ditemukan.', $fromModal ? 'add-mpz-dialog' : null);
        }

        $picName   = trim((string) ($this->request->getPost('pic_name') ?? ''));
        $unitEmail = strtolower($emailRaw);
        $phone     = trim((string) ($this->request->getPost('phone') ?? ''));

        $actor      = $this->auth->currentUser();
        $activeFrom = trim((string) $this->request->getPost('active_from')) ?: date('Y-m-d');
        $metadata   = $this->collectMetadata();

        $db = Database::connect();
        $db->transBegin();

        try {
            $channelId = $affiliation['channel_id'];
            $code      = 'MPZ-' . strtoupper(bin2hex(random_bytes(8)));
            $unitId = (int) (new MpzUnitModel())->insert([
                'code'               => $code,
                'legacy_ref'         => trim((string) $this->request->getPost('legacy_ref')) ?: null,
                'name'               => $dataToValidate['name'],
                'foundation_name'    => trim($foundationName) ?: null,
                'category_id'        => $categoryId,
                'channel_id'         => $channelId,
                'affiliation_type'   => $affiliation['affiliation_type'],
                'internal_type'      => $affiliation['internal_type'],
                'region_id'          => $regionId > 0 ? $regionId : null,
                'leader_title'       => $leaderTitle,
                'leader_name'        => trim((string) $this->request->getPost('leader_name')) ?: null,
                'pic_name'           => $picName !== '' ? $picName : null,
                'pic_title'          => trim((string) $this->request->getPost('pic_title')) ?: null,
                'phone'              => $phone !== '' ? $phone : null,
                'email'              => $unitEmail !== '' ? $unitEmail : null,
                'address'            => $dataToValidate['address'] !== '' ? $dataToValidate['address'] : null,
                'province'           => $dataToValidate['province'] !== '' ? $dataToValidate['province'] : null,
                'city'               => $dataToValidate['city'] !== '' ? $dataToValidate['city'] : null,
                'regency'            => $dataToValidate['regency'] !== '' ? $dataToValidate['regency'] : null,
                'district'           => $dataToValidate['district'] !== '' ? $dataToValidate['district'] : null,
                'subdistrict'        => $dataToValidate['subdistrict'] !== '' ? $dataToValidate['subdistrict'] : null,
                'postal_code'        => $dataToValidate['postal_code'] !== '' ? $dataToValidate['postal_code'] : null,
                'is_kpw'             => $this->request->getPost('is_kpw') ? 1 : 0,
                'sk_number'          => trim((string) $this->request->getPost('sk_number')) ?: null,
                'sk_valid_until'     => trim((string) $this->request->getPost('sk_valid_until')) ?: null,
                'partnership_status' => $status,
                'active_from'        => $activeFrom,
                'active_to'          => trim((string) $this->request->getPost('active_to')) ?: null,
                'metadata_json'      => ! empty($metadata) ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null,
                'notes'              => trim((string) $this->request->getPost('notes')) ?: null,
                'created_by'         => $actor['id'],
                'updated_by'         => $actor['id'],
            ], true);

            if ($regionId > 0) {
                (new RegionMembershipModel())->insert([
                    'region_id'     => $regionId,
                    'unit_id'       => $unitId,
                    'valid_from'    => $activeFrom,
                    'change_reason' => 'Penempatan wilayah awal saat pendaftaran unit.',
                    'created_by'    => $actor['id'],
                ]);
            }

            $internalSchoolId = (int) ($this->request->getPost('internal_school_id') ?? 0);
            if ($internalSchoolId > 0 && $db->tableExists('internal_schools')) {
                $schoolRow = $db->table('internal_schools')
                    ->where('id', $internalSchoolId)
                    ->where('mpz_unit_id', null)
                    ->get(1)
                    ->getRowArray();
                if ($schoolRow !== null) {
                    $db->table('internal_schools')->where('id', $internalSchoolId)->update([
                        'mpz_unit_id'  => $unitId,
                        'partnered_at' => gmdate('Y-m-d H:i:s'),
                        'partnered_by' => $actor['id'],
                    ]);
                }
            }

            $bankAdded = $this->saveOptionalBankAccount($unitId, $actor);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Gagal menyimpan data unit MPZ.');
            }
            $db->transCommit();

            $this->audit->log(
                'MPZ_UNIT_CREATE',
                'MPZ_UNIT',
                (string) $unitId,
                'SUCCESS',
                'Unit MPZ baru ditambahkan',
                ['code' => $code, 'category_id' => $categoryId, 'bank_added' => $bankAdded !== null],
                $actor
            );

            $targetUrl  = $fromModal ? '/mpz' : '/mpz/' . $unitId;
            $bankSuffix = $bankAdded !== null ? ' Rekening ' . $bankAdded['masked'] . ' tersimpan terenkripsi (menunggu verifikasi).' : '';

            return redirect()->to($targetUrl)->with('success', 'Unit MPZ berhasil ditambahkan.' . $bankSuffix);
        } catch (\Throwable $e) {
            $db->transRollback();
            $message = $e instanceof \InvalidArgumentException
                ? $e->getMessage()
                : 'Gagal menyimpan unit: ' . $e->getMessage();

            return $this->redirectBackWithSafeInput($message, $fromModal ? 'add-mpz-dialog' : null);
        }
    }

    public function show(int $id)
    {
        if (! $this->auth->canAccessUnit($id)) {
            return $this->forbiddenResponse('Anda tidak memiliki izin melihat unit MPZ ini.', 'MPZ_UNIT', (string) $id);
        }

        $db         = Database::connect();
        $hasChanTbl = $db->tableExists('channels');
        $chanSelect = $hasChanTbl ? ', ch.name AS channel_name, ch.code AS channel_code' : '';
        $unitQuery  = $db->table('mpz_units u')
            ->select("u.*, c.name AS category_name, c.code AS category_code, c.entity_group, r.name AS region_name, r.foundation_name AS region_foundation, r.relationship_type AS region_type{$chanSelect}")
            ->join('mpz_categories c', 'c.id = u.category_id')
            ->join('regions r', 'r.id = u.region_id', 'left');
        if ($hasChanTbl) {
            $unitQuery->join('channels ch', 'ch.id = u.channel_id', 'left');
        }
        $unit = $unitQuery
            ->where('u.id', $id)
            ->where('u.deleted_at', null)
            ->get()
            ->getRowArray();

        if ($unit === null) {
            return redirect()->to('/mpz')->with('error', 'Unit MPZ tidak ditemukan.');
        }

        $metadata = json_decode((string) ($unit['metadata_json'] ?? ''), true);
        if (! is_array($metadata)) {
            $metadata = [];
        }

        $regionHistory = $db->table('region_memberships rm')
            ->select('rm.*, r.name AS region_name, r.code AS region_code, r.relationship_type')
            ->join('regions r', 'r.id = rm.region_id')
            ->where('rm.unit_id', $id)
            ->orderBy('rm.valid_from', 'DESC')
            ->orderBy('rm.id', 'DESC')
            ->get()
            ->getResultArray();

        $groups = $db->table('mpz_group_members gm')
            ->select('gm.*, g.name AS group_name, g.code AS group_code, g.group_type, g.status AS group_status')
            ->join('mpz_groups g', 'g.id = gm.group_id')
            ->where('gm.unit_id', $id)
            ->orderBy('gm.valid_from', 'DESC')
            ->get()
            ->getResultArray();

        $bankAccounts = $db->table('mpz_bank_accounts b')
            ->select('b.id, b.unit_id, b.bank_name, b.account_number_last4, b.account_holder, b.is_primary, b.verification_status, b.verification_note, b.verified_at, b.is_active, b.created_by, b.created_at, cu.full_name AS creator_name, vu.full_name AS verifier_name')
            ->join('users cu', 'cu.id = b.created_by', 'left')
            ->join('users vu', 'vu.id = b.verified_by', 'left')
            ->where('b.unit_id', $id)
            ->orderBy('b.is_primary', 'DESC')
            ->orderBy('b.id', 'DESC')
            ->get()
            ->getResultArray();

        $assignments = $db->table('user_role_assignments ura')
            ->select('ura.*, u.full_name, u.email, u.username, u.phone AS user_phone, u.last_login_at, u.status AS user_status, r.name AS role_name, r.code AS role_code')
            ->join('users u', 'u.id = ura.user_id')
            ->join('roles r', 'r.id = ura.role_id')
            ->where('ura.scope_type', 'UNIT')
            ->where('ura.scope_unit_id', $id)
            ->where('u.deleted_at', null)
            ->orderBy('ura.revoked_at', 'ASC')
            ->orderBy('ura.created_at', 'DESC')
            ->get()
            ->getResultArray();

        $activePicCount = 0;
        foreach ($assignments as $a) {
            if (empty($a['revoked_at']) && ($a['user_status'] ?? '') === 'ACTIVE') {
                $activePicCount++;
            }
        }

        $audits = [];
        if ($this->auth->hasPermission('audit.read')) {
            $audits = $db->table('audit_events')
                ->where('entity_type', 'MPZ_UNIT')
                ->where('entity_id', (string) $id)
                ->orderBy('occurred_at', 'DESC')
                ->limit(10)
                ->get()
                ->getResultArray();
        }

        $requestedTab = (string) (session()->getFlashdata('active_mpz_tab') ?? '');
        if (! in_array($requestedTab, ['profil', 'pic', 'rekening', 'riwayat'], true)) {
            $requestedTab = 'profil';
        }

        return $this->renderView('mpz/show', [
            'pageTitle'      => $unit['name'],
            'activeMenu'     => 'mpz',
            'activeTab'      => $requestedTab,
            'unit'           => $unit,
            'metadata'       => $metadata,
            'regionHistory'  => $regionHistory,
            'groups'         => $groups,
            'bankAccounts'   => $bankAccounts,
            'assignments'    => $assignments,
            'activePicCount' => $activePicCount,
            'audits'         => $audits,
            'canManage'      => $this->auth->hasPermission('mpz.manage'),
            'canManagePic'   => $this->auth->hasAnyPermission(['mpz.manage', 'users.manage', 'mpz_users.manage']),
            'canManageUsers' => $this->auth->hasAnyPermission(['users.manage', 'mpz_users.manage']),
            'canAddBank'     => $this->auth->hasPermission('bank_accounts.manage'),
            'canVerifyBank'  => $this->auth->hasPermission('bank_accounts.verify'),
        ]);
    }

    public function edit(int $id)
    {
        if (! $this->auth->canAccessUnit($id, 'mpz.manage')) {
            return $this->forbiddenResponse('Anda tidak memiliki izin mengubah unit MPZ ini.', 'MPZ_UNIT', (string) $id);
        }

        $unit = (new MpzUnitModel())->find($id);
        if ($unit === null) {
            return redirect()->to('/mpz')->with('error', 'Unit MPZ tidak ditemukan.');
        }

        $categories = (new MpzCategoryModel())->orderBy('sort_order', 'ASC')->orderBy('name', 'ASC')->findAll();
        $db         = Database::connect();
        $today      = date('Y-m-d');
        $picRows    = $db->table('user_role_assignments ura')
            ->select('u.username')
            ->join('users u', 'u.id = ura.user_id')
            ->where('ura.scope_type', 'UNIT')
            ->where('ura.scope_unit_id', $id)
            ->where('ura.revoked_at', null)
            ->where('ura.valid_from <=', $today)
            ->groupStart()
                ->where('ura.valid_to', null)
                ->orWhere('ura.valid_to >=', $today)
            ->groupEnd()
            ->where('u.status', 'ACTIVE')
            ->where('u.deleted_at', null)
            ->orderBy('ura.id', 'ASC')
            ->get()
            ->getResultArray();

        $primaryBank = (new MpzBankAccountModel())
            ->select('bank_name, account_number_last4, verification_status')
            ->where('unit_id', $id)
            ->where('is_active', 1)
            ->orderBy('is_primary', 'DESC')
            ->orderBy('id', 'DESC')
            ->first();

        $regions  = (new RegionModel())->where('status', 'ACTIVE')->orderBy('name', 'ASC')->findAll();
        $channels = $db->tableExists('channels')
            ? $db->table('channels')->where('is_active', 1)->orderBy('parent_type', 'DESC')->orderBy('sort_order', 'ASC')->get()->getResultArray()
            : [];

        return $this->renderView('mpz/form', [
            'pageTitle'          => 'Edit ' . $unit['name'],
            'activeMenu'         => 'mpz',
            'mode'               => 'edit',
            'unit'               => $unit,
            'primaryBank'        => $primaryBank,
            'primaryPicUsername' => (string) ($picRows[0]['username'] ?? ''),
            'activePicCount'     => count($picRows),
            'categories'         => $categories,
            'regions'            => $regions,
            'channels'           => $channels,
            'categoryMeta'       => $this->buildCategoryFormMeta($categories),
            'provinces'          => mpz_indonesian_provinces(),
        ]);
    }

    public function update(int $id)
    {
        if (! $this->auth->canAccessUnit($id, 'mpz.manage')) {
            return $this->forbiddenResponse('Anda tidak memiliki izin mengubah unit MPZ ini.', 'MPZ_UNIT', (string) $id);
        }

        $unitModel = new MpzUnitModel();
        $unit      = $unitModel->find($id);
        if ($unit === null) {
            return redirect()->to('/mpz')->with('error', 'Unit MPZ tidak ditemukan.');
        }

        $post           = $this->request->getPost();
        $post           = is_array($post) ? $post : [];
        $hasPost           = static fn (string $key): bool => array_key_exists($key, $post);
        $locationSubmitted = ($post['location_submitted'] ?? '') === '1';
        $fromModal         = ($post['mpz_form_source'] ?? '') === 'index_edit_modal';
        $foundationName = $hasPost('foundation_name')
            ? $post['foundation_name']
            : (string) ($unit['foundation_name'] ?? '');
        if (! is_string($foundationName)) {
            return $this->redirectBackWithSafeInput('Nama yayasan harus berupa teks.', $fromModal ? 'edit-mpz-dialog' : null);
        }

        $categoryId = (int) ($post['category_id'] ?? 0);
        $category   = $categoryId > 0 ? (new MpzCategoryModel())->find($categoryId) : null;

        $leaderTitlePost = $hasPost('leader_title') ? trim((string) $post['leader_title']) : '';
        $leaderTitle     = $leaderTitlePost !== ''
            ? $leaderTitlePost
            : (string) ($unit['leader_title'] ?: ($category['default_leader_title'] ?? 'Pimpinan Lembaga'));

        $statusPost = $hasPost('partnership_status') ? strtoupper(trim((string) $post['partnership_status'])) : '';
        $status     = $statusPost !== '' ? $statusPost : (string) $unit['partnership_status'];

        $emailRaw = trim((string) ($hasPost('email') ? $post['email'] : ($unit['email'] ?? '')));
        if ($emailRaw !== '' && ! $this->isValidEmailList($emailRaw)) {
            return $this->redirectBackWithSafeInput('Format email tidak valid.', $fromModal ? 'edit-mpz-dialog' : null);
        }

        $affiliation = $this->resolveChannelAndAffiliation($unit, $category);
        if (! $affiliation['ok']) {
            return $this->redirectBackWithSafeInput((string) $affiliation['error'], $fromModal ? 'edit-mpz-dialog' : null);
        }

        $dataToValidate = [
            'name'               => trim((string) ($post['name'] ?? '')),
            'foundation_name'    => trim($foundationName),
            'category_id'        => $categoryId > 0 ? (string) $categoryId : '',
            'region_id'          => (string) ($hasPost('region_id') ? $post['region_id'] : (string) ($unit['region_id'] ?? '0')),
            'leader_title'       => $leaderTitle,
            'leader_name'        => trim((string) ($hasPost('leader_name') ? $post['leader_name'] : ($unit['leader_name'] ?? ''))),
            'pic_name'           => trim((string) ($hasPost('pic_name') ? $post['pic_name'] : ($unit['pic_name'] ?? ''))),
            'pic_title'          => trim((string) ($hasPost('pic_title') ? $post['pic_title'] : ($unit['pic_title'] ?? ''))),
            'phone'              => trim((string) ($hasPost('phone') ? $post['phone'] : ($unit['phone'] ?? ''))),
            'email'              => $emailRaw,
            'province'           => trim((string) ($hasPost('province') ? $post['province'] : ($locationSubmitted ? '' : ($unit['province'] ?? '')))),
            'city'               => trim((string) ($hasPost('city') ? $post['city'] : ($locationSubmitted ? '' : ($unit['city'] ?? '')))),
            'regency'            => trim((string) ($hasPost('regency') ? $post['regency'] : ($unit['regency'] ?? ''))),
            'district'           => trim((string) ($hasPost('district') ? $post['district'] : ($locationSubmitted ? '' : ($unit['district'] ?? '')))),
            'subdistrict'        => trim((string) ($hasPost('subdistrict') ? $post['subdistrict'] : ($locationSubmitted ? '' : ($unit['subdistrict'] ?? '')))),
            'postal_code'        => trim((string) ($hasPost('postal_code') ? $post['postal_code'] : ($unit['postal_code'] ?? ''))),
            'address'            => trim((string) ($hasPost('address') ? $post['address'] : ($unit['address'] ?? ''))),
            'sk_number'          => trim((string) ($hasPost('sk_number') ? $post['sk_number'] : ($unit['sk_number'] ?? ''))),
            'partnership_status' => $status,
        ];

        $rules = [
            'name'               => 'required|min_length[3]|max_length[180]',
            'foundation_name'    => 'permit_empty|max_length[160]',
            'category_id'        => 'required|is_natural_no_zero',
            'region_id'          => 'permit_empty|is_natural',
            'leader_title'       => 'required|max_length[80]',
            'leader_name'        => 'permit_empty|max_length[150]',
            'pic_name'           => 'permit_empty|max_length[150]',
            'pic_title'          => 'permit_empty|max_length[100]',
            'phone'              => 'permit_empty|max_length[40]|regex_match[/^' . mpz_phone_pattern() . '$/D]',
            'email'              => 'permit_empty|max_length[191]',
            'province'           => 'permit_empty|max_length[100]',
            'city'               => 'permit_empty|max_length[100]',
            'regency'            => 'permit_empty|max_length[100]',
            'district'           => 'permit_empty|max_length[100]',
            'subdistrict'        => 'permit_empty|max_length[100]',
            'postal_code'        => 'permit_empty|regex_match[/^\d{5}$/]',
            'address'            => 'required|min_length[3]|max_length[1000]',
            'sk_number'          => 'permit_empty|max_length[120]',
            'partnership_status' => 'required|in_list[DRAFT,ACTIVE,SUSPENDED,INACTIVE]',
        ];

        $messages = [
            'name' => [
                'required'   => 'Nama MPZ wajib diisi.',
                'min_length' => 'Nama MPZ minimal 3 karakter.',
                'max_length' => 'Nama MPZ maksimal 180 karakter.',
            ],
            'foundation_name' => [
                'is_not_unique' => 'Yayasan pengelola harus dipilih dari Master Yayasan.',
            ],
            'phone' => [
                'regex_match' => 'Nomor telepon hanya boleh berisi angka, spasi, +, -, titik, dan tanda kurung.',
            ],
            'postal_code' => [
                'regex_match' => 'Kodepos harus terdiri dari 5 digit angka.',
            ],
            'address' => [
                'required'   => 'Alamat wajib diisi.',
                'min_length' => 'Alamat minimal 3 karakter.',
                'max_length' => 'Alamat maksimal 1000 karakter.',
            ],
        ];

        if (! $this->validateData($dataToValidate, $rules, $messages)) {
            return $this->redirectBackWithSafeInput(implode(' ', $this->validator->getErrors()), $fromModal ? 'edit-mpz-dialog' : null);
        }

        if ($category === null) {
            return $this->redirectBackWithSafeInput('Kategori MPZ tidak ditemukan.', $fromModal ? 'edit-mpz-dialog' : null);
        }

        $newRegionId = $hasPost('region_id')
            ? (int) $post['region_id']
            : (int) ($unit['region_id'] ?? 0);
        $oldRegionId = (int) ($unit['region_id'] ?? 0);
        $changeNote  = trim((string) ($post['change_reason'] ?? ''));
        $actor       = $this->auth->currentUser();
        $hasMetaPost = $hasPost('meta_npsn') || $hasPost('meta_nomor_ahu') || $hasPost('meta_id_masjid') || $hasPost('meta_identitas_lain');

        $db = Database::connect();
        $db->transBegin();

        try {
            $channelId = $affiliation['channel_id'];
            $updatePayload = [
                'name'               => $dataToValidate['name'],
                'category_id'        => $categoryId,
                'channel_id'         => $channelId,
                'affiliation_type'   => $affiliation['affiliation_type'],
                'internal_type'      => $affiliation['internal_type'],
                'pic_name'           => $dataToValidate['pic_name'] !== '' ? $dataToValidate['pic_name'] : null,
                'phone'              => $dataToValidate['phone'] !== '' ? $dataToValidate['phone'] : null,
                'email'              => $emailRaw !== '' ? strtolower($emailRaw) : null,
                'province'           => $dataToValidate['province'] !== '' ? $dataToValidate['province'] : null,
                'city'               => $dataToValidate['city'] !== '' ? $dataToValidate['city'] : null,
                'district'           => $dataToValidate['district'] !== '' ? $dataToValidate['district'] : null,
                'subdistrict'        => $dataToValidate['subdistrict'] !== '' ? $dataToValidate['subdistrict'] : null,
                'postal_code'        => $dataToValidate['postal_code'] !== '' ? $dataToValidate['postal_code'] : null,
                'address'            => $dataToValidate['address'] !== '' ? $dataToValidate['address'] : null,
                'updated_by'         => $actor['id'],
            ];

            if ($hasPost('regency')) {
                $updatePayload['regency'] = $dataToValidate['regency'] !== '' ? $dataToValidate['regency'] : null;
            }

            if ($hasPost('foundation_name')) {
                $updatePayload['foundation_name'] = trim($foundationName) ?: null;
            }
            if ($hasPost('region_id')) {
                $updatePayload['region_id'] = $newRegionId > 0 ? $newRegionId : null;
            }
            if ($hasPost('leader_title')) {
                $updatePayload['leader_title'] = $leaderTitle;
            }
            if ($hasPost('leader_name')) {
                $updatePayload['leader_name'] = $dataToValidate['leader_name'] !== '' ? $dataToValidate['leader_name'] : null;
            }
            if ($hasPost('pic_title')) {
                $updatePayload['pic_title'] = $dataToValidate['pic_title'] !== '' ? $dataToValidate['pic_title'] : null;
            }
            if ($hasPost('partnership_status')) {
                $updatePayload['partnership_status'] = $status;
            }
            if ($hasPost('legacy_ref')) {
                $updatePayload['legacy_ref'] = trim((string) $post['legacy_ref']) ?: null;
            }
            if ($hasPost('is_kpw')) {
                $updatePayload['is_kpw'] = ! empty($post['is_kpw']) ? 1 : 0;
            }
            if ($hasPost('sk_number')) {
                $updatePayload['sk_number'] = $dataToValidate['sk_number'] !== '' ? $dataToValidate['sk_number'] : null;
            }
            if ($hasPost('sk_valid_until')) {
                $updatePayload['sk_valid_until'] = trim((string) $post['sk_valid_until']) ?: null;
            }
            if ($hasPost('active_from')) {
                $updatePayload['active_from'] = trim((string) $post['active_from']) ?: null;
            }
            if ($hasPost('active_to')) {
                $updatePayload['active_to'] = trim((string) $post['active_to']) ?: null;
            }
            if ($hasMetaPost) {
                $metadata                       = $this->collectMetadata();
                $updatePayload['metadata_json'] = ! empty($metadata) ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null;
            }
            if ($hasPost('notes')) {
                $updatePayload['notes'] = trim((string) $post['notes']) ?: null;
            }

            $unitModel->update($id, $updatePayload);

            if ($hasPost('region_id') && $newRegionId !== $oldRegionId) {
                $today   = date('Y-m-d');
                $rmModel = new RegionMembershipModel();
                $rmModel->where('unit_id', $id)->where('valid_to', null)->set(['valid_to' => $today])->update();
                if ($newRegionId > 0) {
                    $rmModel->insert([
                        'region_id'     => $newRegionId,
                        'unit_id'       => $id,
                        'valid_from'    => $today,
                        'change_reason' => $changeNote !== '' ? $changeNote : 'Perubahan wilayah melalui pembaruan profil unit.',
                        'created_by'    => $actor['id'],
                    ]);
                }
            }

            $bankAdded = $this->saveOptionalBankAccount($id, $actor);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Gagal memperbarui data unit MPZ.');
            }
            $db->transCommit();

            $this->audit->log(
                'MPZ_UNIT_UPDATE',
                'MPZ_UNIT',
                (string) $id,
                'SUCCESS',
                $changeNote !== '' ? $changeNote : 'Pembaruan profil unit MPZ',
                ['region_changed' => $newRegionId !== $oldRegionId, 'bank_added' => $bankAdded !== null],
                $actor
            );

            $targetUrl  = $fromModal ? '/mpz' : '/mpz/' . $id;
            $bankSuffix = $bankAdded !== null ? ' Rekening ' . $bankAdded['masked'] . ' tersimpan terenkripsi (menunggu verifikasi).' : '';
            $success    = 'Perubahan data unit MPZ telah disimpan.' . $bankSuffix;

            return redirect()->to($targetUrl)->with('success', $success);
        } catch (\Throwable $e) {
            $db->transRollback();
            $message = $e instanceof \InvalidArgumentException
                ? $e->getMessage()
                : 'Gagal memperbarui unit: ' . $e->getMessage();

            return $this->redirectBackWithSafeInput($message, $fromModal ? 'edit-mpz-dialog' : null);
        }
    }

    public function updateStatus(int $id)
    {
        if (! $this->auth->canAccessUnit($id, 'mpz.manage')) {
            return $this->forbiddenResponse('Anda tidak memiliki izin mengubah status unit MPZ ini.', 'MPZ_UNIT', (string) $id);
        }

        $status   = strtoupper(trim((string) $this->request->getPost('partnership_status')));
        $reason   = trim((string) $this->request->getPost('reason'));
        $returnTo = trim((string) ($this->request->getPost('return_to') ?? ''));
        if (! in_array($status, ['DRAFT', 'ACTIVE', 'SUSPENDED', 'INACTIVE'], true)) {
            return redirect()->back()->with('error', 'Status kemitraan tidak valid.');
        }
        if ($status === 'SUSPENDED' && $reason === '') {
            return redirect()->back()->with('error', 'Alasan perubahan status wajib diisi saat menangguhkan unit.');
        }

        $unitModel = new MpzUnitModel();
        $unit      = $unitModel->find($id);
        if ($unit === null) {
            return redirect()->to('/mpz')->with('error', 'Unit MPZ tidak ditemukan.');
        }

        $actor  = $this->auth->currentUser();
        $update = [
            'partnership_status' => $status,
            'updated_by'         => $actor['id'],
        ];
        if ($status === 'INACTIVE' && empty($unit['active_to'])) {
            $update['active_to'] = date('Y-m-d');
        } elseif ($status === 'ACTIVE') {
            $update['active_to'] = null;
        }

        $defaultNote = match ($status) {
            'INACTIVE' => 'Unit MPZ dinonaktifkan.',
            'ACTIVE'   => 'Unit MPZ diaktifkan kembali.',
            default    => 'Perubahan status kemitraan',
        };

        $unitModel->update($id, $update);
        $this->audit->log(
            'MPZ_UNIT_STATUS',
            'MPZ_UNIT',
            (string) $id,
            'SUCCESS',
            $reason !== '' ? $reason : $defaultNote,
            ['from' => $unit['partnership_status'], 'to' => $status],
            $actor
        );

        $label  = mpz_partnership_statuses()[$status]['label'] ?? $status;
        $target = '/mpz/' . $id;
        if ($returnTo !== '' && preg_match('#^/mpz(?:\?.*)?$#', $returnTo) === 1) {
            $target = $returnTo;
        }

        $flashMsg = match ($status) {
            'INACTIVE' => 'Unit MPZ ' . $unit['name'] . ' berhasil dinonaktifkan. Data dan akun PIC tetap tersimpan.',
            'ACTIVE'   => 'Unit MPZ ' . $unit['name'] . ' berhasil diaktifkan kembali.',
            default    => 'Status kemitraan diperbarui menjadi ' . $label . '.',
        };

        return redirect()->to($target)->with('success', $flashMsg);
    }

    public function delete(int $id)
    {
        if (! $this->auth->canAccessUnit($id, 'mpz.manage')) {
            return $this->forbiddenResponse('Anda tidak memiliki izin menghapus unit MPZ ini.', 'MPZ_UNIT', (string) $id);
        }

        $unitModel = new MpzUnitModel();
        $unit      = $unitModel->find($id);
        if ($unit === null) {
            return redirect()->to('/mpz')->with('error', 'Unit MPZ tidak ditemukan.');
        }

        $reason = trim((string) ($this->request->getPost('delete_reason') ?? ''));
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            return redirect()->back()->with('error', 'Alasan penghapusan MPZ wajib diisi (minimal 3 karakter).');
        }

        $actor = $this->auth->currentUser();
        $today = date('Y-m-d');
        $db    = Database::connect();
        $db->transBegin();

        try {
            $unitModel->update($id, [
                'partnership_status' => 'INACTIVE',
                'active_to'          => ! empty($unit['active_to']) ? $unit['active_to'] : $today,
                'updated_by'         => $actor['id'],
            ]);

            (new RegionMembershipModel())
                ->where('unit_id', $id)
                ->where('valid_to', null)
                ->set([
                    'valid_to'      => $today,
                    'change_reason' => 'Unit MPZ dihapus: ' . $reason,
                ])
                ->update();

            if ($db->tableExists('mpz_group_members')) {
                $db->table('mpz_group_members')
                    ->where('unit_id', $id)
                    ->where('valid_to', null)
                    ->update([
                        'valid_to'      => $today,
                        'change_reason' => 'Unit MPZ dihapus: ' . $reason,
                    ]);
            }

            $revoked = (new MpzPicAccessService($this->audit))->revokeAllForDeletedUnit($id, $reason, $actor);

            $unitModel->delete($id);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Gagal menghapus unit MPZ.');
            }
            $db->transCommit();

            $this->audit->log(
                'MPZ_UNIT_DELETE',
                'MPZ_UNIT',
                (string) $id,
                'SUCCESS',
                $reason,
                [
                    'code'                => $unit['code'],
                    'name'                => $unit['name'],
                    'revoked_assignments' => $revoked['revoked_assignments'],
                    'revoked_invitations' => $revoked['revoked_invitations'],
                ],
                $actor
            );

            $message = 'Unit MPZ ' . $unit['name'] . ' berhasil dihapus (diarsipkan).';
            if ($revoked['revoked_assignments'] > 0 || $revoked['revoked_invitations'] > 0) {
                $message .= ' ' . $revoked['revoked_assignments'] . ' akses PIC dan ' . $revoked['revoked_invitations'] . ' undangan aktif telah dicabut.';
            }

            return redirect()->to('/mpz')->with('success', $message);
        } catch (\Throwable $e) {
            $db->transRollback();

            return redirect()->back()->with('error', 'Gagal menghapus unit MPZ: ' . $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readListFilters(): array
    {
        $perPage = (int) ($this->request->getGet('per_page') ?? 25);
        if (! in_array($perPage, [25, 50, 100], true)) {
            $perPage = 25;
        }

        $affiliation = strtoupper(trim((string) ($this->request->getGet('affiliation') ?? '')));
        if (! in_array($affiliation, ['INTERNAL', 'INTERNAL_MITRA', 'INTERNAL_CABANG', 'EXTERNAL'], true)) {
            $affiliation = '';
        }

        $quick = strtolower(trim((string) ($this->request->getGet('quick') ?? '')));
        if (! in_array($quick, ['no_pic', 'no_bank', 'incomplete', 'inactive'], true)) {
            $quick = '';
        }

        $picStatus = strtolower(trim((string) ($this->request->getGet('pic_status') ?? '')));
        if (! in_array($picStatus, ['has_pic', 'no_pic'], true)) {
            $picStatus = '';
        }

        $bankStatus = strtolower(trim((string) ($this->request->getGet('bank_status') ?? '')));
        if (! in_array($bankStatus, ['verified', 'pending', 'none', 'rejected'], true)) {
            $bankStatus = '';
        }

        $sort = strtolower(trim((string) ($this->request->getGet('sort') ?? 'name')));
        if (! in_array($sort, ['name', 'category', 'affiliation', 'province', 'created_at'], true)) {
            $sort = 'name';
        }

        $dir = strtolower(trim((string) ($this->request->getGet('dir') ?? 'asc')));
        if (! in_array($dir, ['asc', 'desc'], true)) {
            $dir = 'asc';
        }

        return [
            'q'            => trim((string) $this->request->getGet('q')),
            'entity_group' => trim((string) $this->request->getGet('entity_group')),
            'category_id'  => (int) ($this->request->getGet('category_id') ?? 0),
            'unit_id'      => (int) ($this->request->getGet('unit_id') ?? 0),
            'region_id'    => (int) ($this->request->getGet('region_id') ?? 0),
            'channel_id'   => (int) ($this->request->getGet('channel_id') ?? 0),
            'affiliation'  => $affiliation,
            'quick'        => $quick,
            'pic_status'   => $picStatus,
            'bank_status'  => $bankStatus,
            'province'     => trim((string) $this->request->getGet('province')),
            'status'       => strtoupper(trim((string) $this->request->getGet('status'))),
            'is_kpw'       => (string) ($this->request->getGet('is_kpw') ?? ''),
            'sort'         => $sort,
            'dir'          => $dir,
            'per_page'     => $perPage,
        ];
    }

    /**
     * Reusable prefixed SQL predicates for operational quick tabs on /mpz (SQLite3 & MySQLi compatible).
     *
     * @return array<string, string>
     */
    private function buildQuickFilterExpressions(): array
    {
        $db         = Database::connect();
        $uraTable   = $db->prefixTable('user_role_assignments');
        $usersTable = $db->prefixTable('users');
        $bankTable  = $db->prefixTable('mpz_bank_accounts');
        $unitsTable = $db->prefixTable('mpz_units');
        $todaySql   = $db->escape(date('Y-m-d'));

        $hasActivePic   = "EXISTS (SELECT 1 FROM {$uraTable} ura INNER JOIN {$usersTable} u ON u.id = ura.user_id WHERE ura.scope_type = 'UNIT' AND ura.scope_unit_id = {$unitsTable}.id AND ura.revoked_at IS NULL AND ura.valid_from <= {$todaySql} AND (ura.valid_to IS NULL OR ura.valid_to >= {$todaySql}) AND u.status = 'ACTIVE' AND u.deleted_at IS NULL)";
        $hasBank        = "EXISTS (SELECT 1 FROM {$bankTable} b WHERE b.unit_id = {$unitsTable}.id AND b.is_active = 1 AND b.verification_status = 'VERIFIED')";
        $hasPendingBank = "EXISTS (SELECT 1 FROM {$bankTable} b WHERE b.unit_id = {$unitsTable}.id AND b.is_active = 1 AND b.verification_status = 'PENDING')";
        $hasAnyBank     = "EXISTS (SELECT 1 FROM {$bankTable} b WHERE b.unit_id = {$unitsTable}.id AND b.is_active = 1)";
        $hasRejected    = "EXISTS (SELECT 1 FROM {$bankTable} b WHERE b.unit_id = {$unitsTable}.id AND b.is_active = 1 AND b.verification_status = 'REJECTED')";

        return [
            'has_pic'        => $hasActivePic,
            'no_pic'         => "NOT {$hasActivePic}",
            'no_bank'        => "NOT {$hasBank}",
            'bank_verified'  => $hasBank,
            'bank_pending'   => $hasPendingBank,
            'bank_none'      => "NOT {$hasAnyBank}",
            'bank_rejected'  => "(NOT {$hasBank} AND {$hasRejected})",
            'incomplete'     => "({$unitsTable}.province IS NULL OR TRIM({$unitsTable}.province) = '' OR {$unitsTable}.city IS NULL OR TRIM({$unitsTable}.city) = '' OR {$unitsTable}.district IS NULL OR TRIM({$unitsTable}.district) = '' OR {$unitsTable}.subdistrict IS NULL OR TRIM({$unitsTable}.subdistrict) = '' OR {$unitsTable}.phone IS NULL OR TRIM({$unitsTable}.phone) = '' OR {$unitsTable}.email IS NULL OR TRIM({$unitsTable}.email) = '')",
            'inactive'       => "({$unitsTable}.partnership_status <> 'ACTIVE')",
        ];
    }

    /**
     * Computes counts for operational quick tabs respecting access scope and active filters except quick.
     *
     * @param array<string, mixed> $filters
     * @param list<int>|null       $allowed
     *
     * @return array{all: int, no_pic: int, no_bank: int, incomplete: int, inactive: int}
     */
    private function computeQuickCounts(array $filters, ?array $allowed): array
    {
        $db      = Database::connect();
        $exprs   = $this->buildQuickFilterExpressions();
        $builder = $db->table('mpz_units')
            ->select(
                "COUNT(*) AS total_all, "
                . "SUM(CASE WHEN {$exprs['no_pic']} THEN 1 ELSE 0 END) AS total_no_pic, "
                . "SUM(CASE WHEN {$exprs['no_bank']} THEN 1 ELSE 0 END) AS total_no_bank, "
                . "SUM(CASE WHEN {$exprs['incomplete']} THEN 1 ELSE 0 END) AS total_incomplete, "
                . "SUM(CASE WHEN {$exprs['inactive']} THEN 1 ELSE 0 END) AS total_inactive",
                false
            )
            ->join('mpz_categories', 'mpz_categories.id = mpz_units.category_id')
            ->where('mpz_units.deleted_at', null);

        if ($allowed !== null) {
            $builder->whereIn('mpz_units.id', $allowed ?: [0]);
        }

        $this->applyListFilterConditions($builder, $filters, true, false);
        $row = $builder->get()->getRowArray() ?: [];

        return [
            'all'        => (int) ($row['total_all'] ?? 0),
            'no_pic'     => (int) ($row['total_no_pic'] ?? 0),
            'no_bank'    => (int) ($row['total_no_bank'] ?? 0),
            'incomplete' => (int) ($row['total_incomplete'] ?? 0),
            'inactive'   => (int) ($row['total_inactive'] ?? 0),
        ];
    }

    /**
     * @param object               $target
     * @param array<string, mixed> $filters
     */
    private function applyListFilterConditions(object $target, array $filters, bool $includeAffiliation = true, bool $includeQuick = true): void
    {
        if ($filters['q'] !== '') {
            $q = (string) $filters['q'];
            $target->groupStart()
                ->like('mpz_units.code', $q)
                ->orLike('mpz_units.name', $q)
                ->orLike('mpz_units.foundation_name', $q)
                ->orLike('mpz_units.leader_name', $q)
                ->orLike('mpz_units.pic_name', $q)
                ->orLike('mpz_units.phone', $q)
                ->orLike('mpz_units.email', $q)
                ->orLike('mpz_units.province', $q)
                ->orLike('mpz_units.city', $q)
                ->orLike('mpz_units.regency', $q)
                ->orLike('mpz_units.district', $q)
                ->orLike('mpz_units.subdistrict', $q)
                ->orLike('mpz_units.postal_code', $q)
                ->orLike('mpz_units.address', $q)
                ->groupEnd();
        }
        if ($filters['entity_group'] !== '' && array_key_exists($filters['entity_group'], mpz_entity_groups())) {
            $target->where('mpz_categories.entity_group', $filters['entity_group']);
        }
        if ($filters['category_id'] > 0) {
            $target->where('mpz_units.category_id', $filters['category_id']);
        }
        if ($filters['unit_id'] > 0) {
            $target->where('mpz_units.id', $filters['unit_id']);
        }
        if ($filters['region_id'] > 0) {
            $target->where('mpz_units.region_id', $filters['region_id']);
        }
        if (($filters['channel_id'] ?? 0) > 0) {
            $target->where('mpz_units.channel_id', (int) $filters['channel_id']);
        }
        if ($includeAffiliation) {
            if ($filters['affiliation'] === 'INTERNAL') {
                $target->where('mpz_units.affiliation_type', 'INTERNAL');
            } elseif ($filters['affiliation'] === 'INTERNAL_MITRA') {
                $target->where('mpz_units.affiliation_type', 'INTERNAL')->where('mpz_units.internal_type', 'MITRA');
            } elseif ($filters['affiliation'] === 'INTERNAL_CABANG') {
                $target->where('mpz_units.affiliation_type', 'INTERNAL')->where('mpz_units.internal_type', 'CABANG');
            } elseif ($filters['affiliation'] === 'EXTERNAL') {
                $target->where('mpz_units.affiliation_type', 'EXTERNAL');
            }
        }
        if ($filters['province'] !== '') {
            $target->where('mpz_units.province', $filters['province']);
        }
        if ($filters['status'] !== '' && in_array($filters['status'], ['DRAFT', 'ACTIVE', 'SUSPENDED', 'INACTIVE'], true)) {
            $target->where('mpz_units.partnership_status', $filters['status']);
        }
        if ($filters['is_kpw'] === '1' || $filters['is_kpw'] === '0') {
            $target->where('mpz_units.is_kpw', (int) $filters['is_kpw']);
        }
        if (($filters['pic_status'] ?? '') !== '') {
            $exprs  = $this->buildQuickFilterExpressions();
            $picKey = (string) $filters['pic_status'];
            if (isset($exprs[$picKey])) {
                $target->where($exprs[$picKey], null, false);
            }
        }
        if (($filters['bank_status'] ?? '') !== '') {
            $exprs   = $this->buildQuickFilterExpressions();
            $bankKey = 'bank_' . (string) $filters['bank_status'];
            if (isset($exprs[$bankKey])) {
                $target->where($exprs[$bankKey], null, false);
            }
        }
        if ($includeQuick && ($filters['quick'] ?? '') !== '') {
            $quickExprs = $this->buildQuickFilterExpressions();
            $quickKey   = (string) $filters['quick'];
            if (isset($quickExprs[$quickKey])) {
                $target->where($quickExprs[$quickKey], null, false);
            }
        }
    }

    /**
     * @param array<string, mixed> $filters
     * @param list<int>|null       $allowed
     */
    private function buildFilteredUnitModel(array $filters, ?array $allowed): MpzUnitModel
    {
        $db         = Database::connect();
        $uraTable   = $db->prefixTable('user_role_assignments');
        $usersTable = $db->prefixTable('users');
        $bankTable  = $db->prefixTable('mpz_bank_accounts');
        $unitsTable = $db->prefixTable('mpz_units');
        $todaySql   = $db->escape(date('Y-m-d'));

        $unitModel = new MpzUnitModel();
        if ($allowed !== null) {
            $unitModel->whereIn('mpz_units.id', $allowed ?: [0]);
        }

        $hasChanTbl = $db->tableExists('channels');
        $chanSel    = $hasChanTbl ? ', channels.name AS channel_name' : '';
        $unitModel->select("mpz_units.*, mpz_categories.name AS category_name, mpz_categories.code AS category_code, mpz_categories.entity_group, regions.name AS region_name{$chanSel}")
            ->select("(SELECT COUNT(*) FROM {$uraTable} ura INNER JOIN {$usersTable} u ON u.id = ura.user_id WHERE ura.scope_type = 'UNIT' AND ura.scope_unit_id = {$unitsTable}.id AND ura.revoked_at IS NULL AND ura.valid_from <= {$todaySql} AND (ura.valid_to IS NULL OR ura.valid_to >= {$todaySql}) AND u.status = 'ACTIVE' AND u.deleted_at IS NULL) AS active_pic_count", false)
            ->select("(SELECT u.username FROM {$uraTable} ura INNER JOIN {$usersTable} u ON u.id = ura.user_id WHERE ura.scope_type = 'UNIT' AND ura.scope_unit_id = {$unitsTable}.id AND ura.revoked_at IS NULL AND ura.valid_from <= {$todaySql} AND (ura.valid_to IS NULL OR ura.valid_to >= {$todaySql}) AND u.status = 'ACTIVE' AND u.deleted_at IS NULL ORDER BY ura.id ASC LIMIT 1) AS primary_pic_username", false)
            ->select("(SELECT COUNT(*) FROM {$bankTable} b WHERE b.unit_id = {$unitsTable}.id AND b.is_active = 1 AND b.verification_status = 'VERIFIED') AS verified_bank_count", false)
            ->select("(SELECT b.bank_name FROM {$bankTable} b WHERE b.unit_id = {$unitsTable}.id AND b.is_active = 1 ORDER BY b.is_primary DESC, b.id DESC LIMIT 1) AS primary_bank_name", false)
            ->select("(SELECT b.account_number_last4 FROM {$bankTable} b WHERE b.unit_id = {$unitsTable}.id AND b.is_active = 1 ORDER BY b.is_primary DESC, b.id DESC LIMIT 1) AS primary_bank_last4", false)
            ->join('mpz_categories', 'mpz_categories.id = mpz_units.category_id')
            ->join('regions', 'regions.id = mpz_units.region_id', 'left');
        if ($hasChanTbl) {
            $unitModel->join('channels', 'channels.id = mpz_units.channel_id', 'left');
        }

        $this->applyListFilterConditions($unitModel, $filters, true, true);

        $sortMap = [
            'name'        => 'mpz_units.name',
            'category'    => 'mpz_categories.name',
            'affiliation' => 'mpz_units.affiliation_type',
            'province'    => 'mpz_units.province',
            'created_at'  => 'mpz_units.created_at',
        ];
        $dir = strtoupper($filters['dir'] === 'desc' ? 'DESC' : 'ASC');
        $unitModel->orderBy($sortMap[$filters['sort']] ?? 'mpz_units.name', $dir);
        if (($filters['sort'] ?? 'name') !== 'name') {
            $unitModel->orderBy('mpz_units.name', 'ASC');
        }

        return $unitModel;
    }

    /**
     * @param list<array<string, mixed>> $categories
     *
     * @return array{
     *     primary_ids: array<string, int>,
     *     school_categories: list<array<string, mixed>>,
     *     other_categories: list<array<string, mixed>>,
     *     by_id: array<int, array<string, mixed>>
     * }
     */
    private function buildCategoryFormMeta(array $categories): array
    {
        return mpz_build_category_form_meta($categories);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadUnpartneredSchools(): array
    {
        $db = Database::connect();
        if (! $db->tableExists('internal_schools')) {
            return [];
        }

        return $db->table('internal_schools')
            ->select('id, name, level, npsn, region_id, province, city, address, phone_primary, email, email_type')
            ->where('mpz_unit_id', null)
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Resolve channel_id authoritatively from Master Data Kanal, with legacy fallback
     * to affiliation_type/internal_type when channel_id is not posted.
     *
     * @param array<string, mixed>|null $existingUnit
     * @param array<string, mixed>|null $category
     *
     * @return array{ok: bool, error: ?string, channel_id: ?int, affiliation_type: string, internal_type: ?string}
     */
    private function resolveChannelAndAffiliation(?array $existingUnit, ?array $category = null): array
    {
        $post      = is_array($this->request->getPost()) ? $this->request->getPost() : [];
        $channelId = isset($post['channel_id']) ? (int) $post['channel_id'] : 0;
        $db        = Database::connect();

        if ($channelId > 0 && $db->tableExists('channels')) {
            $row = $db->table('channels')->where('id', $channelId)->get(1)->getRowArray();
            $keepInactiveExisting = $existingUnit !== null && (int) ($existingUnit['channel_id'] ?? 0) === $channelId;
            if ($row === null || (! $keepInactiveExisting && (int) ($row['is_active'] ?? 0) !== 1)) {
                return [
                    'ok'               => false,
                    'error'            => 'Kanal kemitraan yang dipilih tidak valid atau sudah nonaktif.',
                    'channel_id'       => null,
                    'affiliation_type' => '',
                    'internal_type'    => null,
                ];
            }

            $parentType = strtoupper(trim((string) ($row['parent_type'] ?? 'INTERNAL')));
            $subType    = strtoupper(trim((string) ($row['sub_type'] ?? '')));

            return [
                'ok'               => true,
                'error'            => null,
                'channel_id'       => (int) $row['id'],
                'affiliation_type' => $parentType === 'EXTERNAL' ? 'EXTERNAL' : 'INTERNAL',
                'internal_type'    => $parentType === 'EXTERNAL' ? null : ($subType !== '' ? $subType : null),
            ];
        }

        // Fallback when channel_id is omitted (legacy integrations/tests).
        $legacy = mpz_resolve_affiliation_input($post, $existingUnit, $category);
        if (! $legacy['ok']) {
            return [
                'ok'               => false,
                'error'            => $legacy['error'],
                'channel_id'       => null,
                'affiliation_type' => '',
                'internal_type'    => null,
            ];
        }

        $fallbackChannelId = $this->resolveChannelId(
            (int) ($existingUnit['channel_id'] ?? 0),
            $legacy['affiliation_type'],
            $legacy['internal_type']
        );

        return [
            'ok'               => true,
            'error'            => null,
            'channel_id'       => $fallbackChannelId,
            'affiliation_type' => $legacy['affiliation_type'],
            'internal_type'    => $legacy['internal_type'],
        ];
    }

    private function resolveChannelId(int $requestedId, string $affiliationType, ?string $internalType): ?int
    {
        $db = Database::connect();
        if (! $db->tableExists('channels')) {
            return null;
        }
        if ($requestedId > 0) {
            $row = $db->table('channels')->where('id', $requestedId)->get()->getRowArray();
            if ($row !== null) {
                return (int) $row['id'];
            }
        }
        $code = match (true) {
            strtoupper($affiliationType) === 'EXTERNAL' => 'EXTERNAL',
            strtoupper((string) $internalType) === 'CABANG' => 'INTERNAL_CABANG',
            default => 'INTERNAL_MITRA',
        };
        $row = $db->table('channels')->where('code', $code)->get()->getRowArray();

        return $row !== null ? (int) $row['id'] : null;
    }

    /**
     * Redirects back with sanitized old input, guaranteeing password fields are never flashed.
     */
    private function redirectBackWithSafeInput(string $error, ?string $reopenDialog = null)
    {
        $response = ($reopenDialog !== null ? redirect()->to('/mpz') : redirect()->back())
            ->with('_ci_old_input', ['get' => [], 'post' => $this->safeStoreOldInput()])
            ->with('error', $error);

        if ($reopenDialog !== null) {
            $response->with('reopen_dialog', $reopenDialog);
        }

        return $response;
    }

    private function isValidEmailList(string $raw): bool
    {
        $parts = preg_split('/[,;]+/', $raw) ?: [];
        $count = 0;
        foreach ($parts as $part) {
            $candidate = trim($part);
            if ($candidate === '') {
                continue;
            }
            if (filter_var($candidate, FILTER_VALIDATE_EMAIL) === false) {
                return false;
            }
            $count++;
        }

        return $count > 0;
    }

    /**
     * Strips sensitive password fields before flashing form inputs on validation failure.
     *
     * @return array<string, mixed>
     */
    private function safeStoreOldInput(): array
    {
        $post = $this->request->getPost();
        if (! is_array($post)) {
            return [];
        }

        unset($post['pic_password'], $post['pic_password_confirmation'], $post['account_number'], $post[csrf_token()]);

        return $post;
    }

    /**
     * Saves an optional encrypted primary bank account submitted alongside the MPZ form.
     *
     * @param array<string, mixed> $actor
     *
     * @return array{bank_account_id: int, bank_name: string, last4: string, masked: string}|null
     */
    private function saveOptionalBankAccount(int $unitId, array $actor): ?array
    {
        $bankName      = trim((string) ($this->request->getPost('bank_name') ?? ''));
        $accountNumber = trim((string) ($this->request->getPost('account_number') ?? ''));
        $accountHolder = trim((string) ($this->request->getPost('account_holder') ?? ''));

        if ($bankName === '' && $accountNumber === '' && $accountHolder === '') {
            return null;
        }

        if (mb_strlen($bankName) < 2 || mb_strlen($bankName) > 100) {
            throw new \InvalidArgumentException('Nama Bank wajib diisi (2–100 karakter) jika ingin mencatat rekening.');
        }
        if ($accountNumber === '') {
            throw new \InvalidArgumentException('Nomer Rekening wajib diisi (6–30 digit angka) jika ingin mencatat rekening.');
        }
        if (mb_strlen($accountHolder) < 2 || mb_strlen($accountHolder) > 150) {
            throw new \InvalidArgumentException('Nama Pemilik Rekening wajib diisi (2–150 karakter) jika ingin mencatat rekening.');
        }

        $crypto = (new BankAccountCrypto())->encrypt($accountNumber);
        $model  = new MpzBankAccountModel();
        $model->where('unit_id', $unitId)->set(['is_primary' => 0])->update();

        $nowUtc    = gmdate('Y-m-d H:i:s');
        $accountId = (int) $model->insert([
            'unit_id'              => $unitId,
            'bank_name'            => $bankName,
            'account_number_enc'   => $crypto['encrypted'],
            'account_number_last4' => $crypto['last4'],
            'account_holder'       => $accountHolder,
            'is_primary'           => 1,
            'verification_status'  => 'VERIFIED',
            'is_active'            => 1,
            'created_by'           => $actor['id'],
            'verified_by'          => $actor['id'],
            'verified_at'          => $nowUtc,
        ], true);

        if ($accountId <= 0) {
            throw new \RuntimeException('Gagal menyimpan rekening pengembalian.');
        }

        $this->audit->log(
            'BANK_ACCOUNT_CREATE',
            'MPZ_UNIT',
            (string) $unitId,
            'SUCCESS',
            'Penambahan rekening pengembalian melalui form Data MPZ',
            ['bank_account_id' => $accountId, 'bank_name' => $bankName, 'last4' => $crypto['last4']],
            $actor
        );

        return [
            'bank_account_id' => $accountId,
            'bank_name'       => $bankName,
            'last4'           => $crypto['last4'],
            'masked'          => $crypto['masked'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function collectMetadata(): array
    {
        $fields = [
            'npsn'           => trim((string) $this->request->getPost('meta_npsn')),
            'nomor_ahu'      => trim((string) $this->request->getPost('meta_nomor_ahu')),
            'id_masjid'      => trim((string) $this->request->getPost('meta_id_masjid')),
            'identitas_lain' => trim((string) $this->request->getPost('meta_identitas_lain')),
        ];

        return array_filter($fields, static fn (string $v): bool => $v !== '');
    }
}
