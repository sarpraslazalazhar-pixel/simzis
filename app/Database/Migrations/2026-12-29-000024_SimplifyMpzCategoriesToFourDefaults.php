<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class SimplifyMpzCategoriesToFourDefaults extends Migration
{
    public function up()
    {
        $now = gmdate('Y-m-d H:i:s');

        $defaults = [
            'YAYASAN' => [
                'name'                 => 'Yayasan',
                'entity_group'         => 'YAYASAN_LEMBAGA',
                'default_leader_title' => 'Ketua Yayasan',
                'description'          => 'Lembaga yayasan mitra MPZ.',
                'sort_order'           => 10,
                'is_active'            => 1,
            ],
            'SEKOLAH' => [
                'name'                 => 'Sekolah',
                'entity_group'         => 'PENDIDIKAN_AL_AZHAR',
                'default_leader_title' => 'Kepala Sekolah',
                'description'          => 'Unit sekolah mitra MPZ.',
                'sort_order'           => 20,
                'is_active'            => 1,
            ],
            'KOMUNITAS' => [
                'name'                 => 'Komunitas',
                'entity_group'         => 'KOMUNITAS_UMUM',
                'default_leader_title' => 'Koordinator Komunitas',
                'description'          => 'Komunitas, alumni, atau relawan mitra MPZ.',
                'sort_order'           => 30,
                'is_active'            => 1,
            ],
            'MASJID' => [
                'name'                 => 'Masjid',
                'entity_group'         => 'RUMAH_IBADAH',
                'default_leader_title' => 'Ketua DKM',
                'description'          => 'Pengurus masjid atau musholla mitra MPZ.',
                'sort_order'           => 40,
                'is_active'            => 1,
            ],
        ];

        $canonicalIds = [];
        foreach ($defaults as $code => $data) {
            $row = $this->db->table('mpz_categories')->where('code', $code)->get(1)->getRowArray();
            if ($row === null) {
                $this->db->table('mpz_categories')->insert($data + [
                    'code'       => $code,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $canonicalIds[$code] = (int) $this->db->insertID();
            } else {
                $this->db->table('mpz_categories')->where('id', (int) $row['id'])->update($data + [
                    'updated_at' => $now,
                ]);
                $canonicalIds[$code] = (int) $row['id'];
            }
        }

        $remap = [
            'TKIA'           => 'SEKOLAH',
            'SDIA'           => 'SEKOLAH',
            'SMPIA'          => 'SEKOLAH',
            'SMAIA'          => 'SEKOLAH',
            'LEMBAGA_SOSIAL' => 'YAYASAN',
            'KORPORASI'      => 'YAYASAN',
            'MAJELIS_TAKLIM' => 'MASJID',
        ];

        $hasUnitsTbl = $this->db->tableExists('mpz_units');
        $hasOnbTbl   = $this->db->tableExists('onboarding_requests');

        foreach ($remap as $legacyCode => $targetCode) {
            $legacyRow = $this->db->table('mpz_categories')->where('code', $legacyCode)->get(1)->getRowArray();
            if ($legacyRow === null) {
                continue;
            }
            $legacyId = (int) $legacyRow['id'];
            $targetId = $canonicalIds[$targetCode] ?? 0;

            if ($targetId > 0 && $hasUnitsTbl) {
                $this->db->table('mpz_units')->where('category_id', $legacyId)->update(['category_id' => $targetId]);
            }
            if ($targetId > 0 && $hasOnbTbl) {
                $this->db->table('onboarding_requests')->where('proposed_category_id', $legacyId)->update(['proposed_category_id' => $targetId]);
            }

            $usedUnits = $hasUnitsTbl ? $this->db->table('mpz_units')->where('category_id', $legacyId)->countAllResults() : 0;
            $usedOnb   = $hasOnbTbl ? $this->db->table('onboarding_requests')->where('proposed_category_id', $legacyId)->countAllResults() : 0;
            if ($usedUnits === 0 && $usedOnb === 0) {
                $this->db->table('mpz_categories')->where('id', $legacyId)->delete();
            }
        }
    }

    public function down()
    {
        $now    = gmdate('Y-m-d H:i:s');
        $legacy = [
            ['TKIA', 'TK Islam Al Azhar', 'PENDIDIKAN_AL_AZHAR', 'Kepala Sekolah', 'Unit pendidikan anak usia dini di jaringan Al Azhar.', 10],
            ['SDIA', 'SD Islam Al Azhar', 'PENDIDIKAN_AL_AZHAR', 'Kepala Sekolah', 'Unit sekolah dasar Islam Al Azhar.', 20],
            ['SMPIA', 'SMP Islam Al Azhar', 'PENDIDIKAN_AL_AZHAR', 'Kepala Sekolah', 'Unit sekolah menengah pertama Islam Al Azhar.', 30],
            ['SMAIA', 'SMA Islam Al Azhar', 'PENDIDIKAN_AL_AZHAR', 'Kepala Sekolah', 'Unit sekolah menengah atas Islam Al Azhar.', 40],
            ['LEMBAGA_SOSIAL', 'Lembaga Sosial', 'YAYASAN_LEMBAGA', 'Direktur Lembaga', 'Lembaga filantropi atau sosial kemasyarakatan.', 60],
            ['MAJELIS_TAKLIM', 'Majelis Taklim', 'RUMAH_IBADAH', 'Ketua Majelis Taklim', 'Kelompok pengajian dan pembinaan umat.', 80],
            ['KORPORASI', 'Perusahaan / Korporasi', 'KORPORASI', 'Pimpinan Unit CSR', 'Unit pengelola zakat karyawan atau program CSR perusahaan.', 100],
        ];

        foreach ($legacy as [$code, $name, $group, $leaderTitle, $desc, $order]) {
            $exists = $this->db->table('mpz_categories')->where('code', $code)->get(1)->getRowArray();
            if ($exists === null) {
                $this->db->table('mpz_categories')->insert([
                    'code'                 => $code,
                    'name'                 => $name,
                    'entity_group'         => $group,
                    'default_leader_title' => $leaderTitle,
                    'description'          => $desc,
                    'sort_order'           => $order,
                    'is_active'            => 1,
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ]);
            }
        }
    }
}
