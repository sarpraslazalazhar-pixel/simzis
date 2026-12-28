<?php

namespace App\Controllers;

use App\Libraries\CollectionPolicy as Policy;
use App\Libraries\FinancialCalculator;
use App\Models\MpzUnitModel;

class ProgramSettingsController extends BaseController
{
    public function agreements()
    {
        $canManage = $this->auth->hasPermission('programs.manage');
        $scope = $this->auth->accessibleUnitIds($canManage ? 'programs.manage' : 'programs.read');
        $query = (new MpzUnitModel())->select('id, name, city, province')->where('partnership_status', 'ACTIVE');
        if ($scope !== null) {
            $query->whereIn('id', $scope ?: [0]);
        }
        $units = array_column($query->orderBy('name')->findAll(), null, 'id');
        $unit = (int) $this->request->getGet('unit_id') ?: (int) array_key_first($units);
        if ($unit && ! isset($units[$unit])) {
            return $this->forbiddenResponse('Unit tidak tersedia.', 'MPZ_UNIT', (string) $unit);
        }
        $service = $this->request->getGet('service');
        $service = is_string($service) && isset(Policy::SERVICES[$service]) ? $service : 'ZISWAF';
        $date = $this->request->getGet('date');
        $date = is_string($date) ? $date : '';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || date('Y-m-d', (int) strtotime($date)) !== $date) {
            $date = date('Y-m-d');
        }
        $history = db_connect()->table('mpz_agreements a')
            ->select('a.id, a.effective_from, a.created_at, a.allow_local, r.item_code, r.bps')
            ->join('agreement_rates r', 'r.agreement_id = a.id', 'left')
            ->where(['a.unit_id' => $unit, 'a.service_code' => $service])
            ->orderBy('a.effective_from', 'DESC')->orderBy('a.id', 'DESC')->get()->getResultArray();
        $versions = [];
        foreach ($history as $row) {
            $versions[$row['id']] ??= $row + ['rates' => []];
            if ($row['item_code']) {
                $versions[$row['id']]['rates'][$row['item_code']] = (int) $row['bps'];
            }
        }
        return $this->renderView('collections/agreements', compact('units', 'unit', 'service', 'date', 'versions', 'canManage') + [
            'pageTitle' => 'Perjanjian & Tarif MPZ', 'activeMenu' => 'agreements',
            'current' => Policy::agreement($unit, $service, $date),
        ]);
    }

    public function saveAgreement()
    {
        $post = $this->request->getPost();
        if (! $this->validateData($post, [
            'unit_id' => 'required|is_natural_no_zero', 'service' => 'required|in_list[ZISWAF,RAMADAN,QURBAN]',
            'effective_from' => 'required|valid_date[Y-m-d]',
        ])) {
            return redirect()->back()->with('error', 'Periksa MPZ, layanan, dan tanggal mulai.');
        }
        $unit = (int) $post['unit_id'];
        if (! $this->auth->canAccessUnit($unit, 'programs.manage')
            || ! (new MpzUnitModel())->where('partnership_status', 'ACTIVE')->find($unit)) {
            return $this->forbiddenResponse('Unit tidak tersedia.', 'MPZ_UNIT', (string) $unit);
        }
        $items = Policy::items($post['service']);
        $rates = $post['rates'] ?? [];
        if (! is_array($rates) || array_diff_key($rates, $items)) {
            return redirect()->back()->with('error', 'Rincian tarif tidak sesuai layanan.');
        }
        $parsed = [];
        foreach ($rates as $code => $value) {
            if ($value === '') {
                continue;
            }
            $bps = is_string($value) && preg_match('/^\d{1,3}([.,]\d{1,2})?$/D', $value)
                ? FinancialCalculator::parsePercentToBps($value) : null;
            if ($bps === null) {
                return redirect()->back()->withInput()->with('error', 'Tarif harus 0 sampai 100 dengan maksimal dua angka desimal.');
            }
            $parsed[$code] = $bps;
        }
        $db = db_connect();
        $actor = $this->auth->currentUser();
        $db->transBegin();
        try {
            $db->table('mpz_agreements')->insert([
                'unit_id' => $unit, 'service_code' => $post['service'], 'effective_from' => $post['effective_from'],
                'allow_local' => (int) ($post['service'] === 'QURBAN' && isset($post['allow_local'])),
                'created_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $actor['id'],
            ]);
            $id = $db->insertID();
            foreach ($parsed as $code => $bps) {
                $db->table('agreement_rates')->insert(['agreement_id' => $id, 'item_code' => $code, 'bps' => $bps]);
            }
            $this->audit->log('AGREEMENT_CREATE', 'MPZ_AGREEMENT', (string) $id, 'SUCCESS', null, ['unit_id' => $unit], $actor);
            if (! $db->transStatus() || ! $db->transCommit()) {
                throw new \RuntimeException();
            }
        } catch (\Throwable $e) {
            $db->transRollback();
            return redirect()->back()->withInput()->with('error', 'Perjanjian gagal disimpan.');
        }
        return redirect()->to('/program/perjanjian?' . http_build_query([
            'unit_id' => $unit, 'service' => $post['service'], 'date' => $post['effective_from'],
        ]))->with('success', 'Versi perjanjian tersimpan.');
    }

    public function catalog(): string
    {
        $items = db_connect()->table('qurban_catalog')->orderBy('is_active', 'DESC')->orderBy('animal')
            ->orderBy('zone')->orderBy('variant')->get()->getResultArray();
        return $this->renderView('collections/catalog', [
            'pageTitle' => 'Katalog Qurban', 'activeMenu' => 'catalog', 'items' => $items,
            'editing' => array_column($items, null, 'id')[(int) $this->request->getGet('edit')] ?? null,
            'canManage' => $this->auth->hasPermission('programs.manage'),
        ]);
    }

    public function saveItem(int $id = 0)
    {
        $post = $this->request->getPost();
        $db = db_connect();
        if ($id && ! $db->table('qurban_catalog')->where('id', $id)->countAllResults()) {
            return redirect()->to('/program/katalog-qurban')->with('error', 'Item tidak ditemukan.');
        }
        foreach (['zone', 'variant', 'unit_label'] as $field) {
            $post[$field] = is_string($post[$field] ?? null) ? trim($post[$field]) : '';
        }
        if (! $this->validateData($post, [
            'animal' => 'required|in_list[KAMBING,SAPI]', 'zone' => 'required|max_length[150]',
            'variant' => 'required|max_length[150]', 'unit_label' => 'required|max_length[40]',
            'price_rp' => 'required|is_natural_no_zero|max_length[14]',
        ])) {
            return redirect()->back()->withInput()->with('error', 'Lengkapi pilihan Qurban dan isi harga rupiah positif hingga 14 digit.');
        }
        $actor = $this->auth->currentUser();
        $payload = array_intersect_key($post, array_flip(['animal', 'zone', 'variant', 'unit_label', 'price_rp']));
        $payload['is_active'] = (int) isset($post['is_active']);
        $payload['updated_at'] = gmdate('Y-m-d H:i:s');
        if ($id) {
            $db->table('qurban_catalog')->where('id', $id)->update($payload);
        } else {
            $db->table('qurban_catalog')->insert($payload + ['created_at' => $payload['updated_at'], 'created_by' => $actor['id']]);
            $id = $db->insertID();
        }
        $this->audit->log('CATALOG_SAVE', 'QURBAN_CATALOG', (string) $id, 'SUCCESS', null, $payload, $actor);
        return redirect()->to('/program/katalog-qurban')->with('success', 'Katalog Qurban diperbarui.');
    }
}
