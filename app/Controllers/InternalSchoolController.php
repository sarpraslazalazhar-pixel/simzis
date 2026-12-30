<?php

namespace App\Controllers;

use App\Models\InternalSchoolModel;
use App\Models\MpzCategoryModel;
use App\Models\MpzUnitModel;
use App\Models\RegionModel;
use Config\Database;

class InternalSchoolController extends BaseController
{
    public function index(): string
    {
        $db        = Database::connect();
        $q         = trim((string) ($this->request->getGet('q') ?? ''));
        $level     = strtoupper(trim((string) ($this->request->getGet('level') ?? '')));
        $group     = trim((string) ($this->request->getGet('source_group') ?? ''));
        $province  = trim((string) ($this->request->getGet('province') ?? ''));
        $regionId  = (int) ($this->request->getGet('region_id') ?? 0);
        $status    = strtoupper(trim((string) ($this->request->getGet('partner_status') ?? '')));
        $perPage   = (int) ($this->request->getGet('per_page') ?? 25);

        if (! in_array($level, ['TK', 'SD', 'SMP', 'SMA'], true)) {
            $level = '';
        }
        if (! in_array($group, ['YPI Al Azhar', 'Indikasi mitra', 'Perlu konfirmasi'], true)) {
            $group = '';
        }
        if (! in_array($status, ['BELUM_MITRA', 'MITRA', 'MITRA_NONAKTIF'], true)) {
            $status = '';
        }
        if (! in_array($perPage, [25, 50, 100], true)) {
            $perPage = 25;
        }

        $hasRegionCol = $db->fieldExists('region_id', 'internal_schools');
        $regionSelect = $hasRegionCol ? ', rg.name AS region_name' : '';
        $model = new InternalSchoolModel();
        $model->select("internal_schools.*, mu.name AS mpz_unit_name, mu.code AS mpz_unit_code, mu.partnership_status AS mpz_status, mu.deleted_at AS mpz_deleted_at{$regionSelect}")
            ->join('mpz_units mu', 'mu.id = internal_schools.mpz_unit_id', 'left');
        if ($hasRegionCol) {
            $model->join('regions rg', 'rg.id = internal_schools.region_id', 'left');
        }

        if ($level !== '') {
            $model->where('internal_schools.level', $level);
        }
        if ($group !== '') {
            $model->where('internal_schools.source_group', $group);
        }
        if ($province !== '') {
            $model->where('internal_schools.province', $province);
        }
        if ($hasRegionCol && $regionId > 0) {
            $model->where('internal_schools.region_id', $regionId);
        }
        if ($status === 'BELUM_MITRA') {
            $model->groupStart()
                ->where('internal_schools.mpz_unit_id', null)
                ->orWhere('mu.deleted_at IS NOT NULL', null, false)
            ->groupEnd();
        } elseif ($status === 'MITRA') {
            $model->where('internal_schools.mpz_unit_id IS NOT NULL', null, false)
                ->where('mu.deleted_at', null)
                ->where('mu.partnership_status', 'ACTIVE');
        } elseif ($status === 'MITRA_NONAKTIF') {
            $model->where('internal_schools.mpz_unit_id IS NOT NULL', null, false)
                ->where('mu.deleted_at', null)
                ->where('mu.partnership_status !=', 'ACTIVE');
        }
        if ($q !== '') {
            $model->groupStart()
                ->like('internal_schools.name', $q)
                ->orLike('internal_schools.npsn', $q)
                ->orLike('internal_schools.city', $q)
                ->orLike('internal_schools.province', $q)
                ->orLike('internal_schools.email', $q)
                ->orLike('internal_schools.address', $q)
            ->groupEnd();
        }

        $model->orderBy('internal_schools.source_group', 'DESC')
            ->orderBy('internal_schools.level', 'ASC')
            ->orderBy('internal_schools.name', 'ASC');

        $schools = $model->paginate($perPage);
        $pager   = $model->pager;

        // Build lookup map of existing active MPZ units for duplicate detection on Belum Mitra rows.
        $existingUnits = $db->table('mpz_units')
            ->select('id, code, name, legacy_ref, metadata_json, partnership_status')
            ->where('deleted_at', null)
            ->get()
            ->getResultArray();

        $unitsByName = [];
        $unitsByNpsn = [];
        foreach ($existingUnits as $eu) {
            $normName = $this->normalizeName((string) $eu['name']);
            if ($normName !== '') {
                $unitsByName[$normName] = $eu;
            }
            if (! empty($eu['metadata_json'])) {
                $meta = json_decode((string) $eu['metadata_json'], true);
                if (is_array($meta) && ! empty($meta['npsn'])) {
                    $unitsByNpsn[trim((string) $meta['npsn'])] = $eu;
                }
            }
            if (! empty($eu['legacy_ref'])) {
                $unitsByNpsn[trim((string) $eu['legacy_ref'])] = $eu;
            }
        }

        foreach ($schools as &$sc) {
            $isLinkedActive = ! empty($sc['mpz_unit_id']) && empty($sc['mpz_deleted_at']);
            $sc['partner_state'] = match (true) {
                ! $isLinkedActive                                          => 'BELUM_MITRA',
                strtoupper((string) ($sc['mpz_status'] ?? '')) === 'ACTIVE' => 'MITRA',
                default                                                     => 'MITRA_NONAKTIF',
            };
            $sc['duplicate_unit'] = null;
            if ($sc['partner_state'] === 'BELUM_MITRA') {
                $npsnKey = trim((string) ($sc['npsn'] ?? ''));
                $nameKey = $this->normalizeName((string) $sc['name']);
                if ($npsnKey !== '' && isset($unitsByNpsn[$npsnKey])) {
                    $sc['duplicate_unit'] = [
                        'id'   => (int) $unitsByNpsn[$npsnKey]['id'],
                        'name' => (string) $unitsByNpsn[$npsnKey]['name'],
                        'code' => (string) $unitsByNpsn[$npsnKey]['code'],
                    ];
                } elseif ($nameKey !== '' && isset($unitsByName[$nameKey])) {
                    $sc['duplicate_unit'] = [
                        'id'   => (int) $unitsByName[$nameKey]['id'],
                        'name' => (string) $unitsByName[$nameKey]['name'],
                        'code' => (string) $unitsByName[$nameKey]['code'],
                    ];
                }
            }
        }
        unset($sc);

        // Summary KPI counts
        $summaryRows = $db->table('internal_schools s')
            ->select('s.source_group, s.mpz_unit_id, mu.partnership_status AS mpz_status, mu.deleted_at AS mpz_deleted_at')
            ->join('mpz_units mu', 'mu.id = s.mpz_unit_id', 'left')
            ->get()
            ->getResultArray();

        $summary = [
            'total'       => count($summaryRows),
            'ypi'         => 0,
            'indikasi'    => 0,
            'konfirmasi'  => 0,
            'mitra'       => 0,
            'belum_mitra' => 0,
        ];
        foreach ($summaryRows as $sr) {
            match ($sr['source_group'] ?? '') {
                'YPI Al Azhar'     => $summary['ypi']++,
                'Perlu konfirmasi' => $summary['konfirmasi']++,
                default            => $summary['indikasi']++,
            };
            if (! empty($sr['mpz_unit_id']) && empty($sr['mpz_deleted_at'])) {
                $summary['mitra']++;
            } else {
                $summary['belum_mitra']++;
            }
        }

        $provinceRows = $db->table('internal_schools')
            ->select('province')
            ->distinct()
            ->where('province !=', '')
            ->orderBy('province', 'ASC')
            ->get()
            ->getResultArray();
        $provinces = array_values(array_column($provinceRows, 'province'));

        $regions  = (new RegionModel())->where('status', 'ACTIVE')->orderBy('name', 'ASC')->findAll();
        $channels = $db->tableExists('channels')
            ? $db->table('channels')->where('is_active', 1)->orderBy('parent_type', 'DESC')->orderBy('sort_order', 'ASC')->get()->getResultArray()
            : [];

        return $this->renderView('schools/index', [
            'pageTitle'  => 'Sekolah Al Azhar',
            'activeMenu' => 'sekolah',
            'schools'    => $schools,
            'pager'      => $pager,
            'summary'    => $summary,
            'provinces'  => $provinces,
            'regions'    => $regions,
            'channels'   => $channels,
            'canManage'  => $this->auth->hasPermission('schools.manage'),
            'filters'    => [
                'q'              => $q,
                'level'          => $level,
                'source_group'   => $group,
                'province'       => $province,
                'region_id'      => $regionId,
                'partner_status' => $status,
                'per_page'       => $perPage,
            ],
        ]);
    }

