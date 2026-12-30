<?php

namespace App\Controllers;

use App\Models\RegionMembershipModel;
use App\Models\RegionModel;
use Config\Database;

class RegionController extends BaseController
{
    public function index(): string
    {
        $db     = Database::connect();
        $q      = trim((string) ($this->request->getGet('q') ?? ''));
        $type   = strtoupper(trim((string) ($this->request->getGet('relationship_type') ?? '')));
        $status = strtoupper(trim((string) ($this->request->getGet('status') ?? '')));

        if (! in_array($type, ['CABANG', 'MITRA'], true)) {
            $type = '';
        }
        if (! in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
            $status = '';
        }

        $builder = $db->table('regions rg')
            ->select('rg.*, COUNT(DISTINCT u.id) AS unit_count, COUNT(DISTINCT ura.user_id) AS coord_count')
            ->join('mpz_units u', 'u.region_id = rg.id AND u.deleted_at IS NULL', 'left')
            ->join('user_role_assignments ura', "ura.scope_type = 'REGION' AND ura.scope_region_id = rg.id AND ura.revoked_at IS NULL", 'left')
            ->groupBy('rg.id')
            ->orderBy('rg.status', 'ASC')
            ->orderBy('rg.name', 'ASC');

        if ($type !== '') {
            $builder->where('rg.relationship_type', $type);
        }
        if ($status !== '') {
            $builder->where('rg.status', $status);
        }
        if ($q !== '') {
            $builder->groupStart()
                ->like('rg.code', $q)
                ->orLike('rg.name', $q)
                ->orLike('rg.province', $q)
                ->orLike('rg.foundation_name', $q)
            ->groupEnd();
        }

        $regions = $builder->get()->getResultArray();

        $schoolCounts = [];
        if ($db->tableExists('internal_schools') && $db->fieldExists('region_id', 'internal_schools')) {
            $schoolRows = $db->table('internal_schools')
                ->select('region_id, COUNT(*) AS school_count')
                ->where('region_id IS NOT NULL', null, false)
                ->groupBy('region_id')
                ->get()
                ->getResultArray();
            foreach ($schoolRows as $sr) {
                $schoolCounts[(int) $sr['region_id']] = (int) $sr['school_count'];
            }
        }
        foreach ($regions as &$rg) {
            $rg['school_count'] = $schoolCounts[(int) $rg['id']] ?? 0;
        }
        unset($rg);

        $allStats = $db->table('regions')->select('status, relationship_type')->get()->getResultArray();
        $stats    = [
            'total'  => count($allStats),
            'active' => 0,
            'cabang' => 0,
            'mitra'  => 0,
        ];
        foreach ($allStats as $row) {
            if (($row['status'] ?? '') === 'ACTIVE') {
                $stats['active']++;
            }
            if (($row['relationship_type'] ?? '') === 'CABANG') {
                $stats['cabang']++;
            } else {
                $stats['mitra']++;
            }
        }

        $allUnits = $db->table('mpz_units u')
            ->select('u.id, u.name, u.region_id, u.city, u.province, u.partnership_status, c.name AS category_name, rg.name AS region_name')
            ->join('mpz_categories c', 'c.id = u.category_id', 'left')
            ->join('regions rg', 'rg.id = u.region_id', 'left')
            ->where('u.deleted_at', null)
            ->orderBy('u.name', 'ASC')
            ->get()
            ->getResultArray();

        $unitsByRegion = [];
        foreach ($allUnits as $u) {
            $urId = (int) ($u['region_id'] ?? 0);
            if ($urId > 0) {
                $unitsByRegion[$urId][] = (int) $u['id'];
            }
        }

        return $this->renderView('master/regions', [
            'pageTitle'     => 'Data Regional',
            'activeMenu'    => 'regional',
            'regions'       => $regions,
            'allUnits'      => $allUnits,
            'unitsByRegion' => $unitsByRegion,
            'stats'         => $stats,
            'provinces'      => mpz_indonesian_provinces(),
            'canManage'      => $this->auth->hasPermission('regions.manage'),
            'canReadSchools' => $this->auth->hasPermission('schools.read'),
            'filters'        => [
                'q'                 => $q,
                'relationship_type' => $type,
                'status'            => $status,
            ],
            'accentOptions' => [
                'blue'    => 'Biru',
                'sky'     => 'Biru Muda',
                'emerald' => 'Hijau',
                'teal'    => 'Toska',
                'amber'   => 'Kuning',
                'violet'  => 'Ungu',
                'rose'    => 'Merah Muda',
            ],
        ]);
    }

