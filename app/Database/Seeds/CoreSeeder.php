<?php

namespace App\Database\Seeds;

use App\Libraries\PermissionCatalog;
use CodeIgniter\Database\Seeder;

class CoreSeeder extends Seeder
{
    public function run()
    {
        $now = gmdate('Y-m-d H:i:s');
        $today = date('Y-m-d');

        $roleIds = $this->seedRoles($now);
        $this->seedCategories($now);
        $this->seedRegions($now);
        $this->seedPrograms($now);
        if (in_array(ENVIRONMENT, ['development', 'testing'], true)) {
            $this->seedBootstrapUsers($roleIds, $now, $today);
        }
    }

    private function seedRoles(string $now): array
    {
        $ids = [];
        foreach (PermissionCatalog::ACTIVE_ROLE_CODES as $code) {
            $meta     = PermissionCatalog::roleMeta($code);
            $existing = $this->db->table('roles')->where('code', $code)->get()->getRowArray();
            $payload  = [
                'name'             => $meta['name'],
                'description'      => $meta['description'],
                'permissions_json' => json_encode(PermissionCatalog::defaultPermissionsForRole($code), JSON_UNESCAPED_UNICODE),
                'is_system'        => 1,
                'is_active'        => 1,
                'updated_at'       => $now,
            ];

            if ($existing === null) {
                $payload['code']       = $code;
                $payload['created_at'] = $now;
                $this->db->table('roles')->insert($payload);
                $ids[$code] = (int) $this->db->insertID();
            } else {
                $this->db->table('roles')->where('id', $existing['id'])->update($payload);
                $ids[$code] = (int) $existing['id'];
            }
        }

        // Keep legacy roles inactive when re-seeding an upgraded database.
        $this->db->table('roles')
            ->whereIn('code', PermissionCatalog::LEGACY_ROLE_CODES)
            ->update([
                'is_active'  => 0,
                'updated_at' => $now,
            ]);

        return $ids;
    }