    public function store()
    {
        $data = [
            'name'          => trim((string) ($this->request->getPost('name') ?? '')),
            'level'         => strtoupper(trim((string) ($this->request->getPost('level') ?? 'SD'))),
            'npsn'          => trim((string) ($this->request->getPost('npsn') ?? '')),
            'source_group'  => trim((string) ($this->request->getPost('source_group') ?? 'YPI Al Azhar')),
            'province'      => trim((string) ($this->request->getPost('province') ?? '')),
            'city'          => trim((string) ($this->request->getPost('city') ?? '')),
            'region_id'     => (int) ($this->request->getPost('region_id') ?? 0),
            'address'       => trim((string) ($this->request->getPost('address') ?? '')),
            'phone_primary' => trim((string) ($this->request->getPost('phone_primary') ?? '')),
            'email'         => strtolower(trim((string) ($this->request->getPost('email') ?? ''))),
            'notes'         => trim((string) ($this->request->getPost('notes') ?? '')),
        ];

        $validation = \Config\Services::validation();
        $validation->setRules([
            'name'          => 'required|min_length[3]|max_length[200]',
            'level'         => 'required|in_list[TK,SD,SMP,SMA]',
            'npsn'          => 'permit_empty|max_length[20]',
            'source_group'  => 'required|in_list[YPI Al Azhar,Indikasi mitra,Perlu konfirmasi]',
            'province'      => 'required|max_length[100]',
            'city'          => 'required|max_length[100]',
            'phone_primary' => 'permit_empty|max_length[40]',
            'email'         => 'permit_empty|valid_email|max_length[191]',
        ]);
        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        $payload = [
            'name'          => $data['name'],
            'level'         => $data['level'],
            'npsn'          => $data['npsn'] !== '' ? $data['npsn'] : null,
            'source_group'  => $data['source_group'],
            'province'      => $data['province'],
            'city'          => $data['city'],
            'address'       => $data['address'] !== '' ? $data['address'] : null,
            'phone_primary' => $data['phone_primary'] !== '' ? $data['phone_primary'] : null,
            'email'         => $data['email'] !== '' ? $data['email'] : null,
            'email_type'    => $data['email'] !== '' ? 'Sekolah' : null,
            'notes'         => $data['notes'] !== '' ? $data['notes'] : null,
        ];
        if (Database::connect()->fieldExists('region_id', 'internal_schools')) {
            $payload['region_id'] = $data['region_id'] > 0 ? $data['region_id'] : null;
        }

        $id = (new InternalSchoolModel())->insert($payload, true);
        $this->audit->log('INTERNAL_SCHOOL_CREATE', 'INTERNAL_SCHOOL', (string) $id, 'SUCCESS', 'Data sekolah baru ditambahkan', [
            'name'      => $data['name'],
            'level'     => $data['level'],
            'region_id' => $data['region_id'] > 0 ? $data['region_id'] : null,
        ], $this->auth->currentUser());

        return redirect()->to('/sekolah-al-azhar')->with('success', 'Sekolah "' . $data['name'] . '" berhasil ditambahkan.');
    }