    public function store()
    {
        $code = strtoupper(trim((string) ($this->request->getPost('code') ?? '')));
        $data = [
            'code'              => $code,
            'name'              => trim((string) ($this->request->getPost('name') ?? '')),
            'province'          => trim((string) ($this->request->getPost('province') ?? '')),
            'relationship_type' => strtoupper(trim((string) ($this->request->getPost('relationship_type') ?? 'MITRA'))),
            'foundation_name'   => trim((string) ($this->request->getPost('foundation_name') ?? '')),
            'accent_color'      => strtolower(trim((string) ($this->request->getPost('accent_color') ?? 'blue'))),
            'description'       => trim((string) ($this->request->getPost('description') ?? '')),
        ];

        $rules = [
            'code'              => 'required|min_length[2]|max_length[40]|alpha_dash|is_unique[regions.code]',
            'name'              => 'required|min_length[2]|max_length[120]',
            'province'          => 'permit_empty|max_length[100]',
            'relationship_type' => 'required|in_list[CABANG,MITRA]',
            'foundation_name'   => 'permit_empty|max_length[160]',
            'accent_color'      => 'permit_empty|in_list[blue,sky,emerald,teal,amber,violet,rose]',
            'description'       => 'permit_empty|max_length[500]',
        ];

        $validation = \Config\Services::validation();
        $validation->setRules($rules, [
            'code' => [
                'required'   => 'Kode regional wajib diisi.',
                'alpha_dash' => 'Kode regional hanya boleh huruf, angka, strip (-), atau garis bawah (_).',
                'is_unique'  => 'Kode regional sudah digunakan.',
            ],
            'name' => ['required' => 'Nama regional wajib diisi.'],
        ]);
        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        $actor = $this->auth->currentUser();
        $id    = (int) (new RegionModel())->insert([
            'code'              => $data['code'],
            'name'              => $data['name'],
            'province'          => $data['province'] !== '' ? $data['province'] : null,
            'relationship_type' => $data['relationship_type'],
            'foundation_name'   => $data['foundation_name'] !== '' ? $data['foundation_name'] : null,
            'accent_color'      => $data['accent_color'] !== '' ? $data['accent_color'] : 'blue',
            'description'       => $data['description'] !== '' ? $data['description'] : null,
            'status'            => 'ACTIVE',
        ], true);

        $rawUnitIds = $this->request->getPost('unit_ids');
        $unitMsg    = '';
        if (is_array($rawUnitIds) && $rawUnitIds !== []) {
            $syncRes = $this->syncRegionUnits($id, $data['name'], $rawUnitIds, $actor);
            if ($syncRes['added'] > 0) {
                $unitMsg = ' (' . $syncRes['added'] . ' unit MPZ ditambahkan).';
            }
        }

        $this->audit->log('REGION_CREATE', 'REGION', (string) $id, 'SUCCESS', 'Data regional baru ditambahkan', [
            'code' => $data['code'],
            'name' => $data['name'],
        ], $actor);

        return redirect()->to('/master/regional')->with('success', 'Regional "' . $data['name'] . '" berhasil ditambahkan.' . $unitMsg);
    }

