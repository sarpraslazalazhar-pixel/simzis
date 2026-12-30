<?php

namespace App\Controllers;

use App\Models\ChannelModel;
use Config\Database;

class ChannelController extends BaseController
{
    public function index(): string
    {
        $db         = Database::connect();
        $q          = trim((string) ($this->request->getGet('q') ?? ''));
        $parentType = strtoupper(trim((string) ($this->request->getGet('parent_type') ?? '')));
        if (! in_array($parentType, ['INTERNAL', 'EXTERNAL'], true)) {
            $parentType = '';
        }

        $builder = $db->table('channels ch')
            ->select('ch.*, COUNT(DISTINCT u.id) AS unit_count')
            ->join('mpz_units u', 'u.channel_id = ch.id AND u.deleted_at IS NULL', 'left')
            ->groupBy('ch.id')
            ->orderBy('ch.parent_type', 'DESC')
            ->orderBy('ch.sort_order', 'ASC')
            ->orderBy('ch.name', 'ASC');

        if ($parentType !== '') {
            $builder->where('ch.parent_type', $parentType);
        }
        if ($q !== '') {
            $builder->groupStart()
                ->like('ch.code', $q)
                ->orLike('ch.name', $q)
                ->orLike('ch.description', $q)
            ->groupEnd();
        }

        $channels = $builder->get()->getResultArray();

        $all   = $db->table('channels')->select('parent_type, is_active')->get()->getResultArray();
        $stats = [
            'total'    => count($all),
            'internal' => 0,
            'external' => 0,
            'active'   => 0,
        ];
        foreach ($all as $r) {
            if ((int) ($r['is_active'] ?? 0) === 1) {
                $stats['active']++;
            }
            if (($r['parent_type'] ?? '') === 'EXTERNAL') {
                $stats['external']++;
            } else {
                $stats['internal']++;
            }
        }

        return $this->renderView('master/channels', [
            'pageTitle'  => 'Data Kanal',
            'activeMenu' => 'kanal',
            'channels'   => $channels,
            'stats'      => $stats,
            'canManage'  => $this->auth->hasPermission('channels.manage'),
            'filters'    => [
                'q'           => $q,
                'parent_type' => $parentType,
            ],
        ]);
    }

    public function store()
    {
        $parentType = strtoupper(trim((string) ($this->request->getPost('parent_type') ?? 'INTERNAL')));
        $subType    = strtoupper(trim((string) ($this->request->getPost('sub_type') ?? '')));
        if ($parentType === 'EXTERNAL') {
            $subType = '';
        }

        $data = [
            'code'        => strtoupper(trim((string) ($this->request->getPost('code') ?? ''))),
            'name'        => trim((string) ($this->request->getPost('name') ?? '')),
            'parent_type' => $parentType,
            'sub_type'    => $subType,
            'sort_order'  => (int) ($this->request->getPost('sort_order') ?? 100),
            'description' => trim((string) ($this->request->getPost('description') ?? '')),
        ];

        $validation = \Config\Services::validation();
        $validation->setRules([
            'code'        => 'required|min_length[2]|max_length[40]|alpha_dash|is_unique[channels.code]',
            'name'        => 'required|min_length[2]|max_length[120]',
            'parent_type' => 'required|in_list[INTERNAL,EXTERNAL]',
            'sub_type'    => 'permit_empty|in_list[MITRA,CABANG]',
            'sort_order'  => 'permit_empty|integer',
            'description' => 'permit_empty|max_length[500]',
        ], [
            'code' => [
                'required'   => 'Kode kanal wajib diisi.',
                'alpha_dash' => 'Kode kanal hanya boleh huruf, angka, strip (-), atau garis bawah (_).',
                'is_unique'  => 'Kode kanal sudah digunakan.',
            ],
            'name' => ['required' => 'Nama kanal wajib diisi.'],
        ]);
        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        $id = (new ChannelModel())->insert([
            'code'        => $data['code'],
            'name'        => $data['name'],
            'parent_type' => $data['parent_type'],
            'sub_type'    => $data['sub_type'] !== '' ? $data['sub_type'] : null,
            'sort_order'  => $data['sort_order'],
            'description' => $data['description'] !== '' ? $data['description'] : null,
            'is_active'   => 1,
        ], true);

        $this->audit->log('CHANNEL_CREATE', 'CHANNEL', (string) $id, 'SUCCESS', 'Kanal baru ditambahkan', [
            'code'        => $data['code'],
            'parent_type' => $data['parent_type'],
        ], $this->auth->currentUser());

        return redirect()->to('/master/kanal')->with('success', 'Kanal "' . $data['name'] . '" berhasil ditambahkan.');
    }

