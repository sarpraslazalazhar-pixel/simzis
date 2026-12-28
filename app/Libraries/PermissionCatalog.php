<?php

namespace App\Libraries;

/**
 * Single source of truth for the 4 active roles (PRD §4.2),
 * simplified sidebar-menu access modes (Tidak Ada / Baca / Kelola),
 * and server-side guardrails preventing privilege escalation or scope drift.
 */
final class PermissionCatalog
{
    public const ROLE_SUPER_ADMIN          = 'super_admin';
    public const ROLE_ADMIN_LAZ            = 'admin_laz';
    public const ROLE_KOORDINATOR_REGIONAL = 'koordinator_regional';
    public const ROLE_MPZ                  = 'mpz';

    /** @var list<string> */
    public const ACTIVE_ROLE_CODES = [
        self::ROLE_SUPER_ADMIN,
        self::ROLE_ADMIN_LAZ,
        self::ROLE_KOORDINATOR_REGIONAL,
        self::ROLE_MPZ,
    ];

    /** @var list<string> */
    public const LEGACY_ROLE_CODES = [
        'manajemen',
        'verifikator',
        'keuangan_pencatat',
        'keuangan_pengesah',
    ];

    public const MODE_NONE   = 'none';
    public const MODE_READ   = 'read';
    public const MODE_MANAGE = 'manage';

