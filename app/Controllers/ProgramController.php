<?php

namespace App\Controllers;

use App\Libraries\FinancialCalculator;
use App\Libraries\CollectionPolicy;
use App\Models\AkadRuleModel;
use App\Models\PeriodModel;
use App\Models\ServiceModel;
use Config\Database;

class ProgramController extends BaseController
{
    public function index()
    {
        $services = (new ServiceModel())
            ->orderBy('is_active', 'DESC')
            ->orderBy('sort_order', 'ASC')
            ->orderBy('name', 'ASC')
            ->findAll();

        $target = null;
        foreach ($services as $srv) {
            if (strtoupper((string) $srv['code']) === 'ZISWAF') {
                $target = $srv;
                break;
            }
        }
        $target ??= $services[0] ?? null;

        if ($target === null) {
            return redirect()->to('/master/layanan');
        }

        return redirect()->to($this->programPath((string) $target['code']));
    }

    public function showProgram(string $slug)
    {
        $normalized = strtoupper(trim($slug));
        if ($normalized === 'RAMADHAN') {
            $normalized = 'RAMADAN';
        }
        if (! $this->request->getGet('period') && isset(CollectionPolicy::SERVICES[$normalized])) {
            $service = (new ServiceModel())->where('code', $normalized)->first();
            $archive = $service ? (new PeriodModel())->where('service_id', $service['id'])
                ->orderBy('starts_at', 'DESC')->findAll() : [];
            return $this->renderView('collections/services', [
                'pageTitle' => 'Pengaturan Layanan', 'activeMenu' => 'services',
                'canManage' => $this->auth->hasPermission('programs.manage'),
                'code' => $normalized, 'service' => $service, 'archive' => $archive, 'active' => CollectionPolicy::activeServices(),
            ]);
        }
        $db = Database::connect();
        $services = $db->table('services s')
            ->select('s.*, COUNT(p.id) AS period_count')
            ->join('periods p', 'p.service_id = s.id', 'left')
            ->groupBy('s.id')
            ->orderBy('s.sort_order', 'ASC')
            ->orderBy('s.name', 'ASC')
            ->get()
            ->getResultArray();

        $activeService = null;
        foreach ($services as $srv) {
            if (strtoupper((string) $srv['code']) === $normalized) {
                $activeService = $srv;
                break;
            }
        }

        if ($activeService === null) {
            return redirect()->to('/program')->with('error', 'Program yang diminta tidak ditemukan.');
        }

        $periods = $db->table('periods p')
            ->select('p.*, COUNT(a.id) AS akad_count')
            ->join('akad_rules a', 'a.period_id = p.id', 'left')
            ->where('p.service_id', (int) $activeService['id'])
            ->groupBy('p.id')
            ->orderBy("CASE WHEN p.status = 'OPEN' THEN 0 WHEN p.status = 'DRAFT' THEN 1 WHEN p.status = 'CLOSED' THEN 2 ELSE 3 END", 'ASC', false)
            ->orderBy('p.gregorian_year', 'DESC')
            ->orderBy('p.starts_at', 'DESC')
            ->get()
            ->getResultArray();

        $requestedPeriodId = (int) ($this->request->getGet('period') ?? 0);
        $selectedPeriod    = null;
        if ($requestedPeriodId > 0) {
            foreach ($periods as $p) {
                if ((int) $p['id'] === $requestedPeriodId) {
                    $selectedPeriod = $p;
                    break;
                }
            }
        }
        $selectedPeriod ??= $periods[0] ?? null;

        $rules = [];
        if ($selectedPeriod !== null) {
            $rules = (new AkadRuleModel())
                ->where('period_id', (int) $selectedPeriod['id'])
                ->orderBy("CASE WHEN status = 'APPROVED' THEN 0 WHEN status = 'DRAFT' THEN 1 ELSE 2 END", 'ASC', false)
                ->orderBy('akad_code', 'ASC')
                ->orderBy('version', 'DESC')
                ->findAll();
        }

        $openPeriodsCount    = 0;
        $approvedRulesCount  = 0;
        $returnRequiredCount = 0;
        foreach ($periods as $p) {
            if (($p['status'] ?? '') === 'OPEN') {
                $openPeriodsCount++;
            }
        }
        foreach ($rules as $r) {
            if (($r['status'] ?? '') === 'APPROVED') {
                $approvedRulesCount++;
                if ((int) ($r['requires_return_account'] ?? 0) === 1) {
                    $returnRequiredCount++;
                }
            }
        }

        $displayMeta = $this->programDisplayMeta((string) $activeService['code'], (string) $activeService['name']);

        return $this->renderView('master/program', [
            'pageTitle'      => 'Program ' . $displayMeta['label'],
            'activeMenu'     => 'services',
            'services'       => $services,
            'activeService'  => $activeService,
            'displayMeta'    => $displayMeta,
            'periods'        => $periods,
            'selectedPeriod' => $selectedPeriod,
            'rules'          => $rules,
            'summary'        => [
                'periods_total'    => count($periods),
                'periods_open'     => $openPeriodsCount,
                'rules_approved'   => $approvedRulesCount,
                'rules_total'      => count($rules),
                'return_required'  => $returnRequiredCount,
            ],
            'canManage'      => false,
            'canApprove'     => false,
        ]);
    }

