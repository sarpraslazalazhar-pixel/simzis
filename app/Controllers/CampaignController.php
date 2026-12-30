<?php

namespace App\Controllers;

use App\Libraries\AlAzharPeduliCampaignSyncService;
use App\Libraries\CollectionPolicy;
use App\Models\AkadItemModel;
use App\Models\CampaignModel;
use Config\Database;

class CampaignController extends BaseController
{
    public const STATUSES = [
        'DRAFT'  => 'Draf',
        'ACTIVE' => 'Aktif',
        'CLOSED' => 'Ditutup',
    ];

    public function index(): string
    {
        $db       = Database::connect();
        $services = CollectionPolicy::serviceLabels(false);

        $q       = trim((string) ($this->request->getGet('q') ?? ''));
        $status  = strtoupper(trim((string) ($this->request->getGet('status') ?? '')));
        $group   = strtoupper(trim((string) ($this->request->getGet('akad_group') ?? '')));
        $svcFlt  = strtoupper(trim((string) ($this->request->getGet('service_code') ?? '')));
        $allowed = $this->auth->accessibleUnitIds('collections.read');

        if (! isset(self::STATUSES[$status])) {
            $status = '';
        }
        if (! isset(AkadController::GROUPS[$group])) {
            $group = '';
        }
        if ($svcFlt !== '' && $svcFlt !== 'ALL' && ! isset($services[$svcFlt])) {
            $svcFlt = '';
        }

        $builder = $db->table('campaigns c')
            ->select('c.*, ai.name AS akad_item_name')
            ->join('akad_items ai', 'ai.id = c.akad_item_id', 'left')
            ->orderBy("CASE WHEN c.status = 'ACTIVE' THEN 0 WHEN c.status = 'DRAFT' THEN 1 ELSE 2 END", 'ASC', false)
            ->orderBy('c.created_at', 'DESC');

        if ($status !== '') {
            $builder->where('c.status', $status);
        }
        if ($group !== '') {
            $builder->where('c.akad_group', $group);
        }
        if ($svcFlt === 'ALL') {
            $builder->groupStart()
                ->where('c.service_code', null)
                ->orWhere('c.service_code', '')
            ->groupEnd();
        } elseif ($svcFlt !== '') {
            $builder->where('c.service_code', $svcFlt);
        }
        if ($q !== '') {
            $builder->groupStart()
                ->like('c.code', $q)
                ->orLike('c.name', $q)
                ->orLike('c.description', $q)
                ->orLike('c.external_category', $q)
            ->groupEnd();
        }

        $campaigns = $builder->get()->getResultArray();

        // Real-time approved MPZ realization per campaign (per akad line, with safe legacy fallback).
        $realizedMap = [];
        $txIdSets    = [];
        if ($allowed === null || $allowed !== []) {
            $hasLineCamp = $db->tableExists('deposit_lines') && $db->fieldExists('campaign_id', 'deposit_lines');
            if ($hasLineCamp) {
                $lineQ = $db->table('deposit_lines dl')
                    ->select('dl.campaign_id, dl.deposit_id, dl.amount_rp')
                    ->join('deposits d', 'd.id = dl.deposit_id')
                    ->join('mpz_units u', 'u.id = d.unit_id')
                    ->where('u.deleted_at', null)
                    ->where('d.status', 'APPROVED')
                    ->where('dl.campaign_id IS NOT NULL', null, false);
                if (is_array($allowed)) {
                    $lineQ->whereIn('d.unit_id', $allowed);
                }
                foreach ($lineQ->get()->getResultArray() as $lr) {
                    $cid               = (int) $lr['campaign_id'];
                    $did               = (int) $lr['deposit_id'];
                    $realizedMap[$cid] = ($realizedMap[$cid] ?? 0) + (int) $lr['amount_rp'];
                    $txIdSets[$cid][$did] = true;
                }
            }

            // Fallback for any legacy deposits that only stored deposits.campaign_id without line campaign_id
            if ($db->fieldExists('campaign_id', 'deposits')) {
                $dlTable = $db->prefixTable('deposit_lines');
                $legQ    = $db->table('deposits d')
                    ->select('d.id, d.campaign_id, d.amount_rp')
                    ->join('mpz_units u', 'u.id = d.unit_id')
                    ->where('u.deleted_at', null)
                    ->where('d.status', 'APPROVED')
                    ->where('d.campaign_id IS NOT NULL', null, false);
                if ($hasLineCamp) {
                    $legQ->where("NOT EXISTS (SELECT 1 FROM {$dlTable} dl2 WHERE dl2.deposit_id = d.id AND dl2.campaign_id IS NOT NULL)", null, false);
                }
                if (is_array($allowed)) {
                    $legQ->whereIn('d.unit_id', $allowed);
                }
                foreach ($legQ->get()->getResultArray() as $dr) {
                    $cid               = (int) $dr['campaign_id'];
                    $did               = (int) $dr['id'];
                    $realizedMap[$cid] = ($realizedMap[$cid] ?? 0) + (int) $dr['amount_rp'];
                    $txIdSets[$cid][$did] = true;
                }
            }
        }

        foreach ($campaigns as &$c) {
            $cid              = (int) $c['id'];
            $c['realized_rp'] = $realizedMap[$cid] ?? 0;
            $c['tx_count']    = isset($txIdSets[$cid]) ? count($txIdSets[$cid]) : 0;
        }
        unset($c);

        $hasSourceCol = $db->fieldExists('source', 'campaigns');
        $allSelect    = $hasSourceCol ? 'status, source' : 'status';
        $all          = $db->table('campaigns')->select($allSelect)->get()->getResultArray();
        $stats        = [
            'total'        => count($all),
            'active'       => 0,
            'synced'       => 0,
            'realized_sum' => array_sum($realizedMap),
        ];
        foreach ($all as $row) {
            if (($row['status'] ?? '') === 'ACTIVE') {
                $stats['active']++;
            }
            if (($row['source'] ?? 'LOCAL') === 'ALAZHAR_PEDULI') {
                $stats['synced']++;
            }
        }

        $akadItems = (new AkadItemModel())->where('is_active', 1)->orderBy('sort_order', 'ASC')->findAll();

        return $this->renderView('master/campaigns', [
            'pageTitle'  => 'Data Campaign',
            'activeMenu' => 'campaign',
            'campaigns'  => $campaigns,
            'groups'     => AkadController::GROUPS,
            'statuses'   => self::STATUSES,
            'services'   => $services,
            'akadItems'  => $akadItems,
            'stats'      => $stats,
            'canManage'  => $this->auth->hasPermission('campaigns.manage'),
            'filters'    => [
                'q'            => $q,
                'status'       => $status,
                'akad_group'   => $group,
                'service_code' => $svcFlt,
            ],
        ]);
    }