    /**
     * Simplified menu-level module matrix rendered directly inside Create/Edit Admin.
     *
     * @return list<array{
     *     key: string,
     *     group: string,
     *     label: string,
     *     icon: string,
     *     read_perms: list<string>,
     *     manage_perms: list<string>,
     *     koord_allowed: bool,
     *     superadmin_only?: bool
     * }>
     */
    public static function menuModules(): array
    {
        return [
            [
                'key'           => 'beranda',
                'group'         => 'Utama',
                'label'         => 'Beranda',
                'icon'          => 'space_dashboard',
                'read_perms'    => ['dashboard.view'],
                'manage_perms'  => [],
                'koord_allowed' => true,
            ],
            [
                'key'           => 'mpz',
                'group'         => 'Manajemen MPZ',
                'label'         => 'Data MPZ & Rekening',
                'icon'          => 'account_balance',
                'read_perms'    => ['mpz.read'],
                'manage_perms'  => ['mpz.read', 'mpz.manage', 'bank_accounts.manage', 'bank_accounts.verify'],
                'koord_allowed' => true,
            ],
            [
                'key'           => 'sekolah',
                'group'         => 'Manajemen MPZ',
                'label'         => 'Sekolah Al Azhar',
                'icon'          => 'school',
                'read_perms'    => ['schools.read'],
                'manage_perms'  => ['schools.read', 'schools.manage'],
                'koord_allowed' => false,
            ],
            [
                'key'           => 'maps',
                'group'         => 'Manajemen MPZ',
                'label'         => 'Maps Sebaran MPZ',
                'icon'          => 'pin_drop',
                'read_perms'    => ['maps.read'],
                'manage_perms'  => [],
                'koord_allowed' => true,
            ],
            [
                'key'           => 'onboarding',
                'group'         => 'Manajemen MPZ',
                'label'         => 'Antrean Onboarding',
                'icon'          => 'how_to_reg',
                'read_perms'    => [],
                'manage_perms'  => ['onboarding.review'],
                'koord_allowed' => false,
            ],
            [
                'key'           => 'input_setoran',
                'group'         => 'Penghimpunan',
                'label'         => 'Input Setoran',
                'icon'          => 'volunteer_activism',
                'read_perms'    => [],
                'manage_perms'  => ['collections.submit'],
                'koord_allowed' => false,
            ],
            [
                'key'           => 'riwayat',
                'group'         => 'Penghimpunan',
                'label'         => 'Riwayat Penghimpunan',
                'icon'          => 'receipt_long',
                'read_perms'    => ['collections.read'],
                'manage_perms'  => ['collections.read', 'collections.manage'],
                'koord_allowed' => true,
            ],
            [
                'key'           => 'verifikasi',
                'group'         => 'Penghimpunan',
                'label'         => 'Verifikasi Setoran',
                'icon'          => 'fact_check',
                'read_perms'    => [],
                'manage_perms'  => ['collections.read', 'collections.verify'],
                'koord_allowed' => false,
            ],
            [
                'key'           => 'pengembalian',
                'group'         => 'Penghimpunan',
                'label'         => 'Pengembalian Dana',
                'icon'          => 'payments',
                'read_perms'    => ['refunds.read'],
                'manage_perms'  => ['refunds.read', 'refunds.manage'],
                'koord_allowed' => true,
            ],
            [
                'key'           => 'program',
                'group'         => 'Program & Katalog',
                'label'         => 'Layanan, Tarif & Katalog Qurban',
                'icon'          => 'tune',
                'read_perms'    => ['programs.read', 'master.read'],
                'manage_perms'  => ['programs.read', 'programs.manage', 'programs.approve', 'master.read', 'master.manage'],
                'koord_allowed' => true,
            ],
            [
                'key'           => 'pengguna_mpz',
                'group'         => 'Akses & Sistem',
                'label'         => 'Kelola Pengguna MPZ',
                'icon'          => 'manage_accounts',
                'read_perms'    => [],
                'manage_perms'  => ['mpz_users.manage'],
                'koord_allowed' => false,
            ],
            [
                'key'             => 'pengguna_admin',
                'group'           => 'Akses & Sistem',
                'label'           => 'Kelola Pengguna Admin',
                'icon'            => 'admin_panel_settings',
                'read_perms'      => [],
                'manage_perms'    => ['users.manage', 'roles.manage'],
                'koord_allowed'   => false,
                'superadmin_only' => true,
            ],
            [
                'key'           => 'audit',
                'group'         => 'Akses & Sistem',
                'label'         => 'Jejak Audit',
                'icon'          => 'history',
                'read_perms'    => ['audit.read'],
                'manage_perms'  => [],
                'koord_allowed' => false,
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function allPermissionKeys(): array
    {
        $keys = [];
        foreach (self::menuModules() as $mod) {
            foreach (array_merge($mod['read_perms'], $mod['manage_perms']) as $perm) {
                $keys[$perm] = true;
            }
        }
        // Keep legacy groups permissions recognized for backward compatibility if queried.
        $keys['groups.read']   = true;
        $keys['groups.manage'] = true;

        return array_keys($keys);
    }

    /**
     * @return list<string>
     */
    public static function readOnlyPermissionKeys(): array
    {
        $keys = [];
        foreach (self::menuModules() as $mod) {
            if (! $mod['koord_allowed']) {
                continue;
            }
            foreach ($mod['read_perms'] as $perm) {
                $keys[$perm] = true;
            }
        }

        return array_keys($keys);
    }

    /**
     * @return array<string, array{
     *     name: string,
     *     description: string,
     *     scope_mode: string,
     *     locked_all: bool,
     *     read_only: bool,
     *     badge_class: string,
     *     scope_label: string
     * }>
     */
    public static function rolesMeta(): array
    {
        return [
            self::ROLE_SUPER_ADMIN => [
                'name'        => 'Superadmin',
                'description' => 'Akses penuh ke seluruh modul, akun semua peran, dan jejak audit.',
                'scope_mode'  => 'GLOBAL',
                'locked_all'  => true,
                'read_only'   => false,
                'badge_class' => 'bg-violet-100 text-violet-900',
                'scope_label' => 'Global (Penuh)',
            ],
            self::ROLE_ADMIN_LAZ => [
                'name'        => 'Admin LAZ',
                'description' => 'Akses operasional global sesuai mode Baca/Kelola tiap menu yang diatur di akunnya.',
                'scope_mode'  => 'GLOBAL',
                'locked_all'  => false,
                'read_only'   => false,
                'badge_class' => 'bg-blue-100 text-blue-900',
                'scope_label' => 'Global Operasional',
            ],
            self::ROLE_KOORDINATOR_REGIONAL => [
                'name'        => 'Koordinator Regional',
                'description' => 'Hanya dapat melihat (read-only) unit MPZ yang dipilih di bawah koordinasinya.',
                'scope_mode'  => 'REGIONAL',
                'locked_all'  => false,
                'read_only'   => true,
                'badge_class' => 'bg-emerald-100 text-emerald-900',
                'scope_label' => 'MPZ Binaan (Read-only)',
            ],
            self::ROLE_MPZ => [
                'name'        => 'Mitra MPZ',
                'description' => 'Mengakses profil, rekening, input setoran, dan riwayat khusus unit MPZ miliknya.',
                'scope_mode'  => 'UNIT',
                'locked_all'  => false,
                'read_only'   => false,
                'badge_class' => 'bg-sky-100 text-sky-900',
                'scope_label' => 'Unit Sendiri',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function roleMeta(string $roleCode): ?array
    {
        return self::rolesMeta()[$roleCode] ?? null;
    }

    /**
     * Default menu modes ('none' | 'read' | 'manage') for each role preset.
     *
     * @return array<string, string>
     */
    public static function defaultMenuModesForRole(string $roleCode): array
    {
        $modes = [];
        foreach (self::menuModules() as $mod) {
            $modes[$mod['key']] = self::MODE_NONE;
        }

        if ($roleCode === self::ROLE_SUPER_ADMIN) {
            foreach (self::menuModules() as $mod) {
                $modes[$mod['key']] = $mod['manage_perms'] !== [] ? self::MODE_MANAGE : self::MODE_READ;
            }
            return $modes;
        }

        if ($roleCode === self::ROLE_ADMIN_LAZ) {
            $modes['beranda']       = self::MODE_READ;
            $modes['mpz']           = self::MODE_MANAGE;
            $modes['sekolah']       = self::MODE_MANAGE;
            $modes['maps']          = self::MODE_READ;
            $modes['onboarding']    = self::MODE_MANAGE;
            $modes['input_setoran'] = self::MODE_MANAGE;
            $modes['riwayat']       = self::MODE_MANAGE;
            $modes['verifikasi']    = self::MODE_MANAGE;
            $modes['pengembalian']  = self::MODE_MANAGE;
            $modes['program']       = self::MODE_READ;
            $modes['pengguna_mpz']  = self::MODE_MANAGE;
            return $modes;
        }

        if ($roleCode === self::ROLE_KOORDINATOR_REGIONAL) {
            $modes['beranda']      = self::MODE_READ;
            $modes['mpz']          = self::MODE_READ;
            $modes['maps']         = self::MODE_READ;
            $modes['riwayat']      = self::MODE_READ;
            $modes['pengembalian'] = self::MODE_READ;
            return $modes;
        }

        return $modes;
    }

    /**
     * Convert a flat permission array into per-menu modes ('none' | 'read' | 'manage').
     *
     * @param list<string> $permissions
     *
     * @return array<string, string>
     */
    public static function permissionsToMenuModes(array $permissions): array
    {
        $set   = array_flip($permissions);
        $modes = [];

        foreach (self::menuModules() as $mod) {
            $key = $mod['key'];
            if ($mod['manage_perms'] !== [] && self::containsAll($set, $mod['manage_perms'])) {
                $modes[$key] = self::MODE_MANAGE;
            } elseif ($mod['read_perms'] !== [] && self::containsAll($set, $mod['read_perms'])) {
                $modes[$key] = self::MODE_READ;
            } else {
                $modes[$key] = self::MODE_NONE;
            }
        }

        return $modes;
    }

    /**
     * Convert submitted menu modes ('none' | 'read' | 'manage') into sanitized permission keys.
     *
     * @param array<string, mixed> $submittedModes
     *
     * @return list<string>
     */
    public static function menuModesToPermissions(string $roleCode, array $submittedModes): array
    {
        if ($roleCode === self::ROLE_SUPER_ADMIN) {
            return self::allPermissionKeys();
        }

        $perms = [];
        foreach (self::menuModules() as $mod) {
            $key  = $mod['key'];
            $mode = strtolower(trim((string) ($submittedModes[$key] ?? self::MODE_NONE)));

            if (! empty($mod['superadmin_only'])) {
                continue;
            }
            if ($roleCode === self::ROLE_KOORDINATOR_REGIONAL) {
                if (! $mod['koord_allowed']) {
                    continue;
                }
                if ($mode !== self::MODE_NONE && $mod['read_perms'] !== []) {
                    foreach ($mod['read_perms'] as $p) {
                        $perms[$p] = true;
                    }
                }
                continue;
            }

            if ($mode === self::MODE_MANAGE && $mod['manage_perms'] !== []) {
                foreach ($mod['manage_perms'] as $p) {
                    $perms[$p] = true;
                }
            } elseif ($mode === self::MODE_READ && $mod['read_perms'] !== []) {
                foreach ($mod['read_perms'] as $p) {
                    $perms[$p] = true;
                }
            } elseif ($mode === self::MODE_MANAGE && $mod['read_perms'] !== []) {
                foreach ($mod['read_perms'] as $p) {
                    $perms[$p] = true;
                }
            }
        }

        return self::sanitizeRuntimePermissions($roleCode, array_keys($perms));
    }

    /**
     * Human-readable summary badges for the active menu modes of an account.
     *
     * @param list<string> $permissions
     *
     * @return list<array{label: string, mode: string}>
     */
    public static function summarizeMenuAccess(string $roleCode, array $permissions): array
    {
        if ($roleCode === self::ROLE_SUPER_ADMIN) {
            return [['label' => 'Semua Modul', 'mode' => self::MODE_MANAGE]];
        }

        $modes = self::permissionsToMenuModes($permissions);
        $out   = [];
        foreach (self::menuModules() as $mod) {
            $m = $modes[$mod['key']] ?? self::MODE_NONE;
            if ($m !== self::MODE_NONE) {
                $out[] = ['label' => $mod['label'], 'mode' => $m];
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    public static function allowedPermissionsForRole(string $roleCode): array
    {
        return match ($roleCode) {
            self::ROLE_SUPER_ADMIN => self::allPermissionKeys(),
            self::ROLE_ADMIN_LAZ => array_values(array_filter(
                self::allPermissionKeys(),
                static fn (string $k): bool => ! in_array($k, ['users.manage', 'roles.manage'], true)
            )),
            self::ROLE_KOORDINATOR_REGIONAL => self::readOnlyPermissionKeys(),
            self::ROLE_MPZ => [
                'dashboard.view',
                'mpz.read',
                'bank_accounts.manage',
                'collections.read',
                'collections.submit',
                'refunds.read',
            ],
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    public static function defaultPermissionsForRole(string $roleCode): array
    {
        if ($roleCode === self::ROLE_SUPER_ADMIN) {
            return self::allPermissionKeys();
        }
        if ($roleCode === self::ROLE_MPZ) {
            return [
                'dashboard.view',
                'mpz.read',
                'bank_accounts.manage',
                'collections.read',
                'collections.submit',
                'refunds.read',
            ];
        }

        return self::menuModesToPermissions($roleCode, self::defaultMenuModesForRole($roleCode));
    }

    /**
     * @param list<string> $rawPermissions
     *
     * @return list<string>
     */
    public static function sanitizeRuntimePermissions(string $roleCode, array $rawPermissions): array
    {
        if ($roleCode === self::ROLE_SUPER_ADMIN) {
            return self::allPermissionKeys();
        }

        $allowed = array_flip(self::allowedPermissionsForRole($roleCode));
        $result  = [];
        foreach ($rawPermissions as $perm) {
            if (is_string($perm) && isset($allowed[$perm])) {
                $result[$perm] = true;
            }
        }

        return array_keys($result);
    }

    /**
     * Allowed scope_type values for each active role.
     * Koordinator Regional supports direct UNIT picks (plus legacy REGION/GROUP), never GLOBAL.
     *
     * @return list<string>
     */
    public static function allowedScopesForRole(string $roleCode): array
    {
        return match ($roleCode) {
            self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN_LAZ => ['GLOBAL'],
            self::ROLE_KOORDINATOR_REGIONAL => ['UNIT', 'REGION', 'GROUP'],
            self::ROLE_MPZ => ['UNIT'],
            default => [],
        };
    }

    public static function isScopeAllowedForRole(string $roleCode, string $scopeType): bool
    {
        return in_array(strtoupper($scopeType), self::allowedScopesForRole($roleCode), true);
    }

    /**
     * @param array<string, int> $set
     * @param list<string>       $needles
     */
    private static function containsAll(array $set, array $needles): bool
    {
        foreach ($needles as $n) {
            if (! isset($set[$n])) {
                return false;
            }
        }

        return true;
    }
}
