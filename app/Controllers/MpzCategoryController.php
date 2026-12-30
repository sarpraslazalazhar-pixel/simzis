<?php

namespace App\Controllers;

use App\Models\MpzCategoryModel;
use Config\Database;

class MpzCategoryController extends BaseController
{
    public function index(): string
    {
        $db = Database::connect();
        $q  = trim((string) ($this->request->getGet('q') ?? ''));

        $builder = $db->table('mpz_categories c')
            ->select('c.*, COUNT(DISTINCT u.id) AS unit_count')
            ->join('mpz_units u', 'u.category_id = c.id AND u.deleted_at IS NULL', 'left')
            ->groupBy('c.id')
            ->orderBy('c.sort_order', 'ASC')
            ->orderBy('c.id', 'ASC');

        if ($q !== '') {
            $builder->groupStart()
                ->like('c.name', $q)
                ->orLike('c.code', $q)
                ->orLike('c.description', $q)
            ->groupEnd();
        }

        $categories = $builder->get()->getResultArray();
        $totalCount = (int) $db->table('mpz_categories')->countAllResults();

        return $this->renderView('master/categories', [
            'pageTitle'  => 'Kategori MPZ',
            'activeMenu' => 'kategori',
            'categories' => $categories,
            'totalCount' => $totalCount,
            'canManage'  => $this->auth->hasPermission('categories.manage'),
            'filters'    => [
                'q' => $q,
            ],
        ]);
    }

    public function store()
    {
        $isInline    = $this->request->getHeaderLine('HX-Target') === 'category-add-feedback';
        $name        = trim((string) ($this->request->getPost('name') ?? ''));
        $description = trim((string) ($this->request->getPost('description') ?? ''));
        $rawCode     = trim((string) ($this->request->getPost('code') ?? ''));
        $rawGroup    = trim((string) ($this->request->getPost('entity_group') ?? ''));
        $rawLeader   = trim((string) ($this->request->getPost('default_leader_title') ?? ''));
        $rawSort     = $this->request->getPost('sort_order');

        $code = $rawCode !== '' ? strtoupper($rawCode) : $this->generateUniqueCode($name);

        $entityGroup = $rawGroup !== ''
            ? strtoupper($rawGroup)
            : $this->inferEntityGroup($name . ' ' . $code);

        $leaderTitle = $rawLeader !== ''
            ? $rawLeader
            : $this->defaultLeaderTitleForGroup($entityGroup);

        $sortOrder = ($rawSort !== null && $rawSort !== '')
            ? (int) $rawSort
            : $this->nextSortOrder();

        $data = [
            'code'                 => $code,
            'name'                 => $name,
            'entity_group'         => $entityGroup,
            'default_leader_title' => $leaderTitle,
            'sort_order'           => $sortOrder,
            'description'          => $description,
        ];

        $groupKeys  = implode(',', array_keys(mpz_entity_groups()));
        $validation = \Config\Services::validation();
        $validation->setRules([
            'code'                 => 'required|min_length[2]|max_length[40]|alpha_dash|is_unique[mpz_categories.code]',
            'name'                 => 'required|min_length[2]|max_length[120]',
            'entity_group'         => "required|in_list[{$groupKeys}]",
            'default_leader_title' => 'required|max_length[80]',
            'sort_order'           => 'permit_empty|integer',
            'description'          => 'permit_empty|max_length[500]',
        ], [
            'code' => [
                'required'   => 'Kode kategori wajib diisi.',
                'alpha_dash' => 'Kode kategori hanya boleh huruf, angka, strip (-), atau garis bawah (_).',
                'is_unique'  => 'Kode kategori sudah digunakan.',
            ],
            'name' => [
                'required'   => 'Nama kategori wajib diisi.',
                'min_length' => 'Nama kategori minimal 2 karakter.',
                'max_length' => 'Nama kategori maksimal 120 karakter.',
            ],
        ]);

        if (! $validation->run($data)) {
            $msg = implode(' ', $validation->getErrors());
            if ($isInline) {
                return $this->response->setStatusCode(200)->setBody('<span class="text-xs text-err-ink">' . esc($msg) . '</span>');
            }

            return redirect()->back()->withInput()->with('error', $msg);
        }

        $id = (new MpzCategoryModel())->insert([
            'code'                 => $data['code'],
            'name'                 => $data['name'],
            'entity_group'         => $data['entity_group'],
            'default_leader_title' => $data['default_leader_title'],
            'sort_order'           => $data['sort_order'],
            'description'          => $data['description'] !== '' ? $data['description'] : null,
            'is_active'            => 1,
        ], true);

        $this->audit->log('MPZ_CATEGORY_CREATE', 'MPZ_CATEGORY', (string) $id, 'SUCCESS', 'Kategori MPZ baru ditambahkan', [
            'code' => $data['code'],
            'name' => $data['name'],
        ], $this->auth->currentUser());

        if ($isInline) {
            return $this->response
                ->setStatusCode(204)
                ->setHeader('HX-Trigger', json_encode([
                    'mpz-option-created' => [
                        'target' => 'category',
                        'value'  => (string) $id,
                        'label'  => $data['name'],
                        'code'   => $data['code'],
                    ],
                ], JSON_UNESCAPED_UNICODE));
        }

        return redirect()->to('/master/kategori')->with('success', 'Kategori "' . $data['name'] . '" berhasil ditambahkan.');
    }

