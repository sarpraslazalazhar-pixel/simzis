<?php

namespace App\Libraries;

/**
 * Single source of truth for the 4 core roles (Superadmin, Koordinator Pusat,
 * Koordinator Regional, User MPZ), custom Data Rules scope enforcement,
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
     * Simplified menu-level module matrix rendered in Data Rules and Create/Edit Admin.
     *
     * @return list<array{
     *     key: string,
     *     group: string,
     *     label: string,
     *     icon: string,
     *     read_perms: list<string>,
     *     manage_perms: list<string>,
     *     koord_allowed: bool,
     *     unit_allowed?: bool,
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
                'unit_allowed'  => true,
            ],
            [
                'key'           => 'regional',
                'group'         => 'Master Data',
                'label'         => 'Data Regional',
                'icon'          => 'public',
                'read_perms'    => ['regions.read'],
                'manage_perms'  => ['regions.read', 'regions.manage'],
                'koord_allowed' => false,
            ],
            [
                'key'           => 'kanal',
                'group'         => 'Master Data',
                'label'         => 'Data Kanal (Internal / Eksternal)',
                'icon'          => 'hub',
                'read_perms'    => ['channels.read'],
                'manage_perms'  => ['channels.read', 'channels.manage'],
                'koord_allowed' => false,
            ],
            [
                'key'           => 'kategori',
                'group'         => 'Master Data',
                'label'         => 'Data Kategori MPZ',
                'icon'          => 'category',
                'read_perms'    => ['categories.read'],
                'manage_perms'  => ['categories.read', 'categories.manage'],
                'koord_allowed' => false,
            ],
            [
                'key'           => 'sekolah',
                'group'         => 'Master Data',
                'label'         => 'Data Sekolah',
                'icon'          => 'school',
                'read_perms'    => ['schools.read'],
                'manage_perms'  => ['schools.read', 'schools.manage'],
                'koord_allowed' => false,
            ],
            [
                'key'           => 'layanan',
                'group'         => 'Master Data',
                'label'         => 'Data Layanan',
                'icon'          => 'layers',
                'read_perms'    => ['services.read'],
                'manage_perms'  => ['services.read', 'services.manage'],
                'koord_allowed' => false,
            ],
            [
                'key'           => 'akad',
                'group'         => 'Master Data',
                'label'         => 'Data Akad & Katalog Qurban',
                'icon'          => 'account_tree',
                'read_perms'    => ['akad.read'],
                'manage_perms'  => ['akad.read', 'akad.manage'],
                'koord_allowed' => false,
            ],
            [
                'key'           => 'campaign',
                'group'         => 'Master Data',
                'label'         => 'Data Campaign',
                'icon'          => 'campaign',
                'read_perms'    => ['campaigns.read'],
                'manage_perms'  => ['campaigns.read', 'campaigns.manage'],
                'koord_allowed' => true,
                'unit_allowed'  => true,
            ],
            [
                'key'           => 'mpz',
                'group'         => 'Manajemen MPZ',
                'label'         => 'Data MPZ & Rekening',
                'icon'          => 'account_balance',
                'read_perms'    => ['mpz.read'],
                'manage_perms'  => ['mpz.read', 'mpz.manage', 'bank_accounts.manage', 'bank_accounts.verify'],
                'koord_allowed' => true,
                'unit_allowed'  => true,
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
                'group'         => 'Penghimpunan & Transaksi',
                'label'         => 'Input Transaksi / Setoran',
                'icon'          => 'volunteer_activism',
                'read_perms'    => [],
                'manage_perms'  => ['collections.submit'],
                'koord_allowed' => false,
                'unit_allowed'  => true,
            ],
            [
                'key'           => 'riwayat',
                'group'         => 'Penghimpunan & Transaksi',
                'label'         => 'Data Transaksi / Riwayat',
                'icon'          => 'receipt_long',
                'read_perms'    => ['collections.read'],
                'manage_perms'  => ['collections.read', 'collections.manage'],
                'koord_allowed' => true,
                'unit_allowed'  => true,
            ],
            [
                'key'           => 'verifikasi',
                'group'         => 'Penghimpunan & Transaksi',
                'label'         => 'Verifikasi Setoran',
                'icon'          => 'fact_check',
                'read_perms'    => [],
                'manage_perms'  => ['collections.read', 'collections.verify'],
                'koord_allowed' => false,
            ],
            [
                'key'           => 'pengembalian',
                'group'         => 'Penghimpunan & Transaksi',
                'label'         => 'Pengembalian Dana',
                'icon'          => 'payments',
                'read_perms'    => ['refunds.read'],
                'manage_perms'  => ['refunds.read', 'refunds.manage'],
                'koord_allowed' => true,
                'unit_allowed'  => true,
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
                'key'             => 'rules',
                'group'           => 'Akses & Sistem',
                'label'           => 'Data Rules (Matriks Role)',
                'icon'            => 'policy',
                'read_perms'      => [],
                'manage_perms'    => ['rules.read', 'rules.manage'],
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
     * @return list<string>
     */
    public static function unitPermissionKeys(): array
    {
        return [
            'dashboard.view',
            'mpz.read',
            'bank_accounts.manage',
            'collections.read',
            'collections.submit',
            'refunds.read',
            'campaigns.read',
        ];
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
                'description' => 'Akses penuh ke seluruh modul, data master, rules, pengguna, dan jejak audit.',
                'scope_mode'  => 'GLOBAL',
                'locked_all'  => true,
                'read_only'   => false,
                'badge_class' => 'bg-violet-100 text-violet-900',
                'scope_label' => 'Global (Penuh)',
            ],
            self::ROLE_ADMIN_LAZ => [
                'name'        => 'Koordinator Pusat',
                'description' => 'Akses operasional pusat (global) sesuai mode Baca/Kelola tiap menu yang diatur di Data Rules.',
                'scope_mode'  => 'GLOBAL',
                'locked_all'  => false,
                'read_only'   => false,
                'badge_class' => 'bg-blue-100 text-blue-900',
                'scope_label' => 'Global (Pusat)',
            ],
            self::ROLE_KOORDINATOR_REGIONAL => [
                'name'        => 'Koordinator Regional',
                'description' => 'Hanya dapat melihat (read-only) unit MPZ dan transaksi di bawah Regional yang dipimpinnya.',
                'scope_mode'  => 'REGIONAL',
                'locked_all'  => false,
                'read_only'   => true,
                'badge_class' => 'bg-emerald-100 text-emerald-900',
                'scope_label' => 'Per Regional (Read-only)',
            ],
            self::ROLE_MPZ => [
                'name'        => 'User MPZ',
                'description' => 'Mengakses dashboard, profil, rekening, input setoran, dan riwayat khusus unit MPZ miliknya.',
                'scope_mode'  => 'UNIT',
                'locked_all'  => false,
                'read_only'   => false,
                'badge_class' => 'bg-sky-100 text-sky-900',
                'scope_label' => 'Unit MPZ Sendiri',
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

    public static function scopeModeForRole(string $roleCode, ?string $dbScopeMode = null): string
    {
        $meta = self::roleMeta($roleCode);
        if ($meta !== null) {
            return (string) $meta['scope_mode'];
        }
        $normalized = strtoupper(trim((string) $dbScopeMode));

        return in_array($normalized, ['GLOBAL', 'REGIONAL', 'UNIT'], true) ? $normalized : 'GLOBAL';
    }

    /**
     * Default menu modes ('none' | 'read' | 'manage') for each core role preset.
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
            $modes['regional']      = self::MODE_MANAGE;
            $modes['kanal']         = self::MODE_MANAGE;
            $modes['kategori']      = self::MODE_MANAGE;
            $modes['sekolah']       = self::MODE_MANAGE;
            $modes['layanan']       = self::MODE_MANAGE;
            $modes['akad']          = self::MODE_MANAGE;
            $modes['campaign']      = self::MODE_MANAGE;
            $modes['mpz']           = self::MODE_MANAGE;
            $modes['maps']          = self::MODE_READ;
            $modes['onboarding']    = self::MODE_MANAGE;
            $modes['input_setoran'] = self::MODE_MANAGE;
            $modes['riwayat']       = self::MODE_MANAGE;
            $modes['verifikasi']    = self::MODE_MANAGE;
            $modes['pengembalian']  = self::MODE_MANAGE;
            $modes['pengguna_mpz']  = self::MODE_MANAGE;
            return $modes;
        }

        if ($roleCode === self::ROLE_KOORDINATOR_REGIONAL) {
            $modes['beranda']      = self::MODE_READ;
            $modes['campaign']     = self::MODE_READ;
            $modes['mpz']          = self::MODE_READ;
            $modes['maps']         = self::MODE_READ;
            $modes['riwayat']      = self::MODE_READ;
            $modes['pengembalian'] = self::MODE_READ;
            return $modes;
        }

        if ($roleCode === self::ROLE_MPZ) {
            $modes['beranda']       = self::MODE_READ;
            $modes['campaign']      = self::MODE_READ;
            $modes['mpz']           = self::MODE_READ;
            $modes['input_setoran'] = self::MODE_MANAGE;
            $modes['riwayat']       = self::MODE_READ;
            $modes['pengembalian']  = self::MODE_READ;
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
    public static function menuModesToPermissions(string $roleCode, array $submittedModes, ?string $dbScopeMode = null): array
    {
        if ($roleCode === self::ROLE_SUPER_ADMIN) {
            return self::allPermissionKeys();
        }

        $scopeMode = self::scopeModeForRole($roleCode, $dbScopeMode);
        $perms     = [];

        foreach (self::menuModules() as $mod) {
            $key  = $mod['key'];
            $mode = strtolower(trim((string) ($submittedModes[$key] ?? self::MODE_NONE)));

            if (! empty($mod['superadmin_only'])) {
                continue;
            }
            if ($scopeMode === 'REGIONAL') {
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
            if ($scopeMode === 'UNIT' && empty($mod['unit_allowed'])) {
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

        return self::sanitizeRuntimePermissions($roleCode, array_keys($perms), $scopeMode);
    }

    /**
     * Human-readable summary badges for the active menu modes of an account or role.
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
    public static function allowedPermissionsForRole(string $roleCode, ?string $dbScopeMode = null): array
    {
        if ($roleCode === self::ROLE_SUPER_ADMIN) {
            return self::allPermissionKeys();
        }

        $scopeMode = self::scopeModeForRole($roleCode, $dbScopeMode);

        return match ($scopeMode) {
            'REGIONAL' => self::readOnlyPermissionKeys(),
            'UNIT'     => self::unitPermissionKeys(),
            default    => array_values(array_filter(
                self::allPermissionKeys(),
                static fn (string $k): bool => ! in_array($k, ['users.manage', 'roles.manage', 'rules.read', 'rules.manage'], true)
            )),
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
            return self::unitPermissionKeys();
        }

        return self::menuModesToPermissions($roleCode, self::defaultMenuModesForRole($roleCode));
    }

    /**
     * @param list<string> $rawPermissions
     *
     * @return list<string>
     */
    public static function sanitizeRuntimePermissions(string $roleCode, array $rawPermissions, ?string $dbScopeMode = null): array
    {
        if ($roleCode === self::ROLE_SUPER_ADMIN) {
            return self::allPermissionKeys();
        }

        $allowed = array_flip(self::allowedPermissionsForRole($roleCode, $dbScopeMode));
        $result  = [];
        foreach ($rawPermissions as $perm) {
            if (is_string($perm) && isset($allowed[$perm])) {
                $result[$perm] = true;
            }
        }

        return array_keys($result);
    }

    /**
     * Allowed scope_type values for each role (core or custom via scope_mode).
     *
     * @return list<string>
     */
    public static function allowedScopesForRole(string $roleCode, ?string $dbScopeMode = null): array
    {
        if ($roleCode === self::ROLE_SUPER_ADMIN || $roleCode === self::ROLE_ADMIN_LAZ) {
            return ['GLOBAL'];
        }
        if ($roleCode === self::ROLE_KOORDINATOR_REGIONAL) {
            return ['REGION', 'UNIT', 'GROUP'];
        }
        if ($roleCode === self::ROLE_MPZ) {
            return ['UNIT'];
        }

        return match (self::scopeModeForRole($roleCode, $dbScopeMode)) {
            'GLOBAL'   => ['GLOBAL'],
            'REGIONAL' => ['REGION', 'UNIT', 'GROUP'],
            'UNIT'     => ['UNIT'],
            default    => [],
        };
    }

    public static function isScopeAllowedForRole(string $roleCode, string $scopeType, ?string $dbScopeMode = null): bool
    {
        return in_array(strtoupper($scopeType), self::allowedScopesForRole($roleCode, $dbScopeMode), true);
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