    public function update(int $id)
    {
        $model  = new RegionModel();
        $region = $model->find($id);
        if ($region === null) {
            return redirect()->to('/master/regional')->with('error', 'Data regional tidak ditemukan.');
        }

        $data = [
            'code'              => strtoupper(trim((string) ($this->request->getPost('code') ?? $region['code']))),
            'name'              => trim((string) ($this->request->getPost('name') ?? '')),
            'province'          => trim((string) ($this->request->getPost('province') ?? '')),
            'relationship_type' => strtoupper(trim((string) ($this->request->getPost('relationship_type') ?? 'MITRA'))),
            'foundation_name'   => trim((string) ($this->request->getPost('foundation_name') ?? '')),
            'accent_color'      => strtolower(trim((string) ($this->request->getPost('accent_color') ?? 'blue'))),
            'description'       => trim((string) ($this->request->getPost('description') ?? '')),
        ];

        $validation = \Config\Services::validation();
        $validation->setRules([
            'code'              => "required|min_length[2]|max_length[40]|alpha_dash|is_unique[regions.code,id,{$id}]",
            'name'              => 'required|min_length[2]|max_length[120]',
            'province'          => 'permit_empty|max_length[100]',
            'relationship_type' => 'required|in_list[CABANG,MITRA]',
            'foundation_name'   => 'permit_empty|max_length[160]',
            'accent_color'      => 'permit_empty|in_list[blue,sky,emerald,teal,amber,violet,rose]',
            'description'       => 'permit_empty|max_length[500]',
        ]);
        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        $model->update($id, [
            'code'              => $data['code'],
            'name'              => $data['name'],
            'province'          => $data['province'] !== '' ? $data['province'] : null,
            'relationship_type' => $data['relationship_type'],
            'foundation_name'   => $data['foundation_name'] !== '' ? $data['foundation_name'] : null,
            'accent_color'      => $data['accent_color'] !== '' ? $data['accent_color'] : 'blue',
            'description'       => $data['description'] !== '' ? $data['description'] : null,
        ]);

        $this->audit->log('REGION_UPDATE', 'REGION', (string) $id, 'SUCCESS', 'Data regional diperbarui', [
            'code' => $data['code'],
            'name' => $data['name'],
        ], $this->auth->currentUser());

        return redirect()->to('/master/regional')->with('success', 'Regional "' . $data['name'] . '" berhasil diperbarui.');
    }

    public function syncUnits(int $id)
    {
        $region = (new RegionModel())->find($id);
        if ($region === null) {
            return redirect()->to('/master/regional')->with('error', 'Data regional tidak ditemukan.');
        }

        $rawIds = $this->request->getPost('unit_ids');
        $ids    = is_array($rawIds) ? $rawIds : [];
        $actor  = $this->auth->currentUser();

        try {
            $res = $this->syncRegionUnits($id, (string) $region['name'], $ids, $actor);
        } catch (\Throwable $e) {
            return redirect()->to('/master/regional')->with('error', 'Gagal memperbarui daftar MPZ regional: ' . $e->getMessage());
        }

        $this->audit->log('REGION_UNITS_SYNC', 'REGION', (string) $id, 'SUCCESS', 'Daftar unit MPZ regional diperbarui', [
            'region_name' => $region['name'],
            'total_units' => $res['total'],
            'added'       => $res['added'],
            'removed'     => $res['removed'],
        ], $actor);

        return redirect()->to('/master/regional')->with(
            'success',
            'Daftar MPZ untuk Regional "' . $region['name'] . '" berhasil disimpan (' . $res['total'] . ' unit MPZ).'
        );
    }