    public function syncPortal()
    {
        try {
            $summary = (new AlAzharPeduliCampaignSyncService($this->audit, $this->auth->currentUser()))->sync();
        } catch (\Throwable $e) {
            return redirect()->to('/master/campaign')->with('error', $e->getMessage());
        }

        $msg = sprintf(
            'Sinkronisasi dari Al Azhar Peduli selesai: %d campaign ditemukan (%d baru ditambahkan, %d diperbarui).',
            $summary['fetched'],
            $summary['created'],
            $summary['updated']
        );

        return redirect()->to('/master/campaign')->with('success', $msg);
    }

    public function store()
    {
        $validServices = array_keys(CollectionPolicy::serviceLabels(false));
        $data          = [
            'code'         => strtoupper(trim((string) ($this->request->getPost('code') ?? ''))),
            'name'         => trim((string) ($this->request->getPost('name') ?? '')),
            'akad_group'   => strtoupper(trim((string) ($this->request->getPost('akad_group') ?? ''))),
            'akad_item_id' => (int) ($this->request->getPost('akad_item_id') ?? 0),
            'service_code' => strtoupper(trim((string) ($this->request->getPost('service_code') ?? ''))),
            'starts_at'    => trim((string) ($this->request->getPost('starts_at') ?? '')),
            'ends_at'      => trim((string) ($this->request->getPost('ends_at') ?? '')),
            'status'       => strtoupper(trim((string) ($this->request->getPost('status') ?? 'ACTIVE'))),
            'description'  => trim((string) ($this->request->getPost('description') ?? '')),
        ];

        $validation = \Config\Services::validation();
        $validation->setRules([
            'code'         => 'required|min_length[2]|max_length[50]|alpha_dash|is_unique[campaigns.code]',
            'name'         => 'required|min_length[3]|max_length[160]',
            'akad_group'   => 'permit_empty|in_list[' . implode(',', array_keys(AkadController::GROUPS)) . ']',
            'service_code' => 'permit_empty|in_list[' . implode(',', $validServices) . ']',
            'starts_at'    => 'permit_empty|valid_date[Y-m-d]',
            'ends_at'      => 'permit_empty|valid_date[Y-m-d]',
            'status'       => 'required|in_list[DRAFT,ACTIVE,CLOSED]',
            'description'  => 'permit_empty|max_length[1000]',
        ], [
            'code' => [
                'required'   => 'Kode campaign wajib diisi.',
                'alpha_dash' => 'Kode campaign hanya boleh huruf, angka, strip (-), atau garis bawah (_).',
                'is_unique'  => 'Kode campaign sudah digunakan.',
            ],
            'name' => ['required' => 'Nama campaign wajib diisi.'],
        ]);

        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }
        if ($data['starts_at'] !== '' && $data['ends_at'] !== '' && $data['ends_at'] < $data['starts_at']) {
            return redirect()->back()->withInput()->with('error', 'Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }

        $actor   = $this->auth->currentUser();
        $payload = [
            'code'             => $data['code'],
            'name'             => $data['name'],
            'akad_group'       => $data['akad_group'] !== '' ? $data['akad_group'] : null,
            'akad_item_id'     => $data['akad_item_id'] > 0 ? $data['akad_item_id'] : null,
            'service_code'     => $data['service_code'] !== '' ? $data['service_code'] : null,
            'target_amount_rp' => null,
            'starts_at'        => $data['starts_at'] !== '' ? $data['starts_at'] : null,
            'ends_at'          => $data['ends_at'] !== '' ? $data['ends_at'] : null,
            'description'      => $data['description'] !== '' ? $data['description'] : null,
            'status'           => $data['status'],
            'created_by'       => (int) ($actor['id'] ?? 0) ?: null,
        ];
        if (Database::connect()->fieldExists('source', 'campaigns')) {
            $payload['source'] = 'LOCAL';
        }

        $id = (new CampaignModel())->insert($payload, true);

        $this->audit->log('CAMPAIGN_CREATE', 'CAMPAIGN', (string) $id, 'SUCCESS', 'Campaign baru ditambahkan', [
            'code'         => $data['code'],
            'name'         => $data['name'],
            'service_code' => $payload['service_code'],
        ], $actor);

        return redirect()->to('/master/campaign')->with('success', 'Campaign "' . $data['name'] . '" berhasil ditambahkan.');
    }

    public function update(int $id)
    {
        $model    = new CampaignModel();
        $campaign = $model->find($id);
        if ($campaign === null) {
            return redirect()->to('/master/campaign')->with('error', 'Data campaign tidak ditemukan.');
        }

        $validServices = array_keys(CollectionPolicy::serviceLabels(false));
        $data          = [
            'code'         => strtoupper(trim((string) ($this->request->getPost('code') ?? $campaign['code']))),
            'name'         => trim((string) ($this->request->getPost('name') ?? '')),
            'akad_group'   => strtoupper(trim((string) ($this->request->getPost('akad_group') ?? ''))),
            'akad_item_id' => (int) ($this->request->getPost('akad_item_id') ?? 0),
            'service_code' => strtoupper(trim((string) ($this->request->getPost('service_code') ?? ''))),
            'starts_at'    => trim((string) ($this->request->getPost('starts_at') ?? '')),
            'ends_at'      => trim((string) ($this->request->getPost('ends_at') ?? '')),
            'status'       => strtoupper(trim((string) ($this->request->getPost('status') ?? $campaign['status']))),
            'description'  => trim((string) ($this->request->getPost('description') ?? '')),
        ];

        $validation = \Config\Services::validation();
        $validation->setRules([
            'code'         => "required|min_length[2]|max_length[50]|alpha_dash|is_unique[campaigns.code,id,{$id}]",
            'name'         => 'required|min_length[3]|max_length[160]',
            'akad_group'   => 'permit_empty|in_list[' . implode(',', array_keys(AkadController::GROUPS)) . ']',
            'service_code' => 'permit_empty|in_list[' . implode(',', $validServices) . ']',
            'starts_at'    => 'permit_empty|valid_date[Y-m-d]',
            'ends_at'      => 'permit_empty|valid_date[Y-m-d]',
            'status'       => 'required|in_list[DRAFT,ACTIVE,CLOSED]',
            'description'  => 'permit_empty|max_length[1000]',
        ]);

        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }
        if ($data['starts_at'] !== '' && $data['ends_at'] !== '' && $data['ends_at'] < $data['starts_at']) {
            return redirect()->back()->withInput()->with('error', 'Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }

        $model->update($id, [
            'code'         => $data['code'],
            'name'         => $data['name'],
            'akad_group'   => $data['akad_group'] !== '' ? $data['akad_group'] : null,
            'akad_item_id' => $data['akad_item_id'] > 0 ? $data['akad_item_id'] : null,
            'service_code' => $data['service_code'] !== '' ? $data['service_code'] : null,
            'starts_at'    => $data['starts_at'] !== '' ? $data['starts_at'] : null,
            'ends_at'      => $data['ends_at'] !== '' ? $data['ends_at'] : null,
            'description'  => $data['description'] !== '' ? $data['description'] : null,
            'status'       => $data['status'],
        ]);

        $this->audit->log('CAMPAIGN_UPDATE', 'CAMPAIGN', (string) $id, 'SUCCESS', 'Campaign diperbarui', [
            'code'         => $data['code'],
            'service_code' => $data['service_code'] !== '' ? $data['service_code'] : null,
            'status'       => $data['status'],
        ], $this->auth->currentUser());

        return redirect()->to('/master/campaign')->with('success', 'Campaign "' . $data['name'] . '" berhasil diperbarui.');
    }

    public function updateStatus(int $id)
    {
        $model    = new CampaignModel();
        $campaign = $model->find($id);
        if ($campaign === null) {
            return redirect()->to('/master/campaign')->with('error', 'Data campaign tidak ditemukan.');
        }

        $status = strtoupper(trim((string) ($this->request->getPost('status') ?? '')));
        if (! isset(self::STATUSES[$status])) {
            return redirect()->to('/master/campaign')->with('error', 'Status campaign tidak valid.');
        }

        $model->update($id, ['status' => $status]);
        $this->audit->log('CAMPAIGN_STATUS', 'CAMPAIGN', (string) $id, 'SUCCESS', 'Ubah status campaign', [
            'code'   => $campaign['code'],
            'status' => $status,
        ], $this->auth->currentUser());

        return redirect()->to('/master/campaign')->with('success', 'Status campaign "' . $campaign['name'] . '" diubah.');
    }

    public function delete(int $id)
    {
        $model    = new CampaignModel();
        $campaign = $model->find($id);
        if ($campaign === null) {
            return redirect()->to('/master/campaign')->with('error', 'Data campaign tidak ditemukan.');
        }

        $db       = Database::connect();
        $usedDep  = $db->fieldExists('campaign_id', 'deposits')
            ? $db->table('deposits')->where('campaign_id', $id)->countAllResults()
            : 0;
        $usedLine = ($db->tableExists('deposit_lines') && $db->fieldExists('campaign_id', 'deposit_lines'))
            ? $db->table('deposit_lines')->where('campaign_id', $id)->countAllResults()
            : 0;
        $used = $usedDep + $usedLine;

        if ($used > 0) {
            return redirect()->to('/master/campaign')->with('error', 'Campaign tidak dapat dihapus karena sudah terhubung ke transaksi. Ubah status menjadi Ditutup.');
        }

        $model->delete($id);
        $this->audit->log('CAMPAIGN_DELETE', 'CAMPAIGN', (string) $id, 'SUCCESS', 'Campaign dihapus', [
            'code' => $campaign['code'],
        ], $this->auth->currentUser());

        return redirect()->to('/master/campaign')->with('success', 'Campaign "' . $campaign['name'] . '" berhasil dihapus.');
    }
}
