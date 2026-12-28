<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class SyncRegionFoundations extends Migration
{
    public function up()
    {
        $db          = $this->db;
        $foundations = $db->table('mpz_foundations');
        $names       = $db->table('regions')->select('foundation_name')->distinct()
            ->where('foundation_name !=', '')->get()->getResultArray();
        $names[] = ['foundation_name' => 'YPI Al Azhar'];

        foreach ($names as $row) {
            $name = trim((string) $row['foundation_name']);
            if ($name !== '' && $foundations->where('name', $name)->countAllResults() === 0) {
                $foundations->insert(['name' => $name]);
            }
        }

        $legacy = 'Yayasan Pesantren Islam Al Azhar';
        $db->table('regions')->where('foundation_name', $legacy)->update(['foundation_name' => 'YPI Al Azhar']);
        $db->table('mpz_units')->where('foundation_name', $legacy)->update(['foundation_name' => 'YPI Al Azhar']);

        $old = $db->table('mpz_foundations')->where('name', $legacy)->get()->getRowArray();
        if ($old !== null) {
            $used = $db->table('regions')->where('foundation_name', $legacy)->countAllResults()
                + $db->table('mpz_units')->where('foundation_name', $legacy)->countAllResults();
            if ($used === 0) {
                $db->table('mpz_foundations')->where('id', $old['id'])->delete();
            }
        }
    }

    public function down()
    {
        // Data normalization is intentionally not reverted.
    }
}