    private function seedCategories(string $now): void
    {
        $categories = [
            ['SEKOLAH', 'Sekolah', 'PENDIDIKAN_AL_AZHAR', 'Kepala Sekolah', 'Unit sekolah umum atau jenjang pendidikan mitra.', 5],
            ['TKIA', 'TK Islam Al Azhar', 'PENDIDIKAN_AL_AZHAR', 'Kepala Sekolah', 'Unit pendidikan anak usia dini di jaringan Al Azhar.', 10],
            ['SDIA', 'SD Islam Al Azhar', 'PENDIDIKAN_AL_AZHAR', 'Kepala Sekolah', 'Unit sekolah dasar Islam Al Azhar.', 20],
            ['SMPIA', 'SMP Islam Al Azhar', 'PENDIDIKAN_AL_AZHAR', 'Kepala Sekolah', 'Unit sekolah menengah pertama Islam Al Azhar.', 30],
            ['SMAIA', 'SMA Islam Al Azhar', 'PENDIDIKAN_AL_AZHAR', 'Kepala Sekolah', 'Unit sekolah menengah atas Islam Al Azhar.', 40],
            ['YAYASAN', 'Yayasan Mitra', 'YAYASAN_LEMBAGA', 'Ketua Yayasan', 'Yayasan pendidikan, sosial, atau keagamaan bermitra.', 50],
            ['LEMBAGA_SOSIAL', 'Lembaga Sosial', 'YAYASAN_LEMBAGA', 'Direktur Lembaga', 'Lembaga filantropi atau sosial kemasyarakatan.', 60],
            ['MASJID', 'Masjid / Musholla', 'RUMAH_IBADAH', 'Ketua DKM', 'Pengurus masjid atau musholla pengelola zakat.', 70],
            ['MAJELIS_TAKLIM', 'Majelis Taklim', 'RUMAH_IBADAH', 'Ketua Majelis Taklim', 'Kelompok pengajian dan pembinaan umat.', 80],
            ['KOMUNITAS', 'Komunitas / Relawan', 'KOMUNITAS_UMUM', 'Koordinator Komunitas', 'Komunitas sosial, alumni, atau relawan zakat.', 90],
            ['KORPORASI', 'Perusahaan / Korporasi', 'KORPORASI', 'Pimpinan Unit CSR', 'Unit pengelola zakat karyawan atau program CSR perusahaan.', 100],
        ];

        foreach ($categories as [$code, $name, $group, $leaderTitle, $desc, $order]) {
            $exists = $this->db->table('mpz_categories')->where('code', $code)->get()->getRowArray();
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

    private function seedRegions(string $now): void
    {
        $regions = [
            ['REG-PUSAT', 'YPI Al Azhar', 'Sekolah Pusat', 'CABANG', 'DKI Jakarta', 'blue', 'Koordinasi unit sekolah pusat Al Azhar.'],
            ['REG-KL', 'YPI Al Azhar', 'Kantor Layanan', 'CABANG', null, 'sky', 'Unit di bawah koordinasi kantor layanan LAZWAF Al Azhar.'],
            ['REG-DIY', null, 'Yogyakarta', 'MITRA', 'DI Yogyakarta', 'amber', 'Koordinasi wilayah Daerah Istimewa Yogyakarta.'],
            ['REG-JATENG', null, 'Jawa Tengah', 'MITRA', 'Jawa Tengah', 'emerald', 'Koordinasi wilayah Jawa Tengah.'],
            ['REG-JATIM', null, 'Jawa Timur', 'MITRA', 'Jawa Timur', 'teal', 'Koordinasi wilayah Jawa Timur.'],
            ['REG-SUMBAR', null, 'Sumatera Barat', 'MITRA', 'Sumatera Barat', 'violet', 'Koordinasi wilayah Sumatera Barat.'],
            ['REG-SULSEL', null, 'Sulawesi Selatan', 'MITRA', 'Sulawesi Selatan', 'rose', 'Koordinasi wilayah Sulawesi Selatan.'],
        ];

        foreach ($regions as [$code, $foundationName, $name, $relType, $province, $accentColor, $desc]) {
            $exists = $this->db->table('regions')->where('code', $code)->get()->getRowArray();
            if ($exists === null) {
                $this->db->table('regions')->insert([
                    'code'              => $code,
                    'foundation_name'   => $foundationName,
                    'name'              => $name,
                    'relationship_type' => $relType,
                    'province'          => $province,
                    'accent_color'      => $accentColor,
                    'description'       => $desc,
                    'status'            => 'ACTIVE',
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);
            } else {
                $updates = [];
                if (empty($exists['accent_color']) && $accentColor !== null) {
                    $updates['accent_color'] = $accentColor;
                }
                if (empty($exists['foundation_name']) && $foundationName !== null) {
                    $updates['foundation_name'] = $foundationName;
                }
                if (! empty($updates)) {
                    $updates['updated_at'] = $now;
                    $this->db->table('regions')->where('id', $exists['id'])->update($updates);
                }
            }
        }
    }

    private function seedPrograms(string $now): void
    {
        $services = [
            ['RAMADAN', 'Amaliyah Ramadan', 'Penghimpunan zakat fitrah, maal, infaq, fidyah, wakaf, dan kebencanaan pada periode Ramadan.', 10],
            ['QURBAN', 'Amaliyah Qurban', 'Penghimpunan qurban melalui LAZ maupun melalui unit mitra dengan pengembalian.', 20],
            ['ZISWAF', 'ZISWAF Reguler', 'Penghimpunan zakat maal, infaq, wakaf, dan kebencanaan sepanjang tahun.', 30],
        ];

        $serviceIds = [];
        foreach ($services as [$code, $name, $desc, $order]) {
            $existing = $this->db->table('services')->where('code', $code)->get()->getRowArray();
            if ($existing === null) {
                $this->db->table('services')->insert([
                    'code'        => $code,
                    'name'        => $name,
                    'description' => $desc,
                    'is_active'   => 1,
                    'sort_order'  => $order,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
                $serviceIds[$code] = (int) $this->db->insertID();
            } else {
                $serviceIds[$code] = (int) $existing['id'];
            }
        }

        $periods = [
            ['RAMADAN-1447H', 'RAMADAN', 'Amaliyah Ramadan 1447 H', '1447 H', 2026, '2026-01-01', '2026-06-30', '2026-07-15', 'OPEN'],
            ['QURBAN-1447H', 'QURBAN', 'Amaliyah Qurban 1447 H', '1447 H', 2026, '2026-03-01', '2026-07-31', '2026-08-15', 'OPEN'],
            ['ZISWAF-2026', 'ZISWAF', 'ZISWAF Reguler 2026', null, 2026, '2026-01-01', '2026-12-31', '2027-01-15', 'OPEN'],
        ];

        $periodIds = [];
        foreach ($periods as [$code, $serviceCode, $name, $hijri, $year, $start, $end, $closing, $status]) {
            $existing = $this->db->table('periods')->where('code', $code)->get()->getRowArray();
            if ($existing === null) {
                $this->db->table('periods')->insert([
                    'code'           => $code,
                    'service_id'     => $serviceIds[$serviceCode],
                    'name'           => $name,
                    'hijri_label'    => $hijri,
                    'gregorian_year' => $year,
                    'starts_at'      => $start,
                    'ends_at'        => $end,
                    'closing_at'     => $closing,
                    'timezone'       => 'Asia/Jakarta',
                    'status'         => $status,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ]);
                $periodIds[$code] = (int) $this->db->insertID();
            } else {
                $periodIds[$code] = (int) $existing['id'];
            }
        }

        // Default basis points follow PRD section 6.4 audit notes (1250 bps = 12.5%, 2000 bps = 20%).
        $rulesByPeriod = [
            'RAMADAN-1447H' => [
                ['ZAKAT_FITRAH', 'Zakat Fitrah', 0, 1, 1],
                ['ZAKAT_MAAL', 'Zakat Maal', 1250, 1, 1],
                ['INFAQ', 'Infaq', 2000, 1, 1],
                ['INFAQ_KHUSUS', 'Infaq Khusus', 0, 1, 1],
                ['FIDYAH', 'Fidyah', 10000, 1, 0],
                ['WAKAF_UMUM', 'Wakaf Umum', 10000, 1, 0],
                ['WAKAF_KHUSUS', 'Wakaf Khusus', 10000, 1, 0],
                ['KEBENCANAAN_NAS', 'Kebencanaan (Nasional)', 10000, 1, 0],
                ['KEBENCANAAN_INT', 'Kebencanaan (Internasional)', 10000, 1, 0],
            ],
            'ZISWAF-2026' => [
                ['ZAKAT_MAAL', 'Zakat Maal', 1250, 1, 1],
                ['INFAQ', 'Infaq', 2000, 1, 1],
                ['INFAQ_KHUSUS', 'Infaq Khusus', 0, 1, 1],
                ['WAKAF_UMUM', 'Wakaf Umum', 10000, 1, 0],
                ['WAKAF_KHUSUS', 'Wakaf Khusus', 10000, 1, 0],
                ['KEBENCANAAN_NAS', 'Kebencanaan (Nasional)', 10000, 1, 0],
                ['KEBENCANAAN_INT', 'Kebencanaan (Internasional)', 10000, 1, 0],
            ],
            'QURBAN-1447H' => [
                ['QURBAN_LAZ', 'Qurban Melalui LAZ', 10000, 0, 0],
                ['QURBAN_MITRA', 'Qurban Melalui Mitra (Pengembalian)', 1000, 1, 1],
            ],
        ];

        foreach ($rulesByPeriod as $periodCode => $rules) {
            foreach ($rules as [$akadCode, $akadName, $bps, $allowOverride, $requiresAccount]) {
                $exists = $this->db->table('akad_rules')
                    ->where('period_id', $periodIds[$periodCode])
                    ->where('akad_code', $akadCode)
                    ->where('version', 1)
                    ->get()
                    ->getRowArray();

                if ($exists === null) {
                    $this->db->table('akad_rules')->insert([
                        'period_id'               => $periodIds[$periodCode],
                        'akad_code'               => $akadCode,
                        'akad_name'               => $akadName,
                        'default_laz_bps'         => $bps,
                        'allow_admin_override'    => $allowOverride,
                        'requires_return_account' => $requiresAccount,
                        'version'                 => 1,
                        'effective_from'          => $periodCode === 'QURBAN-1447H' ? '2026-03-01' : '2026-01-01',
                        'status'                  => 'APPROVED',
                        'policy_ref'              => 'Acuan awal PRD As-Is (menunggu pengesahan kebijakan Q04)',
                        'created_at'              => $now,
                        'updated_at'              => $now,
                    ]);
                }
            }
        }
    }

    private function seedBootstrapUsers(array $roleIds, string $now, string $today): void
    {
        $password    = 'password';
        $jatengRow   = $this->db->table('regions')->where('code', 'REG-JATENG')->get()->getRowArray();
        $jatengRegId = $jatengRow !== null ? (int) $jatengRow['id'] : null;

        $users = [
            [
                'email'       => 'superadmin@lazwaf-alazhar.local',
                'username'    => 'superadmin',
                'full_name'   => 'Akun Bootstrap Superadmin',
                'assignments' => [
                    ['role' => PermissionCatalog::ROLE_SUPER_ADMIN, 'scope_type' => 'GLOBAL', 'scope_region_id' => null],
                ],
            ],
            [
                'email'       => 'admin.laz@lazwaf-alazhar.local',
                'username'    => 'admin.laz',
                'full_name'   => 'Akun Bootstrap Admin LAZ',
                'assignments' => [
                    ['role' => PermissionCatalog::ROLE_ADMIN_LAZ, 'scope_type' => 'GLOBAL', 'scope_region_id' => null],
                ],
            ],
            [
                'email'       => 'keuangan@lazwaf-alazhar.local',
                'username'    => 'keuangan',
                'full_name'   => 'Akun Bootstrap Admin LAZ (Keuangan)',
                'assignments' => [
                    ['role' => PermissionCatalog::ROLE_ADMIN_LAZ, 'scope_type' => 'GLOBAL', 'scope_region_id' => null],
                ],
            ],
        ];

        if ($jatengRegId !== null) {
            $users[] = [
                'email'       => 'koordinator@lazwaf-alazhar.local',
                'username'    => 'koordinator',
                'full_name'   => 'Akun Bootstrap Koordinator Regional',
                'assignments' => [
                    ['role' => PermissionCatalog::ROLE_KOORDINATOR_REGIONAL, 'scope_type' => 'REGION', 'scope_region_id' => $jatengRegId],
                ],
            ];
        }

        foreach ($users as $item) {
            $existing     = $this->db->table('users')->where('email', $item['email'])->get()->getRowArray();
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            if ($existing === null) {
                $this->db->table('users')->insert([
                    'email'                 => $item['email'],
                    'username'              => $item['username'],
                    'full_name'             => $item['full_name'],
                    'password_hash'         => $passwordHash,
                    'must_change_password'  => 0,
                    'status'                => 'ACTIVE',
                    'email_verified_at'     => $now,
                    'failed_login_attempts' => 0,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ]);
                $userId = (int) $this->db->insertID();
            } else {
                $userId = (int) $existing['id'];
                $this->db->table('users')->where('id', $userId)->update([
                    'username'              => $item['username'],
                    'password_hash'         => $passwordHash,
                    'must_change_password'  => 0,
                    'status'                => 'ACTIVE',
                    'failed_login_attempts' => 0,
                    'locked_until'          => null,
                    'deleted_at'            => null,
                    'updated_at'            => $now,
                ]);
            }

            foreach ($item['assignments'] as $grant) {
                $roleId = $roleIds[$grant['role']];
                $query  = $this->db->table('user_role_assignments')
                    ->where('user_id', $userId)
                    ->where('role_id', $roleId)
                    ->where('scope_type', $grant['scope_type'])
                    ->where('revoked_at', null);

                if ($grant['scope_region_id'] !== null) {
                    $query->where('scope_region_id', $grant['scope_region_id']);
                }

                $assigned = $query->get()->getRowArray();
                if ($assigned === null) {
                    $this->db->table('user_role_assignments')->insert([
                        'user_id'         => $userId,
                        'role_id'         => $roleId,
                        'scope_type'      => $grant['scope_type'],
                        'scope_region_id' => $grant['scope_region_id'],
                        'scope_group_id'  => null,
                        'valid_from'      => $today,
                        'assigned_reason' => 'Bootstrap pengembangan lokal',
                        'created_at'      => $now,
                        'updated_at'      => $now,
                    ]);
                }
            }
        }
    }
}