    public function update(int $id)
    {
        $model    = new MpzCategoryModel();
        $category = $model->find($id);
        if ($category === null) {
            return redirect()->to('/master/kategori')->with('error', 'Data kategori MPZ tidak ditemukan.');
        }

        $post        = $this->request->getPost();
        $post        = is_array($post) ? $post : [];
        $name        = trim((string) ($post['name'] ?? ''));
        $description = array_key_exists('description', $post)
            ? trim((string) $post['description'])
            : (string) ($category['description'] ?? '');
        $code        = array_key_exists('code', $post) && trim((string) $post['code']) !== ''
            ? strtoupper(trim((string) $post['code']))
            : (string) $category['code'];
        $entityGroup = array_key_exists('entity_group', $post) && trim((string) $post['entity_group']) !== ''
            ? strtoupper(trim((string) $post['entity_group']))
            : (string) $category['entity_group'];
        $leaderTitle = array_key_exists('default_leader_title', $post) && trim((string) $post['default_leader_title']) !== ''
            ? trim((string) $post['default_leader_title'])
            : (string) ($category['default_leader_title'] ?? 'Pimpinan Lembaga');
        $sortOrder   = array_key_exists('sort_order', $post) && $post['sort_order'] !== ''
            ? (int) $post['sort_order']
            : (int) ($category['sort_order'] ?? 0);

        $data = [
            'code'                 => $code,
            'name'                 => $name,
            'entity_group'         => $entityGroup,
            'default_leader_title' => $leaderTitle,
            'sort_order'           => $sortOrder,
            'description'          => $description,
        ];

        $groupKeys  = implode(',', array_keys(mpz_entity_groups()));
        $validation = \Config\Services::validation();
        $validation->setRules([
            'code'                 => "required|min_length[2]|max_length[40]|alpha_dash|is_unique[mpz_categories.code,id,{$id}]",
            'name'                 => 'required|min_length[2]|max_length[120]',
            'entity_group'         => "required|in_list[{$groupKeys}]",
            'default_leader_title' => 'required|max_length[80]',
            'sort_order'           => 'permit_empty|integer',
            'description'          => 'permit_empty|max_length[500]',
        ], [
            'name' => [
                'required'   => 'Nama kategori wajib diisi.',
                'min_length' => 'Nama kategori minimal 2 karakter.',
                'max_length' => 'Nama kategori maksimal 120 karakter.',
            ],
        ]);

        if (! $validation->run($data)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        $model->update($id, [
            'code'                 => $data['code'],
            'name'                 => $data['name'],
            'entity_group'         => $data['entity_group'],
            'default_leader_title' => $data['default_leader_title'],
            'sort_order'           => $data['sort_order'],
            'description'          => $data['description'] !== '' ? $data['description'] : null,
        ]);

        $this->audit->log('MPZ_CATEGORY_UPDATE', 'MPZ_CATEGORY', (string) $id, 'SUCCESS', 'Kategori MPZ diperbarui', [
            'code' => $data['code'],
            'name' => $data['name'],
        ], $this->auth->currentUser());

        return redirect()->to('/master/kategori')->with('success', 'Kategori "' . $data['name'] . '" berhasil diperbarui.');
    }

    public function toggle(int $id)
    {
        $model    = new MpzCategoryModel();
        $category = $model->find($id);
        if ($category === null) {
            return redirect()->to('/master/kategori')->with('error', 'Data kategori MPZ tidak ditemukan.');
        }

        $next = (int) ($category['is_active'] ?? 0) === 1 ? 0 : 1;
        $model->update($id, ['is_active' => $next]);

        $this->audit->log('MPZ_CATEGORY_TOGGLE', 'MPZ_CATEGORY', (string) $id, 'SUCCESS', 'Ubah status kategori MPZ', [
            'code'      => $category['code'],
            'is_active' => $next,
        ], $this->auth->currentUser());

        return redirect()->to('/master/kategori')->with('success', 'Status kategori "' . $category['name'] . '" berhasil diubah.');
    }

    public function delete(int $id)
    {
        $model    = new MpzCategoryModel();
        $category = $model->find($id);
        if ($category === null) {
            return redirect()->to('/master/kategori')->with('error', 'Data kategori MPZ tidak ditemukan.');
        }

        $db      = Database::connect();
        $usedMpz = $db->table('mpz_units')->where('category_id', $id)->countAllResults();
        $usedOnb = $db->table('onboarding_requests')->where('proposed_category_id', $id)->countAllResults();
        if ($usedMpz > 0 || $usedOnb > 0) {
            return redirect()->to('/master/kategori')->with('error', 'Kategori tidak dapat dihapus karena masih digunakan oleh unit MPZ atau pengajuan onboarding. Gunakan tombol Nonaktifkan.');
        }

        $model->delete($id);
        $this->audit->log('MPZ_CATEGORY_DELETE', 'MPZ_CATEGORY', (string) $id, 'SUCCESS', 'Kategori MPZ dihapus', [
            'code' => $category['code'],
        ], $this->auth->currentUser());

        return redirect()->to('/master/kategori')->with('success', 'Kategori "' . $category['name'] . '" berhasil dihapus.');
    }

    private function generateUniqueCode(string $name): string
    {
        $slug = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '_', $name));
        $slug = trim((string) preg_replace('/_+/', '_', $slug), '_');
        if ($slug === '') {
            $slug = 'KATEGORI';
        }
        $base = substr($slug, 0, 34);
        if (strlen($base) < 2) {
            $base = str_pad($base, 2, 'X');
        }