    public function update(int $schoolId)
    {
        $model  = new InternalSchoolModel();
        $school = $model->find($schoolId);
        if ($school === null) {
            return redirect()->to('/sekolah-al-azhar')->with('error', 'Data sekolah tidak ditemukan.');
        }

        $data = [
            'name'          => trim((string) ($this->request->getPost('name') ?? '')),
            'level'         => strtoupper(trim((string) ($this->request->getPost('level') ?? $school['level']))),
            'npsn'          => trim((string) ($this->request->getPost('npsn') ?? '')),
            'source_group'  => trim((string) ($this->request->getPost('source_group') ?? $school['source_group'])),
            'province'      => trim((string) ($this->request->getPost('province') ?? '')),
            'city'          => trim((string) ($this->request->getPost('city') ?? '')),
            'region_id'     => (int) ($this->request->getPost('region_id') ?? 0),
            'address'       => trim((string) ($this->request->getPost('address') ?? '')),
            'phone_primary' => trim((string) ($this->request->getPost('phone_primary') ?? '')),
            'email'         => strtolower(trim((string) ($this->request->getPost('email') ?? ''))),
            'notes'         => trim((string) ($this->request->getPost('notes') ?? '')),
        ];

        $validation = \Config\Services::validation();
        $validation->setRules([
            'name'          => 'required|min_length[3]|max_length[200]',
            'level'         => 'required|in_list[TK,SD,SMP,SMA]',
            'npsn'          => 'permit_empty|max_length[20]',
            'source_group'  => 'required|in_list[YPI Al Azhar,Indikasi mitra,Perlu konfirmasi]',
            'province'      => 'required|max_length[100]',
            'city'          => 'required|max_length[100]',
            'phone_primary' => 'permit_empty|max_length[40]',
            'email'         => 'permit_empty|valid_email|max_length[191]',
        ]);
        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        $payload = [
            'name'          => $data['name'],
            'level'         => $data['level'],
            'npsn'          => $data['npsn'] !== '' ? $data['npsn'] : null,
            'source_group'  => $data['source_group'],
            'province'      => $data['province'],
            'city'          => $data['city'],
            'address'       => $data['address'] !== '' ? $data['address'] : null,
            'phone_primary' => $data['phone_primary'] !== '' ? $data['phone_primary'] : null,
            'email'         => $data['email'] !== '' ? $data['email'] : null,
            'notes'         => $data['notes'] !== '' ? $data['notes'] : null,
        ];
        if (Database::connect()->fieldExists('region_id', 'internal_schools')) {
            $payload['region_id'] = $data['region_id'] > 0 ? $data['region_id'] : null;
        }

        $model->update($schoolId, $payload);
        $this->audit->log('INTERNAL_SCHOOL_UPDATE', 'INTERNAL_SCHOOL', (string) $schoolId, 'SUCCESS', 'Data sekolah diperbarui', [
            'name'      => $data['name'],
            'region_id' => $data['region_id'] > 0 ? $data['region_id'] : null,
        ], $this->auth->currentUser());

        return redirect()->to('/sekolah-al-azhar')->with('success', 'Data sekolah "' . $data['name'] . '" berhasil diperbarui.');
    }

