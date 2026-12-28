<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateMpzFoundations extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 160,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('name');
        $this->forge->createTable('mpz_foundations');

        $names = $this->db->table('mpz_units')->select('foundation_name')->distinct()
            ->where('foundation_name !=', '')->get()->getResultArray();
        $regionNames = $this->db->table('regions')->select('foundation_name')->distinct()
            ->where('foundation_name !=', '')->get()->getResultArray();
        $names = array_merge($names, $regionNames, [
            ['foundation_name' => 'YPI Al Azhar'],
        ]);
        $foundations = $this->db->table('mpz_foundations');
        foreach ($names as $row) {
            $name = $row['foundation_name'];
            if ($foundations->where('name', $name)->countAllResults() === 0) {
                $foundations->insert(['name' => $name]);
            }
        }
    }

    public function down()
    {
        $this->forge->dropTable('mpz_foundations', true);
    }
}
