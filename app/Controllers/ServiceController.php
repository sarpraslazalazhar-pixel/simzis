<?php

namespace App\Controllers;

use App\Libraries\CollectionPolicy;
use App\Libraries\HijriCalendar;
use App\Models\ServiceModel;
use Config\Database;

class ServiceController extends BaseController
{
    public const SYSTEM_CODES = ['ZISWAF', 'RAMADAN', 'QURBAN'];

    public const SEGMENT_TYPES = [
        'REGULAR'  => 'Reguler (Loyal)',
        'MOMENTUM' => 'Momentum (Musiman)',
    ];

    public function index(): string
    {
        $db       = Database::connect();
        $services = $db->table('services')
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $allAkads = $db->tableExists('akad_items')
            ? $db->table('akad_items')
                ->orderBy('sort_order', 'ASC')
                ->orderBy('name', 'ASC')
                ->get()
                ->getResultArray()
            : [];

        $serviceAkadMap = [];
        if ($db->tableExists('service_akad_items')) {
            foreach ($db->table('service_akad_items')->select('service_id, akad_item_id')->get()->getResultArray() as $link) {
                $serviceAkadMap[(int) $link['service_id']][] = (int) $link['akad_item_id'];
            }
        }

        $depositCounts = [];
        if ($db->tableExists('deposits')) {
            foreach (
                $db->table('deposits')
                    ->select('service_code, COUNT(id) AS cnt')
                    ->groupBy('service_code')
                    ->get()
                    ->getResultArray() as $r
            ) {
                $depositCounts[strtoupper((string) $r['service_code'])] = (int) $r['cnt'];
            }
        }

        $campaignCounts = [];
        if ($db->tableExists('campaigns')) {
            foreach (
                $db->table('campaigns')
                    ->select('service_code, COUNT(id) AS cnt')
                    ->where('service_code IS NOT NULL', null, false)
                    ->where('service_code !=', '')
                    ->groupBy('service_code')
                    ->get()
                    ->getResultArray() as $r
            ) {
                $campaignCounts[strtoupper((string) $r['service_code'])] = (int) $r['cnt'];
            }
        }

        $activeCount   = 0;
        $regularCount  = 0;
        $momentumCount = 0;
        foreach ($services as &$svc) {
            $sid  = (int) $svc['id'];
            $code = strtoupper((string) ($svc['code'] ?? ''));
            $seg  = strtoupper((string) ($svc['segment_type'] ?? ($code === 'ZISWAF' ? 'REGULAR' : 'MOMENTUM')));
            if (! isset(self::SEGMENT_TYPES[$seg])) {
                $seg = 'REGULAR';
            }
            $svc['segment_type']   = $seg;
            $svc['is_system']      = (int) ($svc['is_system'] ?? (in_array($code, self::SYSTEM_CODES, true) ? 1 : 0));
            $svc['akad_ids']       = $serviceAkadMap[$sid] ?? [];
            $svc['akad_count']     = count($svc['akad_ids']);
            $svc['deposit_count']  = $depositCounts[$code] ?? 0;
            $svc['campaign_count'] = $campaignCounts[$code] ?? 0;
            if ((int) ($svc['is_active'] ?? 0) === 1) {
                $activeCount++;
            }
            if ($seg === 'MOMENTUM') {
                $momentumCount++;
            } else {
                $regularCount++;
            }
        }
        unset($svc);

        $todayHijri = HijriCalendar::seasonForDate(date('Y-m-d'));

        return $this->renderView('master/services', [
            'pageTitle'    => 'Data Layanan',
            'activeMenu'   => 'layanan',
            'services'     => $services,
            'allAkads'     => $allAkads,
            'groups'       => AkadController::GROUPS,
            'segmentTypes' => self::SEGMENT_TYPES,
            'todayHijri'   => $todayHijri,
            'stats'        => [
                'total'    => count($services),
                'active'   => $activeCount,
                'regular'  => $regularCount,
                'momentum' => $momentumCount,
            ],
            'canManage'    => $this->auth->hasPermission('services.manage'),
        ]);
    }

