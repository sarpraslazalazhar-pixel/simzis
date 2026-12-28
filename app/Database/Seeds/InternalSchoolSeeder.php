<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class InternalSchoolSeeder extends Seeder
{
    public function run()
    {
        $jsonPath = APPPATH . 'Data/al_azhar_schools.json';
        if (! is_file($jsonPath)) {
            return;
        }

        $rows = json_decode((string) file_get_contents($jsonPath), true);
        if (! is_array($rows) || $rows === []) {
            return;
        }

        $table = $this->db->table('internal_schools');
        $now   = gmdate('Y-m-d H:i:s');

        foreach ($rows as $row) {
            $name  = trim((string) ($row['name'] ?? ''));
            $level = strtoupper(trim((string) ($row['level'] ?? '')));
            $npsn  = trim((string) ($row['npsn'] ?? ''));
            if ($name === '' || $level === '') {
                continue;
            }

            $existing = null;
            if ($npsn !== '') {
                $existing = $table->where('npsn', $npsn)->get()->getRowArray();
            }
            if ($existing === null) {
                $existing = $this->db->table('internal_schools')
                    ->where('name', $name)
                    ->where('level', $level)
                    ->get()
                    ->getRowArray();
            }

            $payload = [
                'name'            => $name,
                'level'           => $level,
                'npsn'            => $npsn !== '' ? $npsn : null,
                'source_group'    => (string) ($row['source_group'] ?? 'Indikasi mitra'),
                'province'        => (string) ($row['province'] ?? ''),
                'city'            => (string) ($row['city'] ?? ''),
                'address'         => $row['address'] ?? null,
                'phone_primary'   => $row['phone_primary'] ?? null,
                'phone_secondary' => $row['phone_secondary'] ?? null,
                'email'           => $row['email'] ?? null,
                'email_type'      => $row['email_type'] ?? null,
                'referral_email'  => $row['referral_email'] ?? null,
                'referral_owner'  => $row['referral_owner'] ?? null,
                'maps_url'        => $row['maps_url'] ?? null,
                'phone_source'    => $row['phone_source'] ?? null,
                'email_source'    => $row['email_source'] ?? null,
                'profile_url'     => $row['profile_url'] ?? null,
                'notes'           => $row['notes'] ?? null,
                'updated_at'      => $now,
            ];

            if ($existing === null) {
                $payload['mpz_unit_id'] = null;
                $payload['created_at']  = $now;
                $this->db->table('internal_schools')->insert($payload);
            } else {
                // Keep mpz_unit_id, partnered_at, partnered_by untouched.
                $this->db->table('internal_schools')
                    ->where('id', (int) $existing['id'])
                    ->update($payload);
            }
        }
    }
}
