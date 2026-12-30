<?php

namespace App\Controllers;

use App\Libraries\CollectionPolicy;
use App\Libraries\HijriCalendar;
use App\Models\AkadItemModel;
use App\Models\HijriOverrideModel;
use Config\Database;

class AkadController extends BaseController
{
    public const GROUPS = [
        'ZAKAT'       => 'Zakat',
        'INFAK'       => 'Infak',
        'WAKAF'       => 'Wakaf',
        'KEMANUSIAAN' => 'Kemanusiaan',
        'QURBAN'      => 'Qurban',
    ];

    public const SERVICE_SCOPES = [
        'ALL'     => 'ZISWAF & Amaliyah Ramadan',
        'ZISWAF'  => 'Khusus ZISWAF',
        'RAMADAN' => 'Khusus Amaliyah Ramadan',
        'QURBAN'  => 'Khusus Amaliyah Qurban',
    ];

    public function index(): string
    {
        $db       = Database::connect();
        $services = CollectionPolicy::allServices(false);
        $hasPivot = $db->tableExists('service_akad_items');

        $svcById        = [];
        $svcByLowerCode = [];
        foreach ($services as $svc) {
            $sid  = (int) ($svc['id'] ?? 0);
            $code = strtoupper((string) ($svc['code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $svc['code']                  = $code;
            $svcById[$sid]                = $svc;
            $svcByLowerCode[strtolower($code)] = $svc;
        }

        $q           = trim((string) ($this->request->getGet('q') ?? ''));
        $group       = strtoupper(trim((string) ($this->request->getGet('group_code') ?? '')));
        $serviceCode = strtoupper(trim((string) ($this->request->getGet('service_code') ?? '')));
        $serviceView = strtolower(trim((string) ($this->request->getGet('layanan') ?? 'all')));

        if (! isset(self::GROUPS[$group])) {
            $group = '';
        }
        if ($serviceCode !== '' && ! isset($svcByLowerCode[strtolower($serviceCode)])) {
            $serviceCode = '';
        }
        if ($serviceView !== 'all' && ! isset($svcByLowerCode[$serviceView])) {
            $serviceView = 'all';
        }

        // Load akad <-> service pivot map
        $akadServiceIds = [];
        if ($hasPivot) {
            foreach ($db->table('service_akad_items')->select('service_id, akad_item_id')->get()->getResultArray() as $lk) {
                $akadServiceIds[(int) $lk['akad_item_id']][] = (int) $lk['service_id'];
            }
        }

        $selectedServiceFilter = $serviceCode !== ''
            ? ($svcByLowerCode[strtolower($serviceCode)] ?? null)
            : ($serviceView !== 'all' ? ($svcByLowerCode[$serviceView] ?? null) : null);

        $builder = $db->table('akad_items ai')
            ->select('ai.*, COUNT(DISTINCT dl.id) AS line_count')
            ->join('deposit_lines dl', 'dl.akad_item_id = ai.id OR dl.item_code = ai.code', 'left')
            ->groupBy('ai.id')
            ->orderBy('ai.sort_order', 'ASC')
            ->orderBy('ai.name', 'ASC');

        if ($group !== '') {
            $builder->where('ai.group_code', $group);
        }
        if ($selectedServiceFilter !== null) {
            $fSid  = (int) ($selectedServiceFilter['id'] ?? 0);
            $fCode = (string) $selectedServiceFilter['code'];
            if ($hasPivot && $fSid > 0) {
                $builder->join('service_akad_items sai_flt', 'sai_flt.akad_item_id = ai.id')
                    ->where('sai_flt.service_id', $fSid);
            } else {
                $scopes = match ($fCode) {
                    'ZISWAF'  => ['ALL', 'ZISWAF'],
                    'RAMADAN' => ['ALL', 'RAMADAN'],
                    default   => [$fCode],
                };
                $builder->whereIn('ai.service_code', $scopes);
            }
        }
        if ($q !== '') {
            $builder->groupStart()
                ->like('ai.code', $q)
                ->orLike('ai.name', $q)
                ->orLike('ai.description', $q)
            ->groupEnd();
        }

        $items = $builder->get()->getResultArray();
        foreach ($items as &$it) {
            $aid        = (int) $it['id'];
            $linkedIds  = $akadServiceIds[$aid] ?? [];
            $linkedList = [];
            foreach ($linkedIds as $sid) {
                if (isset($svcById[$sid])) {
                    $linkedList[] = $svcById[$sid];
                }
            }
            $it['service_ids']     = $linkedIds;
            $it['linked_services'] = $linkedList;
        }
        unset($it);

        $all               = $db->table('akad_items')->select('id, group_code, service_code, is_active')->get()->getResultArray();
        $groupCounts       = array_fill_keys(array_keys(self::GROUPS), 0);
        $serviceViewCounts = ['all' => count($all)];
        foreach ($services as $svc) {
            $serviceViewCounts[strtolower((string) $svc['code'])] = 0;
        }
        $activeCount = 0;
        foreach ($all as $row) {
            if ((int) ($row['is_active'] ?? 0) === 1) {
                $activeCount++;
            }
            $gc = (string) ($row['group_code'] ?? '');
            if (isset($groupCounts[$gc])) {
                $groupCounts[$gc]++;
            }
            $aid = (int) $row['id'];
            if ($hasPivot) {
                foreach ($akadServiceIds[$aid] ?? [] as $sid) {
                    if (isset($svcById[$sid])) {
                        $lc = strtolower((string) $svcById[$sid]['code']);
                        $serviceViewCounts[$lc] = ($serviceViewCounts[$lc] ?? 0) + 1;
                    }
                }
            } else {
                $sc = strtoupper((string) ($row['service_code'] ?? 'ALL'));
                if (in_array($sc, ['ALL', 'ZISWAF'], true) && isset($serviceViewCounts['ziswaf'])) {
                    $serviceViewCounts['ziswaf']++;
                }
                if (in_array($sc, ['ALL', 'RAMADAN'], true) && isset($serviceViewCounts['ramadan'])) {
                    $serviceViewCounts['ramadan']++;
                }
                if ($sc === 'QURBAN' && isset($serviceViewCounts['qurban'])) {
                    $serviceViewCounts['qurban']++;
                }
            }
        }

        $qurbanItems = $db->tableExists('qurban_catalog')
            ? $db->table('qurban_catalog')->orderBy('is_active', 'DESC')->orderBy('animal')->orderBy('zone')->orderBy('variant')->get()->getResultArray()
            : [];
        $editCatalogId  = (int) ($this->request->getGet('edit') ?? 0);
        $editingCatalog = $editCatalogId > 0
            ? (array_column($qurbanItems, null, 'id')[$editCatalogId] ?? null)
            : null;
        $activeTab = match ((string) ($this->request->getGet('tab') ?? '')) {
            'qurban' => 'qurban',
            'hijri'  => 'hijri',
            default  => 'akad',
        };
        $todayHijri     = HijriCalendar::seasonForDate(date('Y-m-d'));
        $isbatReminder  = HijriCalendar::upcomingIsbatReminder();
        $hijriOverrides = HijriCalendar::dbOverrides();
        $hijriYearStart = max(HijriCalendar::MIN_YEAR, ((int) $todayHijri['hijri_year']) - 2);
        $hijriYears     = [];
        for ($hy = $hijriYearStart; $hy <= min(HijriCalendar::MAX_YEAR, $hijriYearStart + 5); $hy++) {
            $hijriYears[] = HijriCalendar::yearSeasonSummary($hy);
        }
        $farYear = min(HijriCalendar::MAX_YEAR, ((int) $todayHijri['hijri_year']) + 10);
        if ($farYear > $hijriYearStart + 5) {
            $hijriYears[] = HijriCalendar::yearSeasonSummary($farYear);
        }

        $isbatMonthLabels = [];
        foreach (HijriCalendar::ISBAT_MONTHS as $bm) {
            $isbatMonthLabels[$bm] = HijriCalendar::MONTH_NAMES[$bm] ?? (string) $bm;
        }

        return $this->renderView('master/akad', [
            'pageTitle'         => 'Data Akad',
            'activeMenu'        => 'akad',
            'activeTab'         => $activeTab,
            'serviceView'       => $serviceView,
            'serviceViewCounts' => $serviceViewCounts,
            'selectedService'   => $selectedServiceFilter,
            'todayHijri'        => $todayHijri,
            'isbatReminder'     => $isbatReminder,
            'isbatMonthLabels'  => $isbatMonthLabels,
            'hijriOverrides'    => $hijriOverrides,
            'hijriYears'        => $hijriYears,
            'hijriMonthNames'   => HijriCalendar::MONTH_NAMES,
            'items'             => $items,
            'services'          => $services,
            'qurbanItems'       => $qurbanItems,
            'editingCatalog'    => $editingCatalog,
            'groups'            => self::GROUPS,
            'groupCounts'       => $groupCounts,
            'stats'             => [
                'total'  => count($all),
                'active' => $activeCount,
            ],
            'canManage'         => $this->auth->hasPermission('akad.manage'),
            'canReadServices'   => $this->auth->hasPermission('services.read'),
            'filters'           => [
                'q'            => $q,
                'group_code'   => $group,
                'service_code' => $serviceCode,
                'layanan'      => $serviceView,
            ],
        ]);
    }

    public function catalogRedirect()
    {
        return redirect()->to('/master/akad?tab=qurban');
    }

    public function saveHijriOverride()
    {
        $post = [
            'hijri_year'  => trim((string) ($this->request->getPost('hijri_year') ?? '')),
            'hijri_month' => trim((string) ($this->request->getPost('hijri_month') ?? '')),
            'start_date'  => trim((string) ($this->request->getPost('start_date') ?? '')),
            'source_note' => trim((string) ($this->request->getPost('source_note') ?? '')),
        ];

        $validation = \Config\Services::validation();
        $validation->setRules([
            'hijri_year'  => 'required|integer|greater_than_equal_to[' . HijriCalendar::MIN_YEAR . ']|less_than_equal_to[' . HijriCalendar::MAX_YEAR . ']',
            'hijri_month' => 'required|in_list[' . implode(',', HijriCalendar::ISBAT_MONTHS) . ']',
            'start_date'  => 'required|valid_date[Y-m-d]',
            'source_note' => 'permit_empty|max_length[255]',
        ], [
            'hijri_year'  => ['required' => 'Tahun Hijriah wajib diisi.'],
            'hijri_month' => [
                'required' => 'Bulan Sidang Isbat wajib dipilih.',
                'in_list'  => 'Koreksi Sidang Isbat hanya untuk bulan Ramadan, Syawal, atau Dzulhijjah.',
            ],
            'start_date'  => ['required' => 'Tanggal 1 Masehi wajib diisi.', 'valid_date' => 'Format tanggal tidak valid.'],
        ]);

        if (! $validation->run($post)) {
            return redirect()->to('/master/akad?tab=hijri')->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        $hy    = (int) $post['hijri_year'];
        $hm    = (int) $post['hijri_month'];
        $sd    = $post['start_date'];
        $base  = HijriCalendar::baseStartDate($hy, $hm);
        $dNew  = HijriCalendar::isoToDayNum($sd);
        $dBase = $base !== null ? HijriCalendar::isoToDayNum($base) : null;

        if ($base === null || $dNew === null || $dBase === null) {
            return redirect()->to('/master/akad?tab=hijri')->withInput()->with('error', 'Rentang tahun Hijriah harus antara 1300–1630 H.');
        }

        if (abs($dNew - $dBase) > 2) {
            return redirect()->to('/master/akad?tab=hijri')->withInput()->with('error', "Tanggal mulai melenceng lebih dari ±2 hari dari hisab MABIMS ({$base}). Periksa kembali input Anda.");
        }

        $actor = $this->auth->currentUser();
        $now   = gmdate('Y-m-d H:i:s');
        $model = new HijriOverrideModel();
        $exist = $model->where(['hijri_year' => $hy, 'hijri_month' => $hm])->first();

        $payload = [
            'hijri_year'  => $hy,
            'hijri_month' => $hm,
            'start_date'  => $sd,
            'source_note' => $post['source_note'] !== '' ? $post['source_note'] : null,
            'updated_by'  => (int) ($actor['id'] ?? 0) ?: null,
            'updated_at'  => $now,
        ];

        if ($exist !== null) {
            $id = (int) $exist['id'];
            $model->update($id, $payload);
        } else {
            $payload['created_at'] = $now;
            $id = (int) $model->insert($payload, true);
        }

        HijriCalendar::resetCache();
        $monthName = HijriCalendar::MONTH_NAMES[$hm] ?? (string) $hm;

        $this->audit->log('HIJRI_OVERRIDE_SAVE', 'HIJRI_OVERRIDE', (string) $id, 'SUCCESS', 'Koreksi tanggal awal bulan Hijriah', [
            'hijri_year'  => $hy,
            'hijri_month' => $hm,
            'start_date'  => $sd,
            'source_note' => $payload['source_note'],
        ], $actor);

        return redirect()->to('/master/akad?tab=hijri')->with('success', "Koreksi 1 {$monthName} {$hy} H disimpan ({$sd}).");
    }

    public function deleteHijriOverride(int $id)
    {
        $model = new HijriOverrideModel();
        $row   = $model->find($id);
        if ($row === null) {
            return redirect()->to('/master/akad?tab=hijri')->with('error', 'Data koreksi kalender Hijriah tidak ditemukan.');
        }

        $model->delete($id);
        HijriCalendar::resetCache();

        $hy        = (int) ($row['hijri_year'] ?? 0);
        $hm        = (int) ($row['hijri_month'] ?? 0);
        $monthName = HijriCalendar::MONTH_NAMES[$hm] ?? (string) $hm;

        $this->audit->log('HIJRI_OVERRIDE_DELETE', 'HIJRI_OVERRIDE', (string) $id, 'SUCCESS', 'Koreksi kalender Hijriah dihapus', [
            'hijri_year'  => $hy,
            'hijri_month' => $hm,
            'start_date'  => $row['start_date'] ?? null,
        ], $this->auth->currentUser());

        return redirect()->to('/master/akad?tab=hijri')->with('success', "Koreksi 1 {$monthName} {$hy} H dihapus; kembali ke acuan Kemenag/MABIMS.");
    }

    public function toggleService(int $id)
    {
        $db      = Database::connect();
        $service = $db->table('services')->where('id', $id)->get(1)->getRowArray();
        if ($service === null) {
            return redirect()->to('/master/layanan')->with('error', 'Layanan tidak ditemukan.');
        }

        $next = (int) ($service['is_active'] ?? 0) === 1 ? 0 : 1;
        $db->table('services')->where('id', $id)->update(['is_active' => $next]);

        $this->audit->log('SERVICE_TOGGLE', 'SERVICE', (string) $id, 'SUCCESS', 'Ubah status layanan', [
            'code'      => $service['code'] ?? '',
            'is_active' => $next,
        ], $this->auth->currentUser());

        $label = CollectionPolicy::serviceLabel((string) ($service['code'] ?? ''));

        return redirect()->to('/master/layanan')->with('success', 'Layanan "' . $label . '" ' . ($next === 1 ? 'diaktifkan' : 'dinonaktifkan') . '.');
    }

    public function saveCatalogItem(int $id = 0)
    {
        $post = $this->request->getPost();
        $db   = Database::connect();
        if ($id && ! $db->table('qurban_catalog')->where('id', $id)->countAllResults()) {
            return redirect()->to('/master/akad?tab=qurban')->with('error', 'Item katalog Qurban tidak ditemukan.');
        }
        foreach (['zone', 'variant', 'unit_label'] as $field) {
            $post[$field] = is_string($post[$field] ?? null) ? trim($post[$field]) : '';
        }
        if (isset($post['price_rp']) && is_string($post['price_rp'])) {
            $post['price_rp'] = str_replace(['.', ' '], '', trim($post['price_rp']));
        }
        if (! $this->validateData($post, [
            'animal'     => 'required|in_list[KAMBING,SAPI]',
            'zone'       => 'required|max_length[150]',
            'variant'    => 'required|max_length[150]',
            'unit_label' => 'required|max_length[40]',
            'price_rp'   => 'required|is_natural_no_zero|max_length[14]',
        ])) {
            return redirect()->to('/master/akad?tab=qurban')->withInput()->with('error', 'Lengkapi pilihan Qurban dan isi harga rupiah positif hingga 14 digit.');
        }
        $actor                 = $this->auth->currentUser();
        $payload               = array_intersect_key($post, array_flip(['animal', 'zone', 'variant', 'unit_label', 'price_rp']));
        $payload['is_active']  = (int) isset($post['is_active']);
        $payload['updated_at'] = gmdate('Y-m-d H:i:s');
        if ($id) {
            $db->table('qurban_catalog')->where('id', $id)->update($payload);
        } else {
            $db->table('qurban_catalog')->insert($payload + [
                'created_at' => $payload['updated_at'],
                'created_by' => $actor['id'],
            ]);
            $id = (int) $db->insertID();
        }
        $this->audit->log('CATALOG_SAVE', 'QURBAN_CATALOG', (string) $id, 'SUCCESS', null, $payload, $actor);

        return redirect()->to('/master/akad?tab=qurban')->with('success', 'Katalog Qurban berhasil disimpan.');
    }

    public function store()
    {
        try {
            $bps = CollectionPolicy::parsePercentToBps($this->request->getPost('default_laz_percent') ?? '0');
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        $data = [
            'code'        => strtoupper(trim((string) ($this->request->getPost('code') ?? ''))),
            'name'        => trim((string) ($this->request->getPost('name') ?? '')),
            'group_code'  => strtoupper(trim((string) ($this->request->getPost('group_code') ?? 'INFAK'))),
            'sort_order'  => (int) ($this->request->getPost('sort_order') ?? 100),
            'description' => trim((string) ($this->request->getPost('description') ?? '')),
        ];

        $validation = \Config\Services::validation();
        $validation->setRules([
            'code'        => 'required|min_length[2]|max_length[50]|alpha_dash|is_unique[akad_items.code]',
            'name'        => 'required|min_length[2]|max_length[140]',
            'group_code'  => 'required|in_list[' . implode(',', array_keys(self::GROUPS)) . ']',
            'sort_order'  => 'permit_empty|integer',
            'description' => 'permit_empty|max_length[500]',
        ], [
            'code' => [
                'required'   => 'Kode akad wajib diisi.',
                'alpha_dash' => 'Kode akad hanya boleh huruf, angka, strip (-), atau garis bawah (_).',
                'is_unique'  => 'Kode akad sudah digunakan.',
            ],
            'name' => ['required' => 'Nama akad wajib diisi.'],
        ]);

        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        $db = Database::connect();
        [$serviceIds, $serviceCodes, $legacyScope] = $this->resolveSubmittedServices(
            $db,
            $this->request->getPost('service_ids'),
            $this->request->getPost('service_code')
        );

        if ($serviceIds === []) {
            return redirect()->back()->withInput()->with('error', 'Pilih minimal satu layanan untuk akad ini.');
        }

        if ($data['code'] === 'ZAKAT_FITRAH' && $serviceCodes !== ['RAMADAN']) {
            return redirect()->back()->withInput()->with('error', 'Zakat Fitrah hanya tersedia pada layanan Amaliyah Ramadan, tidak boleh di ZISWAF.');
        }

        $id = (int) (new AkadItemModel())->insert([
            'code'            => $data['code'],
            'name'            => $data['name'],
            'group_code'      => $data['group_code'],
            'service_code'    => $legacyScope,
            'default_laz_bps' => $bps,
            'sort_order'      => $data['sort_order'],
            'description'     => $data['description'] !== '' ? $data['description'] : null,
            'is_active'       => 1,
        ], true);

        $this->syncAkadPivot($db, $id, $serviceIds);

        $this->audit->log('AKAD_CREATE', 'AKAD_ITEM', (string) $id, 'SUCCESS', 'Data akad baru ditambahkan', [
            'code'            => $data['code'],
            'group_code'      => $data['group_code'],
            'services'        => $serviceCodes,
            'default_laz_bps' => $bps,
        ], $this->auth->currentUser());

        return redirect()->to('/master/akad')->with('success', 'Akad "' . $data['name'] . '" berhasil ditambahkan.');
    }

    public function update(int $id)
    {
        $model = new AkadItemModel();
        $item  = $model->find($id);
        if ($item === null) {
            return redirect()->to('/master/akad')->with('error', 'Data akad tidak ditemukan.');
        }

        try {
            $bps = CollectionPolicy::parsePercentToBps($this->request->getPost('default_laz_percent') ?? '0');
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        $data = [
            'name'        => trim((string) ($this->request->getPost('name') ?? '')),
            'group_code'  => strtoupper(trim((string) ($this->request->getPost('group_code') ?? $item['group_code']))),
            'sort_order'  => (int) ($this->request->getPost('sort_order') ?? $item['sort_order']),
            'description' => trim((string) ($this->request->getPost('description') ?? '')),
        ];

        $validation = \Config\Services::validation();
        $validation->setRules([
            'name'        => 'required|min_length[2]|max_length[140]',
            'group_code'  => 'required|in_list[' . implode(',', array_keys(self::GROUPS)) . ']',
            'sort_order'  => 'permit_empty|integer',
            'description' => 'permit_empty|max_length[500]',
        ]);

        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        $db = Database::connect();
        [$serviceIds, $serviceCodes, $legacyScope] = $this->resolveSubmittedServices(
            $db,
            $this->request->getPost('service_ids'),
            $this->request->getPost('service_code') ?? $item['service_code']
        );

        if ($serviceIds === []) {
            return redirect()->back()->withInput()->with('error', 'Pilih minimal satu layanan untuk akad ini.');
        }

        if (strtoupper((string) ($item['code'] ?? '')) === 'ZAKAT_FITRAH' && $serviceCodes !== ['RAMADAN']) {
            return redirect()->back()->withInput()->with('error', 'Zakat Fitrah hanya tersedia pada layanan Amaliyah Ramadan, tidak boleh di ZISWAF.');
        }

        $model->update($id, [
            'name'            => $data['name'],
            'group_code'      => $data['group_code'],
            'service_code'    => $legacyScope,
            'default_laz_bps' => $bps,
            'sort_order'      => $data['sort_order'],
            'description'     => $data['description'] !== '' ? $data['description'] : null,
        ]);

        $this->syncAkadPivot($db, $id, $serviceIds);

        $this->audit->log('AKAD_UPDATE', 'AKAD_ITEM', (string) $id, 'SUCCESS', 'Data akad diperbarui', [
            'code'            => $item['code'],
            'services'        => $serviceCodes,
            'default_laz_bps' => $bps,
        ], $this->auth->currentUser());

        return redirect()->to('/master/akad')->with('success', 'Akad "' . $data['name'] . '" berhasil diperbarui.');
    }

    public function toggle(int $id)
    {
        $model = new AkadItemModel();
        $item  = $model->find($id);
        if ($item === null) {
            return redirect()->to('/master/akad')->with('error', 'Data akad tidak ditemukan.');
        }

        $next = (int) ($item['is_active'] ?? 0) === 1 ? 0 : 1;
        $model->update($id, ['is_active' => $next]);

        $this->audit->log('AKAD_TOGGLE', 'AKAD_ITEM', (string) $id, 'SUCCESS', 'Ubah status akad', [
            'code'      => $item['code'],
            'is_active' => $next,
        ], $this->auth->currentUser());

        return redirect()->to('/master/akad')->with('success', 'Status akad "' . $item['name'] . '" berhasil diubah.');
    }

    public function delete(int $id)
    {
        $model = new AkadItemModel();
        $item  = $model->find($id);
        if ($item === null) {
            return redirect()->to('/master/akad')->with('error', 'Data akad tidak ditemukan.');
        }

        $db       = Database::connect();
        $usedLine = $db->table('deposit_lines')
            ->groupStart()
                ->where('akad_item_id', $id)
                ->orWhere('item_code', (string) $item['code'])
            ->groupEnd()
            ->countAllResults();
        $usedCmp = $db->table('campaigns')->where('akad_item_id', $id)->countAllResults();

        if ($usedLine > 0 || $usedCmp > 0) {
            return redirect()->to('/master/akad')->with('error', 'Akad tidak dapat dihapus karena sudah dipakai pada transaksi atau campaign. Gunakan tombol Nonaktifkan.');
        }

        if ($db->tableExists('service_akad_items')) {
            $db->table('service_akad_items')->where('akad_item_id', $id)->delete();
        }
        $model->delete($id);
        $this->audit->log('AKAD_DELETE', 'AKAD_ITEM', (string) $id, 'SUCCESS', 'Data akad dihapus', [
            'code' => $item['code'],
        ], $this->auth->currentUser());

        return redirect()->to('/master/akad')->with('success', 'Akad "' . $item['name'] . '" berhasil dihapus.');
    }

    /**
     * Resolve selected service IDs from either multi-checkbox `service_ids[]` or legacy `service_code`.
     *
     * @return array{0: list<int>, 1: list<string>, 2: string} [serviceIds, serviceCodes, legacyScope]
     */
    private function resolveSubmittedServices($db, mixed $rawIds, mixed $rawScope): array
    {
        $allServices = $db->tableExists('services')
            ? $db->table('services')->select('id, code')->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->get()->getResultArray()
            : [];
        $byId   = [];
        $byCode = [];
        foreach ($allServices as $s) {
            $sid          = (int) $s['id'];
            $code         = strtoupper((string) $s['code']);
            $byId[$sid]   = $code;
            $byCode[$code] = $sid;
        }

        $selectedIds = [];
        if (is_array($rawIds) && $rawIds !== []) {
            foreach ($rawIds as $v) {
                $sid = (int) $v;
                if (isset($byId[$sid])) {
                    $selectedIds[$sid] = true;
                }
            }
        } else {
            $scope = strtoupper(trim((string) ($rawScope ?? '')));
            if ($scope === 'ALL') {
                foreach (['ZISWAF', 'RAMADAN'] as $c) {
                    if (isset($byCode[$c])) {
                        $selectedIds[$byCode[$c]] = true;
                    }
                }
            } elseif ($scope !== '' && isset($byCode[$scope])) {
                $selectedIds[$byCode[$scope]] = true;
            }
        }

        $ids   = array_keys($selectedIds);
        $codes = array_values(array_map(static fn (int $sid): string => $byId[$sid], $ids));
        sort($codes);

        if ($codes === ['RAMADAN', 'ZISWAF']) {
            $legacyScope = 'ALL';
        } elseif (count($codes) === 1) {
            $legacyScope = $codes[0];
        } else {
            $legacyScope = $codes[0] ?? 'ALL';
        }

        return [$ids, $codes, $legacyScope];
    }

    /**
     * @param list<int> $serviceIds
     */
    private function syncAkadPivot($db, int $akadId, array $serviceIds): void
    {
        if (! $db->tableExists('service_akad_items')) {
            return;
        }
        $db->table('service_akad_items')->where('akad_item_id', $akadId)->delete();
        $now = gmdate('Y-m-d H:i:s');
        foreach ($serviceIds as $sid) {
            $db->table('service_akad_items')->insert([
                'service_id'   => $sid,
                'akad_item_id' => $akadId,
                'created_at'   => $now,
            ]);
        }
    }
}
