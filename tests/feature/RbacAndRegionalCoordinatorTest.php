<?php

namespace Tests\Feature;

use App\Database\Seeds\CoreSeeder;
use App\Libraries\AuditService;
use App\Libraries\AuthService;
use App\Libraries\DepositService;
use App\Libraries\PermissionCatalog;
use App\Models\MpzCategoryModel;
use App\Models\MpzUnitModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use App\Models\UserRoleAssignmentModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class RbacAndRegionalCoordinatorTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $seed        = CoreSeeder::class;
    protected $namespace   = 'App';

    private function sessionFor(string $username): array
    {
        $user = (new UserModel())->where('username', $username)->first();
        $this->assertNotNull($user, 'Pengguna tidak ditemukan: ' . $username);

        return ['user_id' => (int) $user['id'], 'last_activity_ts' => time()];
    }

    private function assertRouteNotFound(array $session, string $method, string $path): void
    {
        try {
            $res = $method === 'post'
                ? $this->withSession($session)->post($path, [csrf_token() => csrf_hash()])
                : $this->withSession($session)->get($path);
            $res->assertStatus(404);
        } catch (PageNotFoundException $e) {
            $this->assertStringContainsString(trim($path, '/'), $e->getMessage());
        }
    }

    private function submitDeposit(int $unitId, int $actorId): int
    {
        $file = $this->createMock(UploadedFile::class);
        $file->method('getMimeType')->willReturn('application/pdf');
        $file->expects($this->once())->method('move')->willReturn(true);

        return (new DepositService(new AuditService(), ['id' => $actorId]))->save([
            'unit_id'        => (string) $unitId,
            'service'        => 'ZISWAF',
            'items'          => ['INFAQ' => '250000'],
            'submission_key' => bin2hex(random_bytes(16)),
            'deposit_date'   => '2026-12-01',
        ], null, $file);
    }

    public function testFourCanonicalRolesAndRemovedPagesReturn404(): void
    {
        $activeRoles = (new RoleModel())->where('is_active', 1)->findAll();
        $codes       = array_column($activeRoles, 'code');
        sort($codes);
        $expected = PermissionCatalog::ACTIVE_ROLE_CODES;
        sort($expected);
        $this->assertSame($expected, $codes);

        $superSess = $this->sessionFor('superadmin');
        foreach (['beranda', 'mpz', 'maps', 'penghimpunan/input', 'penghimpunan/riwayat', 'penghimpunan/verifikasi', 'master/regional', 'master/kanal', 'master/kategori', 'master/akad', 'master/akad?tab=qurban', 'master/campaign', 'akses/onboarding', 'akses/pengguna', 'akses/pengguna?tab=admin', 'audit'] as $path) {
            $this->withSession($superSess)->get($path)->assertStatus(200);
        }

        $home = $this->withSession($superSess)->get('beranda');
        $home->assertDontSee('Hak Akses Modul', '#appSidebar');
        $home->assertDontSee('Grup / Regional MPZ', '#appSidebar');

        $adminTab = $this->withSession($superSess)->get('akses/pengguna?tab=admin');
        $adminTab->assertSee('Hak Akses Menu');
        $adminTab->assertSee('data-role-access-form="add"');
        $adminTab->assertSee('data-role-access-form="edit"');
        $adminTab->assertDontSee('Kelola Role');

        // Separate Hak Akses & Grup MPZ pages and legacy assignment routes are removed.
        foreach (['akses/hak-akses', 'akses/grup-mpz'] as $removedGet) {
            $this->assertRouteNotFound($superSess, 'get', $removedGet);
        }
        foreach (['akses/pengguna/1/penugasan', 'akses/penugasan/1/cabut'] as $removedPost) {
            $this->assertRouteNotFound($superSess, 'post', $removedPost);
        }
    }

    public function testPerAccountMenuModesControlAdminLazIndependentlyAndPreventEscalation(): void
    {
        $super     = (new UserModel())->where('username', 'superadmin')->first();
        $superSess = $this->sessionFor('superadmin');
        $adminRole = (new RoleModel())->where('code', PermissionCatalog::ROLE_ADMIN_LAZ)->first();

        // Create Admin A with minimal read-only MPZ access (no maps, onboarding, or audit).
        $this->withSession($superSess)->post('akses/pengguna', [
            csrf_token() => csrf_hash(),
            'user_group' => 'admin',
            'full_name'  => 'Admin Terbatas A',
            'email'      => 'admin.a@lazwaf.test',
            'username'   => 'admin.a',
            'role_id'    => (int) $adminRole['id'],
            'password'   => 'AdminPass#A1',
            'menu_modes' => [
                'beranda'       => 'read',
                'mpz'           => 'read',
                'maps'          => 'none',
                'onboarding'    => 'none',
                'input_setoran' => 'none',
                'riwayat'       => 'none',
                'verifikasi'    => 'none',
                'pengembalian'  => 'none',
                'program'       => 'none',
                'pengguna_mpz'  => 'none',
                'pengguna_admin'=> 'manage', // must be stripped!
                'audit'         => 'none',
            ],
        ])->assertRedirectTo('/akses/pengguna?tab=admin');

        // Create Admin B with broader access including audit, onboarding, maps, and MPZ manage.
        $this->withSession($superSess)->post('akses/pengguna', [
            csrf_token() => csrf_hash(),
            'user_group' => 'admin',
            'full_name'  => 'Admin Lengkap B',
            'email'      => 'admin.b@lazwaf.test',
            'username'   => 'admin.b',
            'role_id'    => (int) $adminRole['id'],
            'password'   => 'AdminPass#B1',
            'menu_modes' => [
                'beranda'      => 'read',
                'mpz'          => 'manage',
                'maps'         => 'read',
                'onboarding'   => 'manage',
                'pengguna_mpz' => 'manage',
                'audit'        => 'read',
            ],
        ])->assertRedirectTo('/akses/pengguna?tab=admin');

        $adminA     = (new UserModel())->where('username', 'admin.a')->first();
        $adminASess = $this->sessionFor('admin.a');
        $adminBSess = $this->sessionFor('admin.b');

        // Admin A vs Admin B are completely independent.
        $this->withSession($adminASess)->get('mpz')->assertStatus(200);
        $this->withSession($adminASess)->get('mpz/tambah')->assertStatus(403);
        $this->withSession($adminASess)->get('maps')->assertStatus(403);
        $this->withSession($adminASess)->get('akses/onboarding')->assertStatus(403);
        $this->withSession($adminASess)->get('audit')->assertStatus(403);
        $this->withSession($adminASess)->get('akses/pengguna?tab=admin')->assertStatus(403);

        $homeA = $this->withSession($adminASess)->get('beranda');
        $homeA->assertStatus(200);
        $homeA->assertDontSee('Jejak Audit', '#appSidebar');
        $homeA->assertDontSee('Antrean Onboarding', '#appSidebar');
        $homeA->assertDontSee('Maps', '#appSidebar');

        $this->withSession($adminBSess)->get('mpz/tambah')->assertStatus(200);
        $this->withSession($adminBSess)->get('maps')->assertStatus(200);
        $this->withSession($adminBSess)->get('akses/onboarding')->assertStatus(200);
        $this->withSession($adminBSess)->get('audit')->assertStatus(200);
        $this->withSession($adminBSess)->get('akses/pengguna?tab=admin')->assertStatus(403);

        // Escalation attempt stripped from custom_permissions_json.
        $storedPermsA = json_decode((string) $adminA['custom_permissions_json'], true);
        $this->assertNotContains('users.manage', $storedPermsA);
        $this->assertNotContains('roles.manage', $storedPermsA);

        // Edit Admin A: disable beranda and enable audit -> immediate effect without touching Admin B.
        $this->withSession($superSess)->post('akses/pengguna/' . $adminA['id'] . '/update', [
            csrf_token()             => csrf_hash(),
            'admin_access_submitted' => '1',
            'role_id'                => (int) $adminRole['id'],
            'full_name'              => 'Admin Terbatas A',
            'username'               => 'admin.a',
            'email'                  => 'admin.a@lazwaf.test',
            'menu_modes'             => [
                'beranda' => 'none',
                'mpz'     => 'read',
                'audit'   => 'read',
            ],
        ])->assertRedirectTo('/akses/pengguna?tab=admin');

        $dashOff = $this->withSession($adminASess)->get('beranda');
        $dashOff->assertStatus(200);
        $dashOff->assertSee('Dashboard tidak diaktifkan');
        $this->withSession($adminASess)->get('audit')->assertStatus(200);
        // Admin B still has beranda & onboarding enabled.
        $this->withSession($adminBSess)->get('beranda')->assertDontSee('Dashboard tidak diaktifkan');
        $this->withSession($adminBSess)->get('akses/onboarding')->assertStatus(200);

        // Defense in depth: DB tamper granting users.manage/roles.manage to admin_laz is stripped at runtime.
        (new UserModel())->update((int) $adminA['id'], [
            'custom_permissions_json' => json_encode(['dashboard.view', 'users.manage', 'roles.manage']),
        ]);
        $auth = new AuthService();
        session()->set($adminASess);
        $this->assertFalse($auth->hasPermission('users.manage'));
        $this->assertFalse($auth->hasPermission('roles.manage'));
        $this->assertTrue($auth->hasPermission('dashboard.view'));

        // Superadmin anti-lockout: cannot demote self or strip own permissions via Edit Admin.
        $this->withSession($superSess)->post('akses/pengguna/' . $super['id'] . '/update', [
            csrf_token()             => csrf_hash(),
            'admin_access_submitted' => '1',
            'role_id'                => (int) $adminRole['id'],
            'full_name'              => $super['full_name'],
            'username'               => $super['username'],
            'email'                  => $super['email'],
            'menu_modes'             => ['beranda' => 'none'],
        ])->assertRedirectTo('/akses/pengguna?tab=admin');

        $superAssign = (new UserRoleAssignmentModel())
            ->where('user_id', (int) $super['id'])
            ->where('revoked_at', null)
            ->first();
        $this->assertNotNull($superAssign);
        $superRoleRow = (new RoleModel())->find((int) $superAssign['role_id']);
        $this->assertSame(PermissionCatalog::ROLE_SUPER_ADMIN, $superRoleRow['code']);
        $this->withSession($superSess)->get('akses/pengguna?tab=admin')->assertStatus(200);
    }

    public function testKoordinatorRegionalIsStrictlyReadOnlyAndScopedToAssignedUnits(): void
    {
        $super     = (new UserModel())->where('username', 'superadmin')->first();
        $admin     = (new UserModel())->where('username', 'admin.laz')->first();
        $sekolah   = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();
        $superSess = $this->sessionFor('superadmin');

        $unitModel = new MpzUnitModel();
        $unitA1 = (int) $unitModel->insert([
            'code'               => 'KR-A1',
            'name'               => 'Sekolah Binaan Satu',
            'category_id'        => (int) $sekolah['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'MITRA',
            'province'           => 'Jawa Tengah',
            'partnership_status' => 'ACTIVE',
        ], true);
        $unitA2 = (int) $unitModel->insert([
            'code'               => 'KR-A2',
            'name'               => 'Sekolah Binaan Dua',
            'category_id'        => (int) $sekolah['id'],
            'affiliation_type'   => 'EXTERNAL',
            'province'           => 'DI Yogyakarta',
            'partnership_status' => 'ACTIVE',
        ], true);
        $unitB1 = (int) $unitModel->insert([
            'code'               => 'KR-B1',
            'name'               => 'Sekolah Luar Binaan',
            'category_id'        => (int) $sekolah['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'CABANG',
            'province'           => 'Jawa Timur',
            'partnership_status' => 'ACTIVE',
        ], true);

        $depA1 = $this->submitDeposit($unitA1, (int) $admin['id']);
        $depB1 = $this->submitDeposit($unitB1, (int) $admin['id']);

        $koordRole = (new RoleModel())->where('code', PermissionCatalog::ROLE_KOORDINATOR_REGIONAL)->first();

        // Attempting to create Koordinator Regional without any unit fails.
        $this->withSession($superSess)->post('akses/pengguna', [
            csrf_token() => csrf_hash(),
            'user_group' => 'admin',
            'full_name'  => 'Koord Tanpa Unit',
            'email'      => 'tanpa@lazwaf.test',
            'role_id'    => (int) $koordRole['id'],
            'password'   => 'KoordPass#123',
        ])->assertRedirectTo('/akses/pengguna?tab=admin');
        $this->assertNull((new UserModel())->where('email', 'tanpa@lazwaf.test')->first());

        // Create Koordinator A assigned directly to A1 and A2; write/audit modes must be stripped.
        $this->withSession($superSess)->post('akses/pengguna', [
            csrf_token()     => csrf_hash(),
            'user_group'     => 'admin',
            'full_name'      => 'Koordinator Binaan A',
            'email'          => 'koord.a@lazwaf.test',
            'username'       => 'koord.a',
            'role_id'        => (int) $koordRole['id'],
            'scope_unit_ids' => [$unitA1, $unitA2],
            'menu_modes'     => [
                'beranda'       => 'read',
                'mpz'           => 'manage', // must downgrade to read
                'maps'          => 'read',
                'input_setoran' => 'manage', // must strip
                'riwayat'       => 'manage', // must downgrade to read
                'verifikasi'    => 'manage', // must strip
                'pengembalian'  => 'manage', // must downgrade to read
                'audit'         => 'read',   // must strip
            ],
            'password'       => 'KoordPass#123',
        ])->assertRedirectTo('/akses/pengguna?tab=admin');

        $koordAUser = (new UserModel())->where('username', 'koord.a')->first();
        $this->assertNotNull($koordAUser);
        $koordPerms = json_decode((string) $koordAUser['custom_permissions_json'], true);
        $this->assertContains('mpz.read', $koordPerms);
        $this->assertContains('maps.read', $koordPerms);
        $this->assertContains('collections.read', $koordPerms);
        $this->assertNotContains('mpz.manage', $koordPerms);
        $this->assertNotContains('collections.submit', $koordPerms);
        $this->assertNotContains('collections.verify', $koordPerms);
        $this->assertNotContains('audit.read', $koordPerms);

        $koordASess = $this->sessionFor('koord.a');

        // Dashboard shows strictly A1 & A2 and updated KPI cards.
        $dash = $this->withSession($koordASess)->get('beranda');
        $dash->assertStatus(200);
        $dash->assertSee('Beranda Koordinator Regional');
        $dash->assertSee('MPZ Binaan');
        $dash->assertSee('Provinsi');
        $dash->assertSee('Sekolah Binaan Satu');
        $dash->assertSee('Sekolah Binaan Dua');
        $dash->assertDontSee('Sekolah Luar Binaan');
        $dash->assertDontSee('Grup / Regional');

        // MPZ list, maps, and deposit history show ONLY A1 & A2.
        $mpzList = $this->withSession($koordASess)->get('mpz');
        $mpzList->assertStatus(200);
        $mpzList->assertSee('Sekolah Binaan Satu');
        $mpzList->assertSee('Sekolah Binaan Dua');
        $mpzList->assertDontSee('Sekolah Luar Binaan');

        $this->withSession($koordASess)->get('maps')->assertStatus(200);

        $history = $this->withSession($koordASess)->get('penghimpunan/riwayat');
        $history->assertStatus(200);
        $history->assertSee('Sekolah Binaan Satu');
        $history->assertDontSee('Sekolah Luar Binaan');

        // Direct access to unassigned unit, deposit, or proof is denied (403).
        $this->withSession($koordASess)->get("mpz/{$unitA1}")->assertStatus(200);
        $this->withSession($koordASess)->get("mpz/{$unitB1}")->assertStatus(403);
        $this->withSession($koordASess)->get("penghimpunan/{$depA1}")->assertStatus(200);
        $this->withSession($koordASess)->get("penghimpunan/{$depB1}")->assertStatus(403);
        $this->withSession($koordASess)->get("penghimpunan/{$depB1}/bukti")->assertStatus(403);

        // All write/admin routes are forbidden for Koordinator Regional (strictly read-only).
        foreach (['mpz/tambah', "mpz/{$unitA1}/edit", 'penghimpunan/input', 'penghimpunan/verifikasi', 'akses/onboarding', 'akses/pengguna', 'audit'] as $forbiddenGet) {
            $this->withSession($koordASess)->get($forbiddenGet)->assertStatus(403);
        }

        // Editing Koordinator A to remove A2 and disable maps immediately revokes both.
        $this->withSession($superSess)->post('akses/pengguna/' . (int) $koordAUser['id'] . '/update', [
            csrf_token()             => csrf_hash(),
            'admin_access_submitted' => '1',
            'role_id'                => (int) $koordRole['id'],
            'full_name'              => 'Koordinator Binaan A',
            'username'               => 'koord.a',
            'email'                  => 'koord.a@lazwaf.test',
            'scope_unit_ids'         => [$unitA1],
            'menu_modes'             => [
                'beranda' => 'read',
                'mpz'     => 'read',
                'maps'    => 'none',
            ],
        ])->assertRedirectTo('/akses/pengguna?tab=admin');

        $this->withSession($koordASess)->get("mpz/{$unitA2}")->assertStatus(403);
        $this->withSession($koordASess)->get("mpz/{$unitA1}")->assertStatus(200);
        $this->withSession($koordASess)->get('maps')->assertStatus(403);

        // Tampering DB scope_type of koordinator_regional to GLOBAL must fail closed.
        $this->db->table('user_role_assignments')
            ->where('user_id', (int) $koordAUser['id'])
            ->update(['scope_type' => 'GLOBAL', 'scope_unit_id' => null]);
        $auth = new AuthService();
        session()->set($koordASess);
        $this->assertNull($auth->currentUser());
        $this->assertSame([], $auth->accessibleUnitIds());

        // Restore UNIT assignment, then tamper custom_permissions_json -> write perms stripped at runtime.
        $this->db->table('user_role_assignments')
            ->where('user_id', (int) $koordAUser['id'])
            ->update(['scope_type' => 'UNIT', 'scope_unit_id' => $unitA1]);
        (new UserModel())->update((int) $koordAUser['id'], [
            'custom_permissions_json' => json_encode(['dashboard.view', 'mpz.read', 'collections.submit', 'audit.read']),
        ]);
        $auth->resetCache();
        session()->set($koordASess);
        $this->assertTrue($auth->hasPermission('mpz.read'));
        $this->assertFalse($auth->hasPermission('collections.submit'));
        $this->assertFalse($auth->hasPermission('audit.read'));

        // Last active super_admin cannot be suspended.
        $this->withSession($superSess)->post('akses/pengguna/' . (int) $super['id'] . '/status', [
            csrf_token() => csrf_hash(),
            'status'     => 'SUSPENDED',
        ])->assertRedirectTo('/akses/pengguna?tab=admin');
        $this->assertSame('ACTIVE', (new UserModel())->find((int) $super['id'])['status']);
    }

    public function testPermissionFilterReturnsHxRedirectOnExpiredHtmxSession(): void
    {
        $res = $this->withSession([])
            ->withHeaders(['HX-Request' => 'true'])
            ->get('akses/pengguna');

        $res->assertStatus(200);
        $this->assertStringContainsString('login', $res->response()->getHeaderLine('HX-Redirect'));
    }
}