    public function delete(int $schoolId)
    {
        $model  = new InternalSchoolModel();
        $school = $model->find($schoolId);
        if ($school === null) {
            return redirect()->to('/sekolah-al-azhar')->with('error', 'Data sekolah tidak ditemukan.');
        }
        if (! empty($school['mpz_unit_id'])) {
            return redirect()->to('/sekolah-al-azhar')->with('error', 'Sekolah masih tertaut ke unit MPZ. Lepas tautan terlebih dahulu sebelum menghapus.');
        }

        $model->delete($schoolId);
        $this->audit->log('INTERNAL_SCHOOL_DELETE', 'INTERNAL_SCHOOL', (string) $schoolId, 'SUCCESS', 'Data sekolah dihapus', [
            'name' => $school['name'],
        ], $this->auth->currentUser());

        return redirect()->to('/sekolah-al-azhar')->with('success', 'Data sekolah "' . $school['name'] . '" berhasil dihapus.');
    }

    public function partner(int $schoolId)
    {
        $schoolModel = new InternalSchoolModel();
        $school      = $schoolModel->find($schoolId);
        if ($school === null) {
            return redirect()->to('/sekolah-al-azhar')->with('error', 'Data sekolah tidak ditemukan.');
        }

        $actor = $this->auth->currentUser();
        $mode  = strtolower(trim((string) ($this->request->getPost('partner_mode') ?? 'create')));

        if (! empty($school['mpz_unit_id'])) {
            $existingLinked = (new MpzUnitModel())->find((int) $school['mpz_unit_id']);
            if ($existingLinked !== null) {
                return redirect()->to('/sekolah-al-azhar')
                    ->with('info', $school['name'] . ' sudah tertaut ke unit MPZ ' . $existingLinked['name'] . '.');
            }
        }

        if ($mode === 'link') {
            $linkUnitId = (int) ($this->request->getPost('link_unit_id') ?? 0);
            $unit       = $linkUnitId > 0 ? (new MpzUnitModel())->find($linkUnitId) : null;
            if ($unit === null) {
                return redirect()->to('/sekolah-al-azhar')->with('error', 'Unit MPZ tujuan tautan tidak ditemukan.');
            }

            $schoolModel->update($schoolId, [
                'mpz_unit_id'  => $linkUnitId,
                'partnered_at' => gmdate('Y-m-d H:i:s'),
                'partnered_by' => (int) ($actor['id'] ?? 0) ?: null,
            ]);

            $this->audit->log(
                'INTERNAL_SCHOOL_PARTNER',
                'INTERNAL_SCHOOL',
                (string) $schoolId,
                'SUCCESS',
                'Menautkan sekolah Al Azhar ke unit MPZ yang sudah ada',
                ['mode' => 'link', 'mpz_unit_id' => $linkUnitId, 'school_name' => $school['name']],
                $actor
            );

            return redirect()->to('/sekolah-al-azhar')
                ->with('success', $school['name'] . ' berhasil ditautkan ke unit MPZ ' . $unit['name'] . '.');
        }

        $aff = $this->parseAffiliationInput();
        if (! $aff['ok']) {
            return redirect()->to('/sekolah-al-azhar')->with('error', (string) $aff['error']);
        }
        $overrideRegionId = (int) ($this->request->getPost('region_id') ?? 0);

        try {
            $unitId = $this->createUnitFromSchool(
                $school,
                $aff['affiliation_type'],
                $aff['internal_type'],
                $actor,
                $aff['channel_id'],
                $overrideRegionId > 0 ? $overrideRegionId : null
            );
        } catch (\Throwable $e) {
            return redirect()->to('/sekolah-al-azhar')->with('error', $e->getMessage());
        }

        return redirect()->to('/sekolah-al-azhar')
            ->with('success', $school['name'] . ' berhasil dijadikan Mitra MPZ. Akun login dapat dibuat dari Manajemen Pengguna (unit #' . $unitId . ').');
    }