    public function store()
    {
        $data = [
            'code'         => strtoupper(trim((string) ($this->request->getPost('code') ?? ''))),
            'name'         => trim((string) ($this->request->getPost('name') ?? '')),
            'segment_type' => strtoupper(trim((string) ($this->request->getPost('segment_type') ?? 'REGULAR'))),
            'sort_order'   => (int) ($this->request->getPost('sort_order') ?? 40),
            'description'  => trim((string) ($this->request->getPost('description') ?? '')),
        ];

        $validation = \Config\Services::validation();
        $validation->setRules([
            'code'         => 'required|min_length[2]|max_length[40]|alpha_dash|is_unique[services.code]',
            'name'         => 'required|min_length[2]|max_length[120]',
            'segment_type' => 'required|in_list[REGULAR,MOMENTUM]',
            'sort_order'   => 'permit_empty|integer',
            'description'  => 'permit_empty|max_length[1000]',
        ], [
            'code' => [
                'required'   => 'Kode layanan wajib diisi.',
                'alpha_dash' => 'Kode layanan hanya boleh huruf, angka, strip (-), atau garis bawah (_).',
                'is_unique'  => 'Kode layanan sudah digunakan.',
            ],
            'name' => ['required' => 'Nama layanan wajib diisi.'],
        ]);

        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        $akadIds = $this->sanitizeIdList($this->request->getPost('akad_ids'));
        if ($akadIds !== [] && $this->containsZakatFitrah($akadIds) && $data['code'] !== 'RAMADAN') {
            return redirect()->back()->withInput()->with('error', 'Zakat Fitrah hanya tersedia pada layanan Amaliyah Ramadan.');
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $id = (int) (new ServiceModel())->insert([
                'code'         => $data['code'],
                'name'         => $data['name'],
                'description'  => $data['description'] !== '' ? $data['description'] : null,
                'segment_type' => $data['segment_type'],
                'is_system'    => 0,
                'is_active'    => 1,
                'sort_order'   => $data['sort_order'],
            ], true);

            if ($akadIds !== [] && $db->tableExists('service_akad_items')) {
                $this->replaceServiceAkads($db, $id, $akadIds);
            }

            if (! $db->transStatus() || ! $db->transCommit()) {
                throw new \RuntimeException('Gagal menyimpan layanan baru.');
            }
        } catch (\Throwable $e) {
            $db->transRollback();
            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan layanan baru. Silakan coba lagi.');
        }

        $this->audit->log('SERVICE_CREATE', 'SERVICE', (string) $id, 'SUCCESS', 'Layanan baru ditambahkan', [
            'code'         => $data['code'],
            'name'         => $data['name'],
            'segment_type' => $data['segment_type'],
            'akad_count'   => count($akadIds),
        ], $this->auth->currentUser());

        return redirect()->to('/master/layanan')->with('success', 'Layanan "' . $data['name'] . '" berhasil ditambahkan.');
    }

    public function update(int $id)
    {
        $model   = new ServiceModel();
        $service = $model->find($id);
        if ($service === null) {
            return redirect()->to('/master/layanan')->with('error', 'Data layanan tidak ditemukan.');
        }

        $data = [
            'name'         => trim((string) ($this->request->getPost('name') ?? '')),
            'segment_type' => strtoupper(trim((string) ($this->request->getPost('segment_type') ?? ($service['segment_type'] ?? 'REGULAR')))),
            'sort_order'   => (int) ($this->request->getPost('sort_order') ?? ($service['sort_order'] ?? 0)),
            'description'  => trim((string) ($this->request->getPost('description') ?? '')),
        ];

        $validation = \Config\Services::validation();
        $validation->setRules([
            'name'         => 'required|min_length[2]|max_length[120]',
            'segment_type' => 'required|in_list[REGULAR,MOMENTUM]',
            'sort_order'   => 'permit_empty|integer',
            'description'  => 'permit_empty|max_length[1000]',
        ], [
            'name' => ['required' => 'Nama layanan wajib diisi.'],
        ]);

        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        $model->update($id, [
            'name'         => $data['name'],
            'segment_type' => $data['segment_type'],
            'sort_order'   => $data['sort_order'],
            'description'  => $data['description'] !== '' ? $data['description'] : null,
        ]);

        $this->audit->log('SERVICE_UPDATE', 'SERVICE', (string) $id, 'SUCCESS', 'Data layanan diperbarui', [
            'code'         => $service['code'],
            'name'         => $data['name'],
            'segment_type' => $data['segment_type'],
        ], $this->auth->currentUser());

        return redirect()->to('/master/layanan')->with('success', 'Layanan "' . $data['name'] . '" berhasil diperbarui.');
    }

    public function syncAkads(int $id)
    {
        $model   = new ServiceModel();
        $service = $model->find($id);
        if ($service === null) {
            return redirect()->to('/master/layanan')->with('error', 'Data layanan tidak ditemukan.');
        }

        $code    = strtoupper((string) ($service['code'] ?? ''));
        $akadIds = $this->sanitizeIdList($this->request->getPost('akad_ids'));

        if ($akadIds !== [] && $code !== 'RAMADAN' && $this->containsZakatFitrah($akadIds)) {
            return redirect()->to('/master/layanan')->with('error', 'Zakat Fitrah hanya tersedia pada layanan Amaliyah Ramadan.');
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $validIds = $this->replaceServiceAkads($db, $id, $akadIds);
            if (! $db->transStatus() || ! $db->transCommit()) {
                throw new \RuntimeException('Gagal menyimpan daftar akad layanan.');
            }
        } catch (\Throwable) {
            $db->transRollback();
            return redirect()->to('/master/layanan')->with('error', 'Gagal memperbarui daftar akad untuk layanan ini.');
        }

        $this->audit->log('SERVICE_AKADS_SYNC', 'SERVICE', (string) $id, 'SUCCESS', 'Daftar akad layanan disinkronkan', [
            'code'       => $code,
            'akad_count' => count($validIds),
        ], $this->auth->currentUser());

        return redirect()->to('/master/layanan')->with('success', 'Daftar akad untuk layanan "' . $service['name'] . '" berhasil diperbarui (' . count($validIds) . ' akad).');
    }

