<?php

namespace App\Database\Migrations;

use App\Libraries\PermissionCatalog;
use CodeIgniter\Database\Migration;

class AlignFourRolesModuleMatrixAndGroupScope extends Migration
{
    private const MIGRATION_REASON = 'Migrasi peran lama ke 4 peran PRD';

    public function up()
    {
        $now   = gmdate('Y-m-d H:i:s');
        $today = date('Y-m-d');

        if (! $this->db->fieldExists('is_active', 'roles')) {
            $this->forge->addColumn('roles', [
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                    'null'       => false,
                ],
            ]);
        }

        if (! $this->db->fieldExists('scope_group_id', 'user_role_assignments')) {
            $this->forge->addColumn('user_role_assignments', [
                'scope_group_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
            ]);

            if ($this->db->DBDriver === 'MySQLi') {
                $prefix = $this->db->getPrefix();
                $ura    = $prefix . 'user_role_assignments';
                $grp    = $prefix . 'mpz_groups';
                $this->db->query("CREATE INDEX idx_ura_scope_group ON `{$ura}` (`scope_type`, `scope_group_id`)");
                $this->db->query("ALTER TABLE `{$ura}` ADD CONSTRAINT fk_ura_scope_group FOREIGN KEY (`scope_group_id`) REFERENCES `{$grp}`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE");
            }
        }

        // Upsert the 4 canonical active system roles matching PRD §4.2 & §5.2.
        $roleIds = [];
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
                $roleIds[$code] = (int) $this->db->insertID();
            } else {
                $this->db->table('roles')->where('id', $existing['id'])->update($payload);
                $roleIds[$code] = (int) $existing['id'];
            }
        }

        // Archive legacy roles (preserve rows to satisfy foreign keys on historical assignments/invitations).
        $legacyRows = $this->db->table('roles')
            ->whereIn('code', PermissionCatalog::LEGACY_ROLE_CODES)
            ->get()
            ->getResultArray();

        $legacyRoleIds = [];
        foreach ($legacyRows as $row) {
            $legacyRoleIds[] = (int) $row['id'];
            $this->db->table('roles')->where('id', $row['id'])->update([
                'is_active'  => 0,
                'updated_at' => $now,
            ]);
        }

        if ($legacyRoleIds !== [] && isset($roleIds[PermissionCatalog::ROLE_ADMIN_LAZ])) {
            $adminLazId = $roleIds[PermissionCatalog::ROLE_ADMIN_LAZ];
            $superId    = $roleIds[PermissionCatalog::ROLE_SUPER_ADMIN] ?? 0;

            $activeLegacy = $this->db->table('user_role_assignments')
                ->whereIn('role_id', $legacyRoleIds)
                ->where('revoked_at', null)
                ->get()
                ->getResultArray();

            $userIdsToMigrate = array_values(array_unique(array_map(
                static fn (array $a): int => (int) $a['user_id'],
                $activeLegacy
            )));

            foreach ($userIdsToMigrate as $userId) {
                $alreadyStaff = $this->db->table('user_role_assignments')
                    ->where('user_id', $userId)
                    ->whereIn('role_id', array_filter([$adminLazId, $superId]))
                    ->where('scope_type', 'GLOBAL')
                    ->where('revoked_at', null)
                    ->countAllResults();

                if ($alreadyStaff === 0) {
                    $this->db->table('user_role_assignments')->insert([
                        'user_id'         => $userId,
                        'role_id'         => $adminLazId,
                        'scope_type'      => 'GLOBAL',
                        'scope_unit_id'   => null,
                        'scope_region_id' => null,
                        'scope_group_id'  => null,
                        'valid_from'      => $today,
                        'assigned_reason' => self::MIGRATION_REASON,
                        'created_at'      => $now,
                        'updated_at'      => $now,
                    ]);
                }
            }

            if ($activeLegacy !== []) {
                $this->db->table('user_role_assignments')
                    ->whereIn('role_id', $legacyRoleIds)
                    ->where('revoked_at', null)
                    ->update([
                        'revoked_at' => $now,
                        'updated_at' => $now,
                    ]);
            }
        }
    }

    public function down()
    {
        $now = gmdate('Y-m-d H:i:s');

        $legacyRows = $this->db->table('roles')
            ->whereIn('code', PermissionCatalog::LEGACY_ROLE_CODES)
            ->get()
            ->getResultArray();

        $legacyRoleIds = array_map(static fn (array $r): int => (int) $r['id'], $legacyRows);

        if ($legacyRoleIds !== []) {
            $this->db->table('roles')
                ->whereIn('id', $legacyRoleIds)
                ->update([
                    'is_active'  => 1,
                    'updated_at' => $now,
                ]);

            $this->db->table('user_role_assignments')
                ->whereIn('role_id', $legacyRoleIds)
                ->update([
                    'revoked_at' => null,
                    'updated_at' => $now,
                ]);
        }

        $this->db->table('user_role_assignments')
            ->where('assigned_reason', self::MIGRATION_REASON)
            ->delete();

        $koordRole = $this->db->table('roles')->where('code', PermissionCatalog::ROLE_KOORDINATOR_REGIONAL)->get()->getRowArray();
        if ($koordRole !== null) {
            $hasAssignments = $this->db->table('user_role_assignments')->where('role_id', $koordRole['id'])->countAllResults();
            if ($hasAssignments === 0) {
                $this->db->table('roles')->where('id', $koordRole['id'])->delete();
            } else {
                $this->db->table('roles')->where('id', $koordRole['id'])->update(['is_active' => 0, 'updated_at' => $now]);
            }
        }

        if ($this->db->fieldExists('scope_group_id', 'user_role_assignments')) {
            if ($this->db->DBDriver === 'MySQLi') {
                $prefix = $this->db->getPrefix();
                $ura    = $prefix . 'user_role_assignments';
                $this->db->query("ALTER TABLE `{$ura}` DROP FOREIGN KEY fk_ura_scope_group");
                $this->db->query("DROP INDEX idx_ura_scope_group ON `{$ura}`");
            }
            $this->forge->dropColumn('user_role_assignments', 'scope_group_id');
        }

        if ($this->db->fieldExists('is_active', 'roles')) {
            $this->forge->dropColumn('roles', 'is_active');
        }
    }
}