    public function update(int $id)
    {
        $model   = new ChannelModel();
        $channel = $model->find($id);
        if ($channel === null) {
            return redirect()->to('/master/kanal')->with('error', 'Data kanal tidak ditemukan.');
        }

        $parentType = strtoupper(trim((string) ($this->request->getPost('parent_type') ?? $channel['parent_type'])));
        $subType    = strtoupper(trim((string) ($this->request->getPost('sub_type') ?? '')));
        if ($parentType === 'EXTERNAL') {
            $subType = '';
        }

        $data = [
            'code'        => strtoupper(trim((string) ($this->request->getPost('code') ?? $channel['code']))),
            'name'        => trim((string) ($this->request->getPost('name') ?? '')),
            'parent_type' => $parentType,
            'sub_type'    => $subType,
            'sort_order'  => (int) ($this->request->getPost('sort_order') ?? $channel['sort_order']),
            'description' => trim((string) ($this->request->getPost('description') ?? '')),
        ];

        $validation = \Config\Services::validation();
        $validation->setRules([
            'code'        => "required|min_length[2]|max_length[40]|alpha_dash|is_unique[channels.code,id,{$id}]",
            'name'        => 'required|min_length[2]|max_length[120]',
            'parent_type' => 'required|in_list[INTERNAL,EXTERNAL]',
            'sub_type'    => 'permit_empty|in_list[MITRA,CABANG]',
            'sort_order'  => 'permit_empty|integer',
            'description' => 'permit_empty|max_length[500]',
        ]);
        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        $model->update($id, [
            'code'        => $data['code'],
            'name'        => $data['name'],
            'parent_type' => $data['parent_type'],
            'sub_type'    => $data['sub_type'] !== '' ? $data['sub_type'] : null,
            'sort_order'  => $data['sort_order'],
            'description' => $data['description'] !== '' ? $data['description'] : null,
        ]);

        // Keep mpz_units affiliation_type & internal_type synced with channel parent_type / sub_type.
        Database::connect()->table('mpz_units')
            ->where('channel_id', $id)
            ->update([
                'affiliation_type' => $data['parent_type'],
                'internal_type'    => $data['parent_type'] === 'INTERNAL' ? ($data['sub_type'] !== '' ? $data['sub_type'] : 'MITRA') : null,
            ]);

        $this->audit->log('CHANNEL_UPDATE', 'CHANNEL', (string) $id, 'SUCCESS', 'Data kanal diperbarui', [
            'code'        => $data['code'],
            'parent_type' => $data['parent_type'],
        ], $this->auth->currentUser());

        return redirect()->to('/master/kanal')->with('success', 'Kanal "' . $data['name'] . '" berhasil diperbarui.');
    }

    public function toggle(int $id)
    {
        $model   = new ChannelModel();
        $channel = $model->find($id);
        if ($channel === null) {
            return redirect()->to('/master/kanal')->with('error', 'Data kanal tidak ditemukan.');
        }

        $next = (int) ($channel['is_active'] ?? 0) === 1 ? 0 : 1;
        $model->update($id, ['is_active' => $next]);

        $this->audit->log('CHANNEL_TOGGLE', 'CHANNEL', (string) $id, 'SUCCESS', 'Ubah status kanal', [
            'code'      => $channel['code'],
            'is_active' => $next,
        ], $this->auth->currentUser());

        return redirect()->to('/master/kanal')->with('success', 'Status kanal "' . $channel['name'] . '" diubah.');
    }

    public function delete(int $id)
    {
        $model   = new ChannelModel();
        $channel = $model->find($id);
        if ($channel === null) {
            return redirect()->to('/master/kanal')->with('error', 'Data kanal tidak ditemukan.');
        }

        $used = Database::connect()->table('mpz_units')->where('channel_id', $id)->countAllResults();
        if ($used > 0) {
            return redirect()->to('/master/kanal')->with('error', 'Kanal tidak dapat dihapus karena masih dipakai oleh ' . $used . ' unit MPZ. Gunakan tombol Nonaktifkan.');
        }

        $model->delete($id);
        $this->audit->log('CHANNEL_DELETE', 'CHANNEL', (string) $id, 'SUCCESS', 'Data kanal dihapus', [
            'code' => $channel['code'],
        ], $this->auth->currentUser());

        return redirect()->to('/master/kanal')->with('success', 'Kanal "' . $channel['name'] . '" berhasil dihapus.');
    }
}