    public function toggle(int $id)
    {
        $model   = new ServiceModel();
        $service = $model->find($id);
        if ($service === null) {
            return redirect()->to('/master/layanan')->with('error', 'Data layanan tidak ditemukan.');
        }

        $next = (int) ($service['is_active'] ?? 0) === 1 ? 0 : 1;
        $model->update($id, ['is_active' => $next]);

        $this->audit->log('SERVICE_TOGGLE', 'SERVICE', (string) $id, 'SUCCESS', 'Ubah status layanan', [
            'code'      => $service['code'] ?? '',
            'is_active' => $next,
        ], $this->auth->currentUser());

        $label = CollectionPolicy::serviceLabel((string) ($service['code'] ?? ''));

        return redirect()->to('/master/layanan')->with('success', 'Layanan "' . $label . '" ' . ($next === 1 ? 'diaktifkan' : 'dinonaktifkan') . '.');
    }

    public function delete(int $id)
    {
        $model   = new ServiceModel();
        $service = $model->find($id);
        if ($service === null) {
            return redirect()->to('/master/layanan')->with('error', 'Data layanan tidak ditemukan.');
        }

        $code = strtoupper((string) ($service['code'] ?? ''));
        if ((int) ($service['is_system'] ?? 0) === 1 || in_array($code, self::SYSTEM_CODES, true)) {
            return redirect()->to('/master/layanan')->with('error', 'Layanan inti (ZISWAF, Amaliyah Ramadan, Amaliyah Qurban) tidak dapat dihapus. Gunakan tombol Nonaktifkan.');
        }

        $db          = Database::connect();
        $usedDeposit = $db->tableExists('deposits')
            ? $db->table('deposits')->where('service_code', $code)->countAllResults()
            : 0;
        $usedCamp    = $db->tableExists('campaigns')
            ? $db->table('campaigns')->where('service_code', $code)->countAllResults()
            : 0;
        $usedPeriod  = $db->tableExists('periods')
            ? $db->table('periods')->where('service_id', $id)->countAllResults()
            : 0;

        if ($usedDeposit > 0 || $usedCamp > 0 || $usedPeriod > 0) {
            return redirect()->to('/master/layanan')->with('error', 'Layanan tidak dapat dihapus karena sudah dipakai pada transaksi, campaign, atau periode. Gunakan tombol Nonaktifkan.');
        }

        if ($db->tableExists('service_akad_items')) {
            $db->table('service_akad_items')->where('service_id', $id)->delete();
        }
        $model->delete($id);

        $this->audit->log('SERVICE_DELETE', 'SERVICE', (string) $id, 'SUCCESS', 'Data layanan dihapus', [
            'code' => $code,
            'name' => $service['name'] ?? '',
        ], $this->auth->currentUser());

        return redirect()->to('/master/layanan')->with('success', 'Layanan "' . $service['name'] . '" berhasil dihapus.');
    }

    /**
     * @param mixed $raw
     *
     * @return list<int>
     */
    private function sanitizeIdList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $val) {
            $n = (int) $val;
            if ($n > 0) {
                $ids[$n] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * @param list<int> $akadIds
     */
    private function containsZakatFitrah(array $akadIds): bool
    {
        if ($akadIds === []) {
            return false;
        }
        $db = Database::connect();
        if (! $db->tableExists('akad_items')) {
            return false;
        }

        return $db->table('akad_items')
            ->whereIn('id', $akadIds)
            ->where('code', 'ZAKAT_FITRAH')
            ->countAllResults() > 0;
    }

    /**
     * @param list<int> $akadIds
     *
     * @return list<int>
     */
    private function replaceServiceAkads($db, int $serviceId, array $akadIds): array
    {
        $validIds = [];
        if ($akadIds !== [] && $db->tableExists('akad_items')) {
            $rows     = $db->table('akad_items')->select('id')->whereIn('id', $akadIds)->get()->getResultArray();
            $validIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        }

        $db->table('service_akad_items')->where('service_id', $serviceId)->delete();
        $now = gmdate('Y-m-d H:i:s');
        foreach ($validIds as $aid) {
            $db->table('service_akad_items')->insert([
                'service_id'   => $serviceId,
                'akad_item_id' => $aid,
                'created_at'   => $now,
            ]);
        }

        return $validIds;
    }
}