    /**
     * @param list<mixed>               $rawIds
     * @param array<string, mixed>|null $actor
     *
     * @return array{total: int, added: int, removed: int}
     */
    private function syncRegionUnits(int $regionId, string $regionName, array $rawIds, ?array $actor): array
    {
        $db      = Database::connect();
        $today   = date('Y-m-d');
        $actorId = (int) ($actor['id'] ?? 0) ?: null;

        $selectedIds = [];
        foreach ($rawIds as $v) {
            $uid = (int) $v;
            if ($uid > 0) {
                $selectedIds[$uid] = true;
            }
        }
        $selectedList = array_keys($selectedIds);

        // Validate selected unit IDs exist and are not soft-deleted.
        if ($selectedList !== []) {
            $validRows = $db->table('mpz_units')
                ->select('id')
                ->where('deleted_at', null)
                ->whereIn('id', $selectedList)
                ->get()
                ->getResultArray();
            $selectedList = array_map(static fn (array $r): int => (int) $r['id'], $validRows);
            $selectedIds  = array_flip($selectedList);
        }

        $currentRows = $db->table('mpz_units')
            ->select('id')
            ->where('deleted_at', null)
            ->where('region_id', $regionId)
            ->get()
            ->getResultArray();
        $currentIds = array_flip(array_map(static fn (array $r): int => (int) $r['id'], $currentRows));

        $toAdd    = [];
        $toRemove = [];
        foreach ($selectedList as $uid) {
            if (! isset($currentIds[$uid])) {
                $toAdd[] = $uid;
            }
        }
        foreach (array_keys($currentIds) as $uid) {
            if (! isset($selectedIds[$uid])) {
                $toRemove[] = $uid;
            }
        }

        $rmModel = new RegionMembershipModel();
        $db->transBegin();
        try {
            foreach ($toAdd as $uid) {
                $rmModel->where('unit_id', $uid)
                    ->where('valid_to', null)
                    ->set([
                        'valid_to'      => $today,
                        'change_reason' => 'Dipindahkan ke Regional ' . $regionName . '.',
                    ])
                    ->update();

                $db->table('mpz_units')->where('id', $uid)->update([
                    'region_id'  => $regionId,
                    'updated_by' => $actorId,
                ]);

                $rmModel->insert([
                    'region_id'     => $regionId,
                    'unit_id'       => $uid,
                    'valid_from'    => $today,
                    'change_reason' => 'Ditetapkan melalui Master Data Regional ' . $regionName . '.',
                    'created_by'    => $actorId,
                ]);
            }

            foreach ($toRemove as $uid) {
                $rmModel->where('unit_id', $uid)
                    ->where('region_id', $regionId)
                    ->where('valid_to', null)
                    ->set([
                        'valid_to'      => $today,
                        'change_reason' => 'Dilepas dari Regional ' . $regionName . '.',
                    ])
                    ->update();

                $db->table('mpz_units')->where('id', $uid)->update([
                    'region_id'  => null,
                    'updated_by' => $actorId,
                ]);
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi database gagal disimpan.');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return [
            'total'   => count($selectedList),
            'added'   => count($toAdd),
            'removed' => count($toRemove),
        ];
    }

    public function toggle(int $id)
    {
        $model  = new RegionModel();
        $region = $model->find($id);
        if ($region === null) {
            return redirect()->to('/master/regional')->with('error', 'Data regional tidak ditemukan.');
        }

        $next = ($region['status'] ?? 'ACTIVE') === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE';
        $model->update($id, ['status' => $next]);

        $this->audit->log('REGION_TOGGLE', 'REGION', (string) $id, 'SUCCESS', 'Ubah status regional', [
            'code'   => $region['code'],
            'status' => $next,
        ], $this->auth->currentUser());

        return redirect()->to('/master/regional')->with('success', 'Status regional "' . $region['name'] . '" diubah menjadi ' . ($next === 'ACTIVE' ? 'Aktif' : 'Nonaktif') . '.');
    }

    public function delete(int $id)
    {
        $model  = new RegionModel();
        $region = $model->find($id);
        if ($region === null) {
            return redirect()->to('/master/regional')->with('error', 'Data regional tidak ditemukan.');
        }

        $db    = Database::connect();
        $today = date('Y-m-d');

        $activeUnitCount = $db->table('mpz_units')
            ->where('region_id', $id)
            ->where('deleted_at', null)
            ->countAllResults();

        $activeMemCount = $db->table('region_memberships rm')
            ->join('mpz_units u', 'u.id = rm.unit_id', 'inner')
            ->where('rm.region_id', $id)
            ->where('u.deleted_at', null)
            ->groupStart()
                ->where('rm.valid_to', null)
                ->orWhere('rm.valid_to >', $today)
            ->groupEnd()
            ->countAllResults();

        $activeCoordCount = $db->table('user_role_assignments')
            ->where('scope_region_id', $id)
            ->where('revoked_at', null)
            ->countAllResults();
        $revokedCoordCount = $db->table('user_role_assignments')
            ->where('scope_region_id', $id)
            ->where('revoked_at IS NOT NULL', null, false)
            ->countAllResults();

        $activeInvCount = 0;
        $histInvCount   = 0;
        if ($db->tableExists('invitations') && $db->fieldExists('scope_region_id', 'invitations')) {
            $activeInvCount = $db->table('invitations')
                ->where('scope_region_id', $id)
                ->where('status', 'SENT')
                ->countAllResults();
            $histInvCount = $db->table('invitations')
                ->where('scope_region_id', $id)
                ->where('status !=', 'SENT')
                ->countAllResults();
        }

        $blockers = [];
        if ($activeUnitCount > 0) {
            $blockers[] = $activeUnitCount . ' unit MPZ aktif';
        }
        if ($activeMemCount > 0) {
            $blockers[] = $activeMemCount . ' keanggotaan MPZ aktif';
        }
        if ($activeCoordCount > 0) {
            $blockers[] = $activeCoordCount . ' penugasan koordinator aktif';
        }
        if ($revokedCoordCount > 0) {
            $blockers[] = $revokedCoordCount . ' riwayat penugasan koordinator';
        }
        if ($activeInvCount > 0) {
            $blockers[] = $activeInvCount . ' undangan koordinator aktif';
        }
        if ($histInvCount > 0) {
            $blockers[] = $histInvCount . ' riwayat undangan koordinator';
        }

        if ($blockers !== []) {
            return redirect()->to('/master/regional')->with(
                'error',
                'Regional "' . $region['name'] . '" tidak dapat dihapus karena masih terhubung ke '
                . implode(', ', $blockers)
                . '. Lepas tautan tersebut terlebih dahulu atau gunakan tombol Nonaktifkan.'
            );
        }

        $detachedSchools      = 0;
        $detachedDeletedUnits = 0;
        $detachedGroups       = 0;
        $detachedOnboarding   = 0;
        $removedMemberships   = 0;

        $db->transBegin();
        try {
            if ($db->tableExists('internal_schools') && $db->fieldExists('region_id', 'internal_schools')) {
                $detachedSchools = $db->table('internal_schools')->where('region_id', $id)->countAllResults();
                if ($detachedSchools > 0) {
                    $db->table('internal_schools')->where('region_id', $id)->update(['region_id' => null]);
                }
            }

            $detachedDeletedUnits = $db->table('mpz_units')
                ->where('region_id', $id)
                ->where('deleted_at IS NOT NULL', null, false)
                ->countAllResults();
            if ($detachedDeletedUnits > 0) {
                $db->table('mpz_units')
                    ->where('region_id', $id)
                    ->where('deleted_at IS NOT NULL', null, false)
                    ->update(['region_id' => null]);
            }

            if ($db->tableExists('mpz_groups') && $db->fieldExists('region_id', 'mpz_groups')) {
                $detachedGroups = $db->table('mpz_groups')->where('region_id', $id)->countAllResults();
                if ($detachedGroups > 0) {
                    $db->table('mpz_groups')->where('region_id', $id)->update(['region_id' => null]);
                }
            }

            if ($db->tableExists('onboarding_requests') && $db->fieldExists('proposed_region_id', 'onboarding_requests')) {
                $detachedOnboarding = $db->table('onboarding_requests')->where('proposed_region_id', $id)->countAllResults();
                if ($detachedOnboarding > 0) {
                    $db->table('onboarding_requests')->where('proposed_region_id', $id)->update(['proposed_region_id' => null]);
                }
            }

            // Remaining rows are closed memberships or memberships for soft-deleted units.
            $removedMemberships = $db->table('region_memberships')->where('region_id', $id)->countAllResults();
            if ($removedMemberships > 0) {
                $db->table('region_memberships')->where('region_id', $id)->delete();
            }

            $model->delete($id);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi database gagal disimpan.');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();

            return redirect()->to('/master/regional')
                ->with('error', 'Regional "' . $region['name'] . '" gagal dihapus. Silakan coba lagi atau gunakan tombol Nonaktifkan.');
        }

        $auditMeta = [
            'code'                         => $region['code'],
            'name'                         => $region['name'],
            'detached_schools'             => $detachedSchools,
            'detached_deleted_units'       => $detachedDeletedUnits,
            'removed_archived_memberships' => $removedMemberships,
        ];
        if ($detachedGroups > 0) {
            $auditMeta['detached_groups'] = $detachedGroups;
        }
        if ($detachedOnboarding > 0) {
            $auditMeta['detached_onboarding'] = $detachedOnboarding;
        }

        $this->audit->log('REGION_DELETE', 'REGION', (string) $id, 'SUCCESS', 'Data regional dihapus', $auditMeta, $this->auth->currentUser());

        $message = 'Regional "' . $region['name'] . '" berhasil dihapus.';
        if ($detachedSchools > 0) {
            $message .= ' ' . $detachedSchools . ' data sekolah dilepas dari regional ini.';
        }

        return redirect()->to('/master/regional')->with('success', $message);
    }
}
