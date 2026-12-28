<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AlignOnboardingRequestsWithMpzForm extends Migration
{
    public function up()
    {
        $fieldsToAdd = [];

        $definitions = [
            'affiliation_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'internal_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'address' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'postal_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'null'       => true,
            ],
            'province' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'city' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'district' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'subdistrict' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'bank_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'bank_account_number_enc' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'bank_account_last4' => [
                'type'       => 'VARCHAR',
                'constraint' => 4,
                'null'       => true,
            ],
            'bank_account_holder' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'null'       => true,
            ],
        ];

        foreach ($definitions as $name => $spec) {
            if (! $this->db->fieldExists($name, 'onboarding_requests')) {
                $fieldsToAdd[$name] = $spec;
            }
        }

        if ($fieldsToAdd !== []) {
            $this->forge->addColumn('onboarding_requests', $fieldsToAdd);
        }

        if ($this->db->fieldExists('applicant_title', 'onboarding_requests')) {
            $this->forge->modifyColumn('onboarding_requests', [
                'applicant_title' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 120,
                    'null'       => true,
                ],
            ]);
        }
    }

    public function down()
    {
        $dropCols = [];
        foreach ([
            'bank_account_holder',
            'bank_account_last4',
            'bank_account_number_enc',
            'bank_name',
            'subdistrict',
            'district',
            'city',
            'province',
            'postal_code',
            'address',
            'internal_type',
            'affiliation_type',
        ] as $col) {
            if ($this->db->fieldExists($col, 'onboarding_requests')) {
                $dropCols[] = $col;
            }
        }

        if ($dropCols !== []) {
            $this->forge->dropColumn('onboarding_requests', $dropCols);
        }

        if ($this->db->fieldExists('applicant_title', 'onboarding_requests')) {
            $prefix = $this->db->DBPrefix;
            $this->db->query("UPDATE {$prefix}onboarding_requests SET applicant_title = '' WHERE applicant_title IS NULL");
            $this->forge->modifyColumn('onboarding_requests', [
                'applicant_title' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 120,
                    'null'       => false,
                ],
            ]);
        }
    }
}