    public function services(): string
    {
        $db = Database::connect();
        $services = $db->table('services s')
            ->select('s.*, COUNT(p.id) AS period_count')
            ->join('periods p', 'p.service_id = s.id', 'left')
            ->groupBy('s.id')
            ->orderBy('s.sort_order', 'ASC')
            ->orderBy('s.name', 'ASC')
            ->get()
            ->getResultArray();

        $activeCount = 0;
        foreach ($services as $s) {
            if ((int) ($s['is_active'] ?? 0) === 1) {
                $activeCount++;
            }
        }

        return $this->renderView('master/services', [
            'pageTitle'   => 'Kelola Program',
            'activeMenu'  => 'services',
            'services'    => $services,
            'activeCount' => $activeCount,
            'canManage'   => $this->auth->hasPermission('programs.manage'),
        ]);
    }

    public function storeService()
    {
        $rules = [
            'code'        => 'required|min_length[2]|max_length[40]|alpha_dash|is_unique[services.code]',
            'name'        => 'required|min_length[2]|max_length[120]',
            'description' => 'permit_empty|max_length[500]',
            'sort_order'  => 'permit_empty|integer',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $code = strtoupper(trim((string) $this->request->getPost('code')));
        $id   = (new ServiceModel())->insert([
            'code'        => $code,
            'name'        => trim((string) $this->request->getPost('name')),
            'description' => trim((string) $this->request->getPost('description')) ?: null,
            'is_active'   => 1,
            'sort_order'  => (int) ($this->request->getPost('sort_order') ?? 100),
        ], true);

        $this->audit->log('SERVICE_CREATE', 'SERVICE', (string) $id, 'SUCCESS', 'Program baru ditambahkan', ['code' => $code], $this->auth->currentUser());
        return redirect()->to('/master/layanan')->with('success', 'Program ' . $code . ' berhasil ditambahkan.');
    }

    public function updateService(int $id)
    {
        $model   = new ServiceModel();
        $service = $model->find($id);
        if ($service === null) {
            return redirect()->to('/master/layanan')->with('error', 'Program tidak ditemukan.');
        }

        $rules = [
            'name'        => 'required|min_length[2]|max_length[120]',
            'description' => 'permit_empty|max_length[500]',
            'sort_order'  => 'permit_empty|integer',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $payload = [
            'name'        => trim((string) $this->request->getPost('name')),
            'description' => trim((string) $this->request->getPost('description')) ?: null,
            'sort_order'  => (int) ($this->request->getPost('sort_order') ?? $service['sort_order'] ?? 100),
        ];
        $model->update($id, $payload);

        $this->audit->log(
            'SERVICE_UPDATE',
            'SERVICE',
            (string) $id,
            'SUCCESS',
            'Program diperbarui',
            ['code' => $service['code'], 'name' => $payload['name']],
            $this->auth->currentUser()
        );

        return redirect()->to('/master/layanan')->with('success', 'Program ' . $service['code'] . ' berhasil diperbarui.');
    }

    public function toggleService(int $id)
    {
        $model   = new ServiceModel();
        $service = $model->find($id);
        if ($service === null) {
            return redirect()->to('/master/layanan')->with('error', 'Program tidak ditemukan.');
        }

        $next = (int) $service['is_active'] === 1 ? 0 : 1;
        $model->update($id, ['is_active' => $next]);

        $this->audit->log('SERVICE_TOGGLE', 'SERVICE', (string) $id, 'SUCCESS', 'Ubah status program', ['code' => $service['code'], 'is_active' => $next], $this->auth->currentUser());
        return redirect()->to($this->programPath($service['code']))->with('success', 'Status layanan ' . $service['code'] . ' diperbarui.');
    }

    public function periods()
    {
        return $this->index();
    }

    public function storePeriod()
    {
        $rules = [
            'code'           => 'required|min_length[3]|max_length[50]|alpha_dash|is_unique[periods.code]',
            'service_id'     => 'required|is_natural_no_zero',
            'name'           => 'required|min_length[3]|max_length[150]',
            'hijri_label'    => 'permit_empty|max_length[40]',
            'gregorian_year' => 'required|integer|greater_than_equal_to[2020]|less_than_equal_to[2100]',
            'starts_at'      => 'required|valid_date[Y-m-d]',
            'ends_at'        => 'required|valid_date[Y-m-d]',
            'closing_at'     => 'permit_empty|valid_date[Y-m-d]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $serviceId = (int) $this->request->getPost('service_id');
        $service   = (new ServiceModel())->find($serviceId);
        if ($service === null) {
            return redirect()->back()->withInput()->with('error', 'Program tidak valid.');
        }

        $start = (string) $this->request->getPost('starts_at');
        $end   = (string) $this->request->getPost('ends_at');
        if ($end < $start) {
            return redirect()->back()->withInput()->with('error', 'Tanggal akhir periode tidak boleh lebih awal dari tanggal mulai.');
        }

        $code = strtoupper(trim((string) $this->request->getPost('code')));
        $id   = (new PeriodModel())->insert([
            'code'           => $code,
            'service_id'     => $serviceId,
            'name'           => trim((string) $this->request->getPost('name')),
            'hijri_label'    => trim((string) $this->request->getPost('hijri_label')) ?: null,
            'gregorian_year' => (int) $this->request->getPost('gregorian_year'),
            'starts_at'      => $start,
            'ends_at'        => $end,
            'closing_at'     => trim((string) $this->request->getPost('closing_at')) ?: null,
            'timezone'       => 'Asia/Jakarta',
            'status'         => 'DRAFT',
            'created_by'     => $this->auth->currentUser()['id'],
        ], true);

        $this->audit->log('PERIOD_CREATE', 'PERIOD', (string) $id, 'SUCCESS', 'Periode baru dibuat', ['code' => $code, 'service_code' => $service['code']], $this->auth->currentUser());

        return redirect()
            ->to($this->programPath((string) $service['code'], (int) $id))
            ->with('success', 'Periode ' . $code . ' dibuat sebagai Draf. Tambahkan layanan/akad di bawah ini sebelum membuka periode.');
    }

    public function updatePeriod(int $id)
    {
        $model  = new PeriodModel();
        $period = $model->find($id);
        if ($period === null) {
            return redirect()->to('/program')->with('error', 'Periode tidak ditemukan.');
        }

        $service = (new ServiceModel())->find((int) $period['service_id']);
        $rules   = [
            'name'           => 'required|min_length[3]|max_length[150]',
            'hijri_label'    => 'permit_empty|max_length[40]',
            'gregorian_year' => 'required|integer|greater_than_equal_to[2020]|less_than_equal_to[2100]',
            'starts_at'      => 'required|valid_date[Y-m-d]',
            'ends_at'        => 'required|valid_date[Y-m-d]',
            'closing_at'     => 'permit_empty|valid_date[Y-m-d]',
            'status'         => 'permit_empty|in_list[DRAFT,OPEN,CLOSED,ARCHIVED]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $start = (string) $this->request->getPost('starts_at');
        $end   = (string) $this->request->getPost('ends_at');
        if ($end < $start) {
            return redirect()->back()->withInput()->with('error', 'Tanggal akhir periode tidak boleh lebih awal dari tanggal mulai.');
        }

        $status  = strtoupper(trim((string) ($this->request->getPost('status') ?? $period['status'])));
        $payload = [
            'name'           => trim((string) $this->request->getPost('name')),
            'hijri_label'    => trim((string) $this->request->getPost('hijri_label')) ?: null,
            'gregorian_year' => (int) $this->request->getPost('gregorian_year'),
            'starts_at'      => $start,
            'ends_at'        => $end,
            'closing_at'     => trim((string) $this->request->getPost('closing_at')) ?: null,
            'status'         => in_array($status, ['DRAFT', 'OPEN', 'CLOSED', 'ARCHIVED'], true) ? $status : $period['status'],
        ];
        $model->update($id, $payload);

        $this->audit->log(
            'PERIOD_UPDATE',
            'PERIOD',
            (string) $id,
            'SUCCESS',
            'Periode diperbarui',
            ['code' => $period['code'], 'status' => $payload['status']],
            $this->auth->currentUser()
        );

        return redirect()
            ->to($this->programPath((string) ($service['code'] ?? 'ZISWAF'), $id))
            ->with('success', 'Periode ' . $period['code'] . ' berhasil diperbarui.');
    }

    public function updatePeriodStatus(int $id)
    {
        $model  = new PeriodModel();
        $period = $model->find($id);
        if ($period === null) {
            return redirect()->to('/program')->with('error', 'Periode tidak ditemukan.');
        }

        $status = strtoupper(trim((string) $this->request->getPost('status')));
        if (! in_array($status, ['DRAFT', 'OPEN', 'CLOSED', 'ARCHIVED'], true)) {
            return redirect()->back()->with('error', 'Status periode tidak valid.');
        }

        $model->update($id, ['status' => $status]);
        $this->audit->log('PERIOD_STATUS', 'PERIOD', (string) $id, 'SUCCESS', 'Perubahan status periode', ['from' => $period['status'], 'to' => $status], $this->auth->currentUser());

        $service = (new ServiceModel())->find((int) $period['service_id']);
        return redirect()
            ->to($this->programPath((string) ($service['code'] ?? 'ZISWAF'), $id))
            ->with('success', 'Status periode ' . $period['code'] . ' diperbarui.');
    }

    public function akads(int $periodId)
    {
        $db     = Database::connect();
        $period = $db->table('periods p')
            ->select('p.id, s.code AS service_code')
            ->join('services s', 's.id = p.service_id')
            ->where('p.id', $periodId)
            ->get()
            ->getRowArray();

        if ($period === null) {
            return redirect()->to('/program')->with('error', 'Periode tidak ditemukan.');
        }

        return redirect()->to($this->programPath((string) $period['service_code'], (int) $period['id']));
    }

    public function storeAkad(int $periodId)
    {
        $period = (new PeriodModel())->find($periodId);
        if ($period === null) {
            return redirect()->to('/program')->with('error', 'Periode tidak ditemukan.');
        }

        $rules = [
            'akad_code'      => 'required|min_length[2]|max_length[50]|alpha_dash',
            'akad_name'      => 'required|min_length[2]|max_length[140]',
            'effective_from' => 'required|valid_date[Y-m-d]',
            'policy_ref'     => 'permit_empty|max_length[255]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $bps = $this->resolveBpsFromRequest();
        if ($bps === null) {
            return redirect()->back()->withInput()->with('error', 'Porsi LAZ harus berupa angka 0 sampai 100 (maksimal 2 angka desimal, mis. 12,5).');
        }

        $akadCode = strtoupper(trim((string) $this->request->getPost('akad_code')));
        $model    = new AkadRuleModel();
        $latest   = $model->where('period_id', $periodId)->where('akad_code', $akadCode)->orderBy('version', 'DESC')->first();
        $version  = $latest ? ((int) $latest['version'] + 1) : 1;

        $id = $model->insert([
            'period_id'               => $periodId,
            'akad_code'               => $akadCode,
            'akad_name'               => trim((string) $this->request->getPost('akad_name')),
            'default_laz_bps'         => $bps,
            'allow_admin_override'    => $this->request->getPost('allow_admin_override') ? 1 : 0,
            'requires_return_account' => $this->request->getPost('requires_return_account') ? 1 : 0,
            'version'                 => $version,
            'effective_from'          => (string) $this->request->getPost('effective_from'),
            'policy_ref'              => trim((string) $this->request->getPost('policy_ref')) ?: null,
            'status'                  => 'DRAFT',
            'created_by'              => $this->auth->currentUser()['id'],
        ], true);

        $service = (new ServiceModel())->find((int) $period['service_id']);
        $this->audit->log(
            'AKAD_RULE_CREATE',
            'AKAD_RULE',
            (string) $id,
            'SUCCESS',
            'Versi layanan/akad baru',
            ['akad_code' => $akadCode, 'version' => $version, 'bps' => $bps],
            $this->auth->currentUser()
        );

        return redirect()
            ->to($this->programPath((string) ($service['code'] ?? 'ZISWAF'), $periodId))
            ->with('success', 'Layanan ' . $akadCode . ' (v' . $version . ') tersimpan sebagai Draf. Klik Sahkan untuk mengaktifkannya.');
    }

    public function updateAkad(int $id)
    {
        $model = new AkadRuleModel();
        $rule  = $model->find($id);
        if ($rule === null) {
            return redirect()->to('/program')->with('error', 'Layanan/akad tidak ditemukan.');
        }

        $period  = (new PeriodModel())->find((int) $rule['period_id']);
        $service = $period ? (new ServiceModel())->find((int) $period['service_id']) : null;

        $rules = [
            'akad_name'      => 'required|min_length[2]|max_length[140]',
            'effective_from' => 'required|valid_date[Y-m-d]',
            'policy_ref'     => 'permit_empty|max_length[255]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $bps = $this->resolveBpsFromRequest();
        if ($bps === null) {
            return redirect()->back()->withInput()->with('error', 'Porsi LAZ harus berupa angka 0 sampai 100 (maksimal 2 angka desimal, mis. 12,5).');
        }

        $payload = [
            'akad_name'               => trim((string) $this->request->getPost('akad_name')),
            'default_laz_bps'         => $bps,
            'allow_admin_override'    => $this->request->getPost('allow_admin_override') ? 1 : 0,
            'requires_return_account' => $this->request->getPost('requires_return_account') ? 1 : 0,
            'effective_from'          => (string) $this->request->getPost('effective_from'),
            'policy_ref'              => trim((string) $this->request->getPost('policy_ref')) ?: null,
        ];
        $model->update($id, $payload);

        $this->audit->log(
            'AKAD_RULE_UPDATE',
            'AKAD_RULE',
            (string) $id,
            'SUCCESS',
            'Layanan/akad diperbarui',
            [
                'akad_code'  => $rule['akad_code'],
                'before_bps' => (int) $rule['default_laz_bps'],
                'after_bps'  => $bps,
                'after_name' => $payload['akad_name'],
            ],
            $this->auth->currentUser()
        );

        return redirect()
            ->to($this->programPath((string) ($service['code'] ?? 'ZISWAF'), (int) $rule['period_id']))
            ->with('success', 'Layanan ' . $payload['akad_name'] . ' berhasil diperbarui.');
    }

    public function updateAkadStatus(int $id)
    {
        $model = new AkadRuleModel();
        $rule  = $model->find($id);
        if ($rule === null) {
            return redirect()->to('/program')->with('error', 'Layanan/akad tidak ditemukan.');
        }

        $status = strtoupper(trim((string) $this->request->getPost('status')));
        if (! in_array($status, ['DRAFT', 'APPROVED', 'REVOKED'], true)) {
            return redirect()->back()->with('error', 'Status layanan/akad tidak valid.');
        }

        $actor  = $this->auth->currentUser();
        $update = ['status' => $status];
        if ($status === 'APPROVED') {
            $update['approved_by'] = $actor['id'];
        }
        $model->update($id, $update);

        $period  = (new PeriodModel())->find((int) $rule['period_id']);
        $service = $period ? (new ServiceModel())->find((int) $period['service_id']) : null;

        $this->audit->log(
            'AKAD_RULE_STATUS',
            'AKAD_RULE',
            (string) $id,
            'SUCCESS',
            'Status layanan/akad diperbarui',
            ['akad_code' => $rule['akad_code'], 'to' => $status],
            $actor
        );

        return redirect()
            ->to($this->programPath((string) ($service['code'] ?? 'ZISWAF'), (int) $rule['period_id']))
            ->with('success', 'Status layanan ' . $rule['akad_name'] . ' diperbarui.');
    }

    private function resolveBpsFromRequest(): ?int
    {
        $percentRaw = trim((string) ($this->request->getPost('default_laz_percent') ?? ''));
        if ($percentRaw !== '') {
            return FinancialCalculator::parsePercentToBps($percentRaw);
        }

        $bpsRaw = trim((string) ($this->request->getPost('default_laz_bps') ?? ''));
        if ($bpsRaw === '' || ! ctype_digit($bpsRaw)) {
            return null;
        }
        $bps = (int) $bpsRaw;

        return ($bps >= 0 && $bps <= FinancialCalculator::MAX_BPS) ? $bps : null;
    }

    private function programPath(string $serviceCode, ?int $periodId = null): string
    {
        $slug = strtolower(trim($serviceCode));
        $url  = site_url('program/' . $slug);
        if ($periodId !== null && $periodId > 0) {
            $url .= '?period=' . $periodId;
        }

        return $url;
    }

    /**
     * @return array{label: string, short: string, icon: string, menu_key: string, sample_code: string, sample_period: string, sample_service: string}
     */
    private function programDisplayMeta(string $code, string $dbName): array
    {
        $upper = strtoupper(trim($code));
        $year  = (int) date('Y') + 1;

        return match ($upper) {
            'ZISWAF' => [
                'label'          => 'ZISWAF',
                'short'          => 'ZISWAF',
                'icon'           => 'volunteer_activism',
                'menu_key'       => 'prog_ziswaf',
                'sample_code'    => 'ZISWAF-' . $year,
                'sample_period'  => 'ZISWAF Reguler ' . $year,
                'sample_service' => 'Zakat Profesi',
            ],
            'RAMADAN' => [
                'label'          => 'Amaliyah Ramadhan',
                'short'          => 'Ramadhan',
                'icon'           => 'nights_stay',
                'menu_key'       => 'prog_ramadan',
                'sample_code'    => 'RAMADAN-1448H',
                'sample_period'  => 'Amaliyah Ramadhan 1448 H',
                'sample_service' => 'Zakat Fitrah',
            ],
            'QURBAN' => [
                'label'          => 'Amaliyah Qurban',
                'short'          => 'Qurban',
                'icon'           => 'event_available',
                'menu_key'       => 'prog_qurban',
                'sample_code'    => 'QURBAN-1448H',
                'sample_period'  => 'Amaliyah Qurban 1448 H',
                'sample_service' => 'Qurban Kolektif',
            ],
            default => [
                'label'          => $dbName,
                'short'          => $dbName,
                'icon'           => 'category',
                'menu_key'       => 'prog_ziswaf',
                'sample_code'    => $upper . '-' . $year,
                'sample_period'  => $dbName . ' ' . $year,
                'sample_service' => 'Layanan Baru',
            ],
        };
    }
}