        $db        = Database::connect();
        $candidate = $base;
        $counter   = 2;
        while ($db->table('mpz_categories')->where('code', $candidate)->countAllResults() > 0) {
            $suffix    = '_' . $counter;
            $candidate = substr($base, 0, 40 - strlen($suffix)) . $suffix;
            $counter++;
        }

        return $candidate;
    }

    private function inferEntityGroup(string $text): string
    {
        $lower = strtolower($text);

        if (preg_match('/\b(sekolah|tk|sd|smp|sma|pesantren|madrasah|kampus|pendidikan)\b/', $lower) === 1) {
            return 'PENDIDIKAN_AL_AZHAR';
        }
        if (preg_match('/\b(yayasan|lembaga)\b/', $lower) === 1) {
            return 'YAYASAN_LEMBAGA';
        }
        if (preg_match('/\b(masjid|musholla|mushola|majelis)\b/', $lower) === 1) {
            return 'RUMAH_IBADAH';
        }
        if (preg_match('/\b(korporasi|perusahaan)\b/', $lower) === 1) {
            return 'KORPORASI';
        }

        return 'KOMUNITAS_UMUM';
    }

    private function defaultLeaderTitleForGroup(string $entityGroup): string
    {
        return match ($entityGroup) {
            'PENDIDIKAN_AL_AZHAR' => 'Kepala Sekolah',
            'YAYASAN_LEMBAGA'     => 'Ketua Yayasan',
            'RUMAH_IBADAH'        => 'Ketua DKM',
            'KOMUNITAS_UMUM'      => 'Koordinator Komunitas',
            'KORPORASI'           => 'Pimpinan Unit CSR',
            default               => 'Pimpinan Lembaga',
        };
    }

    private function nextSortOrder(): int
    {
        $row = Database::connect()
            ->table('mpz_categories')
            ->selectMax('sort_order', 'max_sort')
            ->get(1)
            ->getRowArray();

        return ((int) ($row['max_sort'] ?? 0)) + 10;
    }
}