    public function partnerBulk()
    {
        $rawIds = $this->request->getPost('school_ids');
        $ids    = [];
        if (is_array($rawIds)) {
            foreach ($rawIds as $v) {
                $id = (int) $v;
                if ($id > 0 && ! in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
        }
        if ($ids === []) {
            return redirect()->to('/sekolah-al-azhar')->with('error', 'Pilih minimal 1 sekolah terlebih dahulu.');
        }

        $aff = $this->parseAffiliationInput();
        if (! $aff['ok']) {
            return redirect()->to('/sekolah-al-azhar')->with('error', (string) $aff['error']);
        }

        $actor       = $this->auth->currentUser();
        $schoolModel = new InternalSchoolModel();
        $schools     = $schoolModel->whereIn('id', $ids)->findAll();
        $unitModel   = new MpzUnitModel();

        $existingUnits = $unitModel->select('id, name, legacy_ref, metadata_json')->findAll();
        $existingNames = [];
        $existingNpsns = [];
        foreach ($existingUnits as $eu) {
            $nn = $this->normalizeName((string) $eu['name']);
            if ($nn !== '') {
                $existingNames[$nn] = true;
            }
            if (! empty($eu['metadata_json'])) {
                $meta = json_decode((string) $eu['metadata_json'], true);
                if (is_array($meta) && ! empty($meta['npsn'])) {
                    $existingNpsns[trim((string) $meta['npsn'])] = true;
                }
            }
            if (! empty($eu['legacy_ref'])) {
                $existingNpsns[trim((string) $eu['legacy_ref'])] = true;
            }
        }

        $createdCount = 0;
        $skippedNames = [];

        foreach ($schools as $school) {
            if (! empty($school['mpz_unit_id'])) {
                $linked = $unitModel->find((int) $school['mpz_unit_id']);
                if ($linked !== null) {
                    $skippedNames[] = $school['name'] . ' (sudah mitra)';
                    continue;
                }
            }

            $npsnKey = trim((string) ($school['npsn'] ?? ''));
            $nameKey = $this->normalizeName((string) $school['name']);
            if (($npsnKey !== '' && isset($existingNpsns[$npsnKey])) || ($nameKey !== '' && isset($existingNames[$nameKey]))) {
                $skippedNames[] = $school['name'] . ' (duplikat MPZ)';
                continue;
            }

            try {
                $this->createUnitFromSchool($school, $aff['affiliation_type'], $aff['internal_type'], $actor, $aff['channel_id'], null);
                $createdCount++;
                if ($nameKey !== '') {
                    $existingNames[$nameKey] = true;
                }
                if ($npsnKey !== '') {
                    $existingNpsns[$npsnKey] = true;
                }
            } catch (\Throwable $e) {
                $skippedNames[] = $school['name'] . ' (gagal)';
            }
        }

        $msg = $createdCount . ' sekolah berhasil dijadikan Mitra MPZ.';
        if ($skippedNames !== []) {
            $preview = implode(', ', array_slice($skippedNames, 0, 5));
            if (count($skippedNames) > 5) {
                $preview .= ', dan ' . (count($skippedNames) - 5) . ' lainnya';
            }
            $msg .= ' Dilewati (' . count($skippedNames) . '): ' . $preview . '.';
        }

        $flashType = $createdCount > 0 ? 'success' : 'error';

        return redirect()->to('/sekolah-al-azhar')->with($flashType, $msg);
    }

    public function unlink(int $schoolId)
    {
        $schoolModel = new InternalSchoolModel();
        $school      = $schoolModel->find($schoolId);
        if ($school === null) {
            return redirect()->to('/sekolah-al-azhar')->with('error', 'Data sekolah tidak ditemukan.');
        }

        $oldUnitId = (int) ($school['mpz_unit_id'] ?? 0);
        if ($oldUnitId <= 0) {
            return redirect()->to('/sekolah-al-azhar')->with('info', $school['name'] . ' memang belum tertaut ke unit MPZ.');
        }

        $actor = $this->auth->currentUser();
        $schoolModel->update($schoolId, [
            'mpz_unit_id'  => null,
            'partnered_at' => null,
            'partnered_by' => null,
        ]);

        $this->audit->log(
            'INTERNAL_SCHOOL_UNLINK',
            'INTERNAL_SCHOOL',
            (string) $schoolId,
            'SUCCESS',
            'Melepas tautan sekolah dari unit MPZ (unit MPZ tidak dihapus)',
            ['previous_mpz_unit_id' => $oldUnitId, 'school_name' => $school['name']],
            $actor
        );

        return redirect()->to('/sekolah-al-azhar')
            ->with('success', 'Tautan ' . $school['name'] . ' dilepas. Data unit MPZ tetap utuh di Database MPZ.');
    }

    /**
     * @param array<string, mixed>      $school
     * @param array<string, mixed>|null $actor
     */
    private function createUnitFromSchool(array $school, string $affiliationType, ?string $internalType, ?array $actor, ?int $channelId = null, ?int $overrideRegionId = null): int
    {
        $db        = Database::connect();
        $unitModel = new MpzUnitModel();

        $catModel = new MpzCategoryModel();
        $category = $catModel->where('code', 'SEKOLAH')->where('is_active', 1)->first()
            ?? $catModel->where('entity_group', 'PENDIDIKAN_AL_AZHAR')->where('is_active', 1)->first();

        if ($category === null) {
            throw new \RuntimeException('Kategori sekolah belum tersedia di Master Kategori MPZ.');
        }

        $foundationName = (($school['source_group'] ?? '') === 'YPI Al Azhar') ? 'YPI Al Azhar' : null;

        // Prefer explicit override from partner dialog, then school's region_id, then unique active region by province.
        $regionId = ($overrideRegionId !== null && $overrideRegionId > 0)
            ? $overrideRegionId
            : (! empty($school['region_id']) ? (int) $school['region_id'] : null);
        $prov     = trim((string) ($school['province'] ?? ''));
        if ($regionId === null && $prov !== '') {
            $matchingRegions = (new RegionModel())
                ->where('status', 'ACTIVE')
                ->where('province', $prov)
                ->findAll();
            if (count($matchingRegions) === 1) {
                $regionId = (int) $matchingRegions[0]['id'];
            }
        }

        // Never copy referral emails as unit contact email.
        $emailType = (string) ($school['email_type'] ?? '');
        $unitEmail = ($emailType !== 'Rujukan' && ! empty($school['email']))
            ? strtolower(trim((string) $school['email']))
            : null;

        $code = $this->generateUniqueUnitCode($school);
        $meta = [
            'internal_school_id' => (int) $school['id'],
            'npsn'               => $school['npsn'] ?? null,
            'school_level'       => strtoupper((string) ($school['level'] ?? '')),
            'source_group'       => (string) ($school['source_group'] ?? ''),
            'email_type'         => $emailType,
        ];

        $nowUtc  = gmdate('Y-m-d H:i:s');
        $actorId = (int) ($actor['id'] ?? 0) ?: null;

        $db->transBegin();
        try {
            $unitId = (int) $unitModel->insert([
                'code'               => $code,
                'legacy_ref'         => ! empty($school['npsn']) ? (string) $school['npsn'] : null,
                'name'               => (string) $school['name'],
                'foundation_name'    => $foundationName,
                'category_id'        => (int) $category['id'],
                'channel_id'         => $channelId,
                'affiliation_type'   => $affiliationType,
                'internal_type'      => $affiliationType === 'INTERNAL' ? $internalType : null,
                'region_id'          => $regionId,
                'leader_title'       => 'Kepala Sekolah',
                'phone'              => $school['phone_primary'] ?? null,
                'email'              => $unitEmail,
                'address'            => $school['address'] ?? null,
                'province'           => $prov !== '' ? $prov : null,
                'city'               => ! empty($school['city']) ? (string) $school['city'] : null,
                'partnership_status' => 'ACTIVE',
                'active_from'        => date('Y-m-d'),
                'metadata_json'      => json_encode($meta, JSON_UNESCAPED_UNICODE),
                'notes'              => $school['notes'] ?? null,
                'created_by'         => $actorId,
                'updated_by'         => $actorId,
            ], true);

            if ($unitId <= 0) {
                throw new \RuntimeException('Gagal membuat unit MPZ dari data sekolah.');
            }

            (new InternalSchoolModel())->update((int) $school['id'], [
                'mpz_unit_id'  => $unitId,
                'partnered_at' => $nowUtc,
                'partnered_by' => $actorId,
            ]);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi database gagal disimpan.');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        $this->audit->log(
            'INTERNAL_SCHOOL_PARTNER',
            'INTERNAL_SCHOOL',
            (string) $school['id'],
            'SUCCESS',
            'Menjadikan sekolah Al Azhar sebagai Mitra MPZ',
            [
                'mode'             => 'create',
                'mpz_unit_id'      => $unitId,
                'school_name'      => (string) $school['name'],
                'affiliation_type' => $affiliationType,
                'internal_type'    => $internalType,
            ],
            $actor
        );

        return $unitId;
    }

    /**
     * @return array{ok: bool, error?: string, channel_id: ?int, affiliation_type: string, internal_type: ?string}
     */
    private function parseAffiliationInput(): array
    {
        $db        = Database::connect();
        $channelId = (int) ($this->request->getPost('channel_id') ?? 0);

        if ($channelId > 0 && $db->tableExists('channels')) {
            $row = $db->table('channels')->where('id', $channelId)->where('is_active', 1)->get(1)->getRowArray();
            if ($row === null) {
                return ['ok' => false, 'error' => 'Kanal kemitraan yang dipilih tidak ditemukan atau nonaktif.', 'channel_id' => null, 'affiliation_type' => '', 'internal_type' => null];
            }
            $parentType = strtoupper(trim((string) ($row['parent_type'] ?? 'INTERNAL')));
            $subType    = strtoupper(trim((string) ($row['sub_type'] ?? '')));

            return [
                'ok'               => true,
                'channel_id'       => (int) $row['id'],
                'affiliation_type' => $parentType === 'EXTERNAL' ? 'EXTERNAL' : 'INTERNAL',
                'internal_type'    => $parentType === 'EXTERNAL' ? null : ($subType !== '' ? $subType : null),
            ];
        }

        // Legacy fallback when channel_id is not posted.
        $aff      = strtoupper(trim((string) ($this->request->getPost('affiliation_type') ?? '')));
        $internal = strtoupper(trim((string) ($this->request->getPost('internal_type') ?? '')));

        if (! in_array($aff, ['INTERNAL', 'EXTERNAL'], true)) {
            return ['ok' => false, 'error' => 'Pilih kanal kemitraan.', 'channel_id' => null, 'affiliation_type' => '', 'internal_type' => null];
        }
        if ($aff === 'INTERNAL' && ! in_array($internal, ['MITRA', 'CABANG'], true)) {
            return ['ok' => false, 'error' => 'Untuk kanal Internal, pilih Status Internal (Mitra atau Cabang).', 'channel_id' => null, 'affiliation_type' => 'INTERNAL', 'internal_type' => null];
        }
        $resolvedId = null;
        if ($db->tableExists('channels')) {
            $code = $aff === 'EXTERNAL' ? 'EXTERNAL' : ($internal === 'CABANG' ? 'INTERNAL_CABANG' : 'INTERNAL_MITRA');
            $row  = $db->table('channels')->where('code', $code)->get(1)->getRowArray();
            $resolvedId = $row !== null ? (int) $row['id'] : null;
        }

        return [
            'ok'               => true,
            'channel_id'       => $resolvedId,
            'affiliation_type' => $aff,
            'internal_type'    => $aff === 'INTERNAL' ? $internal : null,
        ];
    }

    /**
     * @param array<string, mixed> $school
     */
    private function generateUniqueUnitCode(array $school): string
    {
        $unitModel = new MpzUnitModel();
        $npsn      = preg_replace('/[^A-Za-z0-9]/', '', (string) ($school['npsn'] ?? ''));
        $base      = $npsn !== '' ? 'SCH-' . strtoupper($npsn) : 'SCH-' . str_pad((string) ($school['id'] ?? 0), 4, '0', STR_PAD_LEFT);
        $candidate = $base;
        $attempt   = 0;

        while ($unitModel->withDeleted()->where('code', $candidate)->first() !== null) {
            $attempt++;
            $candidate = $base . '-' . strtoupper(bin2hex(random_bytes(2)));
            if ($attempt > 10) {
                $candidate = 'SCH-' . strtoupper(bin2hex(random_bytes(5)));
                break;
            }
        }

        return $candidate;
    }

    private function normalizeName(string $name): string
    {
        $clean = mb_strtolower(trim($name));
        return preg_replace('/\s+/', ' ', $clean) ?? $clean;
    }
}
