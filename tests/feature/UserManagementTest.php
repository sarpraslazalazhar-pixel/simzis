<?php

namespace Tests\Feature;

use App\Database\Seeds\CoreSeeder;
use App\Libraries\AuthService;
use App\Models\AuditEventModel;
use App\Models\MpzCategoryModel;
use App\Models\MpzUnitModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use App\Models\UserRoleAssignmentModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class UserManagementTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $seed        = CoreSeeder::class;
    protected $namespace   = 'App';

    public function testSidebarAndTabVisibilityRespectsAdminVsSuperAdmin(): void
    {
        $admin = (new UserModel())->where('username', 'admin.laz')->first();
        $super = (new UserModel())->where('username', 'superadmin')->first();

        $adminPage = $this->withSession(['user_id' => (int) $admin['id'], 'last_activity_ts' => time()])
            ->get('akses/pengguna');
        $adminPage->assertStatus(200);
        $adminPage->assertSee('Manajemen Pengguna', '#appSidebar');
        $adminPage->assertSee('Ganti Password', '#appSidebar');
        $adminPage->assertDontSee('Undangan Akun', '#appSidebar');
        $adminPage->assertSee('Pengguna MPZ');
        $adminPage->assertDontSee('Pengguna Admin');
        $adminPage->assertDontSee('Semua Undangan');
        $adminPage->assertDontSee('Kirim Undangan');
        $adminPage->assertDontSee('superadmin@lazwaf-alazhar.local');

        $superPage = $this->withSession(['user_id' => (int) $super['id'], 'last_activity_ts' => time()])
            ->get('akses/pengguna');
        $superPage->assertStatus(200);
        $superPage->assertSee('Manajemen Pengguna', '#appSidebar');
        $superPage->assertDontSee('Undangan Akun', '#appSidebar');
        $superPage->assertSee('Pengguna MPZ');
        $superPage->assertSee('Pengguna Admin');
        $superPage->assertDontSee('Semua Undangan');

        $superAdminTab = $this->withSession(['user_id' => (int) $super['id'], 'last_activity_ts' => time()])
            ->get('akses/pengguna?tab=admin');
        $superAdminTab->assertStatus(200);
        $superAdminTab->assertSee('admin.laz@lazwaf-alazhar.local');
        $superAdminTab->assertSee('superadmin@lazwaf-alazhar.local');
    }

    public function testRemovedInvitationAndActivationRoutesReturn404(): void
    {
        $super   = (new UserModel())->where('username', 'superadmin')->first();
        $session = ['user_id' => (int) $super['id'], 'last_activity_ts' => time()];

        foreach (['akses/undangan', 'aktivasi/abc123'] as $path) {
            try {
                $res = $this->withSession($session)->get($path);
                $res->assertStatus(404);
            } catch (PageNotFoundException $e) {
                $this->assertStringContainsString($path, $e->getMessage());
            }
        }

        foreach (['akses/pengguna/undangan', 'akses/undangan', 'mpz/1/pic', 'mpz/1/pic/undangan/1/cabut'] as $postPath) {
            try {
                $res = $this->withSession($session)->post($postPath, [csrf_token() => csrf_hash()]);
                $res->assertStatus(404);
            } catch (PageNotFoundException $e) {
                $this->assertStringContainsString($postPath, $e->getMessage());
            }
        }
    }

    public function testAdminLazCannotAccessOrMutateAdminAccountsOrNonMpzRoles(): void
    {
        $admin     = (new UserModel())->where('username', 'admin.laz')->first();
        $super     = (new UserModel())->where('username', 'superadmin')->first();
        $adminRole = (new RoleModel())->where('code', 'admin_laz')->first();
        $session   = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        $this->withSession($session)->get('akses/pengguna?tab=admin')->assertStatus(403);

        $this->withSession($session)->post('akses/pengguna', [
            csrf_token() => csrf_hash(),
            'user_group' => 'admin',
            'full_name'  => 'Hacker Admin',
            'email'      => 'hacker@example.test',
            'role_id'    => (int) $adminRole['id'],
            'password'   => 'Rahasia#2026',
        ])->assertStatus(403);

        $this->withSession($session)->post('akses/pengguna/' . $super['id'] . '/update', [
            csrf_token() => csrf_hash(),
            'full_name'  => 'Diubah Admin Laz',
            'email'      => $super['email'],
            'password'   => 'ResetIlegal#2026',
        ])->assertStatus(403);

        $this->withSession($session)->post('akses/pengguna/' . $super['id'] . '/kirim-ulang', [
            csrf_token() => csrf_hash(),
        ])->assertStatus(403);

        $this->withSession($session)->post('akses/pengguna/' . $super['id'] . '/status', [
            csrf_token() => csrf_hash(),
            'status'     => 'REVOKED',
        ])->assertStatus(403);

        $this->withSession($session)->post('akses/pengguna/' . $super['id'] . '/unlock', [
            csrf_token() => csrf_hash(),
        ])->assertStatus(403);

        $this->assertSame('ACTIVE', (new UserModel())->find($super['id'])['status']);
    }

    public function testUnitLinkageFirstLoginPasswordChangeSyncAndResetResend(): void
    {
        $admin   = (new UserModel())->where('username', 'admin.laz')->first();
        $sekolah = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();
        $session = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        $unitModel = new MpzUnitModel();
        $unitA     = (int) $unitModel->insert([
            'code'               => 'MPZ-UM-01',
            'name'               => 'Sekolah Pengguna Uji',
            'category_id'        => (int) $sekolah['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'CABANG',
            'leader_title'       => 'Kepala Sekolah',
            'pic_name'           => 'Budi PIC Awal',
            'email'              => 'budi.pic@example.test',
            'phone'              => '081234567890',
            'address'            => 'Jl. Pengguna No. 1',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ], true);

        $unitB = (int) $unitModel->insert([
            'code'               => 'MPZ-UM-02',
            'name'               => 'Sekolah Kedua Uji',
            'category_id'        => (int) $sekolah['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'MITRA',
            'leader_title'       => 'Kepala Sekolah',
            'pic_name'           => 'PIC Unit Kedua',
            'email'              => 'kedua@example.test',
            'phone'              => '081200002222',
            'address'            => 'Jl. Kedua No. 2',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ], true);

        // Before creating account: collapsible "Unit MPZ Belum Punya Akun" strip is closed by default, ?create_unit pre-opens dialog,
        // and form omits phone/reason fields, defaults send_email unchecked, and has searchable multi-select without separate "Kelola Unit".
        $beforeCreate = $this->withSession($session)->get('akses/pengguna?tab=mpz&create_unit=' . $unitA);
        $beforeCreate->assertStatus(200);
        $beforeCreate->assertSee('Unit MPZ Belum Punya Akun');
        $beforeCreate->assertSee('mpz-collapse');
        $this->assertStringNotContainsString('<details class="mpz-collapse" open', $beforeCreate->getBody());
        $beforeCreate->assertSee('Sekolah Pengguna Uji');
        $beforeCreate->assertSee('data-auto-open-unit="' . $unitA . '"');
        $beforeCreate->assertSee('data-pic-name="Budi PIC Awal"');
        $beforeCreate->assertSee('data-email="budi.pic@example.test"');
        $beforeCreate->assertSee('data-tom-multi="1"');
        $beforeCreate->assertSee('data-mpz-unit-picker="1"');
        $beforeCreate->assertDontSee('name="phone"');
        $beforeCreate->assertDontSee('name="reason"');
        $beforeCreate->assertDontSee('Kelola Unit');

        // 1. Direct creation WITHOUT send_email: must_change_password=0, no credentials flash, direct login to /beranda.
        $created = $this->withSession($session)->post('akses/pengguna', [
            csrf_token()     => csrf_hash(),
            'user_group'     => 'mpz',
            'full_name'      => 'Budi PIC Uji',
            'email'          => 'budi.pic@example.test',
            'username'       => 'budipic01',
            'scope_unit_ids' => [$unitA],
            'password'       => 'AwalSandi#1',
            'send_email'     => '0',
        ]);
        $created->assertRedirectTo('/akses/pengguna?tab=mpz');
        $this->assertNull(session()->getFlashdata('account_credentials_notice'));

        $mpzUser = (new UserModel())->where('username', 'budipic01')->first();
        $this->assertNotNull($mpzUser);
        $this->assertSame(0, (int) $mpzUser['must_change_password']);

        $auditRows = (new AuditEventModel())->where('entity_id', (string) $mpzUser['id'])->findAll();
        foreach ($auditRows as $row) {
            $this->assertStringNotContainsString('AwalSandi#1', (string) ($row['metadata_json'] ?? ''));
        }

        // First login goes straight to /beranda (no forced password change).
        $directLogin = $this->withSession([])->post('login', [
            csrf_token() => csrf_hash(),
            'identifier' => 'budipic01',
            'password'   => 'AwalSandi#1',
        ]);
        $directLogin->assertRedirectTo('/beranda');

        // 1b. Direct creation WITH multi-unit AND send_email=1: assigns both units, must_change_password=0, shows fallback copy card.
        $multiCreated = $this->withSession($session)->post('akses/pengguna', [
            csrf_token()     => csrf_hash(),
            'user_group'     => 'mpz',
            'full_name'      => 'Sari Multi Unit',
            'email'          => 'sari.multi@example.test',
            'username'       => 'sarimulti',
            'scope_unit_ids' => [$unitA, $unitB],
            'password'       => 'MultiSandi#1',
            'send_email'     => '1',
        ]);
        $multiCreated->assertRedirectTo('/akses/pengguna?tab=mpz');

        $multiNotice = session()->getFlashdata('account_credentials_notice');
        $this->assertIsArray($multiNotice);
        $this->assertSame('sarimulti', $multiNotice['username'] ?? null);
        $this->assertSame('MultiSandi#1', $multiNotice['password'] ?? null);
        $this->assertFalse($multiNotice['email_sent'] ?? true);
        $this->assertFalse($multiNotice['must_change_password'] ?? true);

        $sariUser = (new UserModel())->where('username', 'sarimulti')->first();
        $this->assertNotNull($sariUser);
        $this->assertSame(0, (int) $sariUser['must_change_password']);
        $sariAssigns = (new UserRoleAssignmentModel())
            ->where('user_id', (int) $sariUser['id'])
            ->where('revoked_at', null)
            ->findAll();
        $this->assertCount(2, $sariAssigns);

        // 2. Single-unit primary PIC profile edit (without phone field) syncs name+email back to mpz_units and keeps existing unit phone.
        $this->withSession($session)->post('akses/pengguna/' . $mpzUser['id'] . '/update', [
            csrf_token()         => csrf_hash(),
            'unit_ids_submitted' => '1',
            'scope_unit_ids'     => [$unitA],
            'full_name'          => 'Budi PIC Sinkron',
            'username'           => 'budipic02',
            'email'              => 'budi.sinkron@example.test',
            'password'           => '',
            'send_email'         => '0',
        ])->assertRedirectTo('/akses/pengguna?tab=mpz');

        $syncedUnitA = $unitModel->find($unitA);
        $this->assertSame('Budi PIC Sinkron', $syncedUnitA['pic_name']);
        $this->assertSame('budi.sinkron@example.test', $syncedUnitA['email']);
        $this->assertSame('081234567890', $syncedUnitA['phone']);

        // Edit directly adds Unit B via multi-select -> now multi-unit, so profile edits must NOT overwrite Unit A or Unit B.
        $this->withSession($session)->post('akses/pengguna/' . $mpzUser['id'] . '/update', [
            csrf_token()         => csrf_hash(),
            'unit_ids_submitted' => '1',
            'scope_unit_ids'     => [$unitA, $unitB],
            'full_name'          => 'Koordinator Dua Unit',
            'username'           => 'budipic02',
            'email'              => 'budi.koord@example.test',
            'password'           => 'SandiEdit#2026',
            'send_email'         => '0',
        ])->assertRedirectTo('/akses/pengguna?tab=mpz');
        $this->assertNull(session()->getFlashdata('account_credentials_notice'));
        $this->assertSame(0, (int) (new UserModel())->find($mpzUser['id'])['must_change_password']);

        $this->assertSame('Budi PIC Sinkron', $unitModel->find($unitA)['pic_name']);
        $this->assertSame('PIC Unit Kedua', $unitModel->find($unitB)['pic_name']);

        // Removing Unit A directly via Edit revokes Unit A assignment while keeping Unit B active.
        $this->withSession($session)->post('akses/pengguna/' . $mpzUser['id'] . '/update', [
            csrf_token()         => csrf_hash(),
            'unit_ids_submitted' => '1',
            'scope_unit_ids'     => [$unitB],
            'full_name'          => 'Koordinator Unit B',
            'username'           => 'budipic02',
            'email'              => 'budi.koord@example.test',
            'password'           => '',
            'send_email'         => '0',
        ])->assertRedirectTo('/akses/pengguna?tab=mpz');
        $budiAssignsAfter = (new UserRoleAssignmentModel())
            ->where('user_id', (int) $mpzUser['id'])
            ->where('revoked_at', null)
            ->findAll();
        $this->assertCount(1, $budiAssignsAfter);
        $this->assertSame($unitB, (int) $budiAssignsAfter[0]['scope_unit_id']);

        // 3. Reset & Kirim Email (1-klik) generates temp password, sets must_change_password=1, unlocks account.
        (new UserModel())->update($mpzUser['id'], [
            'locked_until'          => gmdate('Y-m-d H:i:s', time() + 600),
            'failed_login_attempts' => 5,
        ]);

        $resetRes = $this->withSession($session)->post('akses/pengguna/' . $mpzUser['id'] . '/kirim-ulang', [
            csrf_token() => csrf_hash(),
        ]);
        $resetRes->assertRedirectTo('/akses/pengguna?tab=mpz');
        $resetNotice = session()->getFlashdata('account_credentials_notice');
        $this->assertIsArray($resetNotice);
        $newTempPw = (string) ($resetNotice['password'] ?? '');
        $this->assertGreaterThanOrEqual(12, strlen($newTempPw));

        $afterReset = (new UserModel())->find($mpzUser['id']);
        $this->assertSame(1, (int) $afterReset['must_change_password']);
        $this->assertNull($afterReset['locked_until']);

        $auth = new AuthService();
        $this->assertFalse($auth->attemptLogin('budipic02', 'SandiEdit#2026')['ok']);

        // Login with temporary password redirects to /ganti-password and AuthFilter blocks other pages (both normal and HTMX).
        $tempLogin = $this->withSession([])->post('login', [
            csrf_token() => csrf_hash(),
            'identifier' => 'budipic02',
            'password'   => $newTempPw,
        ]);
        $tempLogin->assertRedirectTo('/ganti-password');

        $mpzSession = ['user_id' => (int) $mpzUser['id'], 'last_activity_ts' => time()];
        $this->withSession($mpzSession)->get('beranda')->assertRedirectTo('/ganti-password');
        $hxBlocked = $this->withSession($mpzSession)->withHeaders(['HX-Request' => 'true'])->get('mpz');
        $hxBlocked->assertStatus(200);
        $this->assertStringContainsString('ganti-password', $hxBlocked->response()->getHeaderLine('HX-Redirect'));

        // Reject reusing the temporary password.
        $samePw = $this->withSession($mpzSession)->post('ganti-password', [
            csrf_token()            => csrf_hash(),
            'new_password'          => $newTempPw,
            'password_confirmation' => $newTempPw,
        ]);
        $samePw->assertRedirectTo('/ganti-password');
        $this->assertSame(1, (int) (new UserModel())->find($mpzUser['id'])['must_change_password']);

        // Valid change clears must_change_password and grants /beranda access.
        $changed = $this->withSession($mpzSession)->post('ganti-password', [
            csrf_token()            => csrf_hash(),
            'new_password'          => 'SandiTetap#2026',
            'password_confirmation' => 'SandiTetap#2026',
        ]);
        $changed->assertRedirectTo('/beranda');
        $this->assertSame(0, (int) (new UserModel())->find($mpzUser['id'])['must_change_password']);

        // Voluntary change rejects wrong current password.
        $wrongCurrent = $this->withSession($mpzSession)->post('ganti-password', [
            csrf_token()            => csrf_hash(),
            'current_password'      => 'SalahTotal#99',
            'new_password'          => 'SandiBaruLagi#9',
            'password_confirmation' => 'SandiBaruLagi#9',
        ]);
        $wrongCurrent->assertRedirectTo('/ganti-password');

        // 4. MPZ user can open /ganti-password but cannot open /akses/pengguna.
        $this->withSession($mpzSession)->get('ganti-password')->assertStatus(200);
        $this->withSession($mpzSession)->get('akses/pengguna')->assertStatus(403);
    }

    public function testSuperAdminCanCreateAdminAccountAndCannotLockOrResetSelf(): void
    {
        $super     = (new UserModel())->where('username', 'superadmin')->first();
        $adminRole = (new RoleModel())->where('code', 'admin_laz')->first();
        $koordRole = (new RoleModel())->where('code', 'koordinator_regional')->first();
        $sekolah   = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();
        $unitKoord = (int) (new MpzUnitModel())->insert([
            'code'               => 'UM-KOORD-1',
            'name'               => 'Sekolah Binaan Test',
            'category_id'        => (int) $sekolah['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'MITRA',
            'province'           => 'DI Yogyakarta',
            'partnership_status' => 'ACTIVE',
        ], true);
        $session   = ['user_id' => (int) $super['id'], 'last_activity_ts' => time()];

        $this->withSession($session)->post('akses/pengguna', [
            csrf_token() => csrf_hash(),
            'user_group' => 'admin',
            'full_name'  => 'Rina Admin Laz',
            'email'      => 'rina.admin@lazwaf.test',
            'username'   => 'rina.admin',
            'role_id'    => (int) $adminRole['id'],
            'password'   => 'AdminSandi#26',
            'send_email' => '1',
        ])->assertRedirectTo('/akses/pengguna?tab=admin');

        $adminNotice = session()->getFlashdata('account_credentials_notice');
        $this->assertIsArray($adminNotice);
        $this->assertSame('rina.admin', $adminNotice['username'] ?? null);
        $this->assertFalse($adminNotice['must_change_password'] ?? true);

        $rina = (new UserModel())->where('username', 'rina.admin')->first();
        $this->assertNotNull($rina);
        $this->assertSame(0, (int) $rina['must_change_password']);

        // Creating Koordinator Regional requires at least 1 unit MPZ binaan and scopes strictly to that unit.
        $this->withSession($session)->post('akses/pengguna', [
            csrf_token()     => csrf_hash(),
            'user_group'     => 'admin',
            'full_name'      => 'Dedi Koordinator DIY',
            'email'          => 'dedi.koord@lazwaf.test',
            'username'       => 'dedi.koord',
            'role_id'        => (int) $koordRole['id'],
            'scope_unit_ids' => [$unitKoord],
            'password'       => 'KoordSandi#27',
        ])->assertRedirectTo('/akses/pengguna?tab=admin');
        $this->assertNull(session()->getFlashdata('account_credentials_notice'));

        $adminTab = $this->withSession($session)->get('akses/pengguna?tab=admin&role_code=koordinator_regional');
        $adminTab->assertStatus(200);
        $adminTab->assertSee('Dedi Koordinator DIY');
        $adminTab->assertSee('1 MPZ binaan');
        $adminTab->assertDontSee('admin.laz@lazwaf-alazhar.local');
        $adminTab->assertDontSee('AdminSandi#26');
        $adminTab->assertDontSee('KoordSandi#27');
        $adminTab->assertDontSee('name="phone"');
        $adminTab->assertDontSee('name="reason"');

        $auth = new AuthService();
        $this->assertTrue($auth->attemptLogin('rina.admin', 'AdminSandi#26')['ok']);
        $this->assertTrue($auth->attemptLogin('dedi.koord', 'KoordSandi#27')['ok']);

        // Self-protection: cannot suspend self, demote own super_admin role, or trigger reset-email on self.
        $this->withSession($session)->post('akses/pengguna/' . $super['id'] . '/status', [
            csrf_token() => csrf_hash(),
            'status'     => 'SUSPENDED',
        ])->assertRedirectTo('/akses/pengguna?tab=admin');
        $this->assertSame('ACTIVE', (new UserModel())->find($super['id'])['status']);

        $this->withSession($session)->post('akses/pengguna/' . $super['id'] . '/kirim-ulang', [
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('/akses/pengguna?tab=admin');
        $this->assertSame(0, (int) (new UserModel())->find($super['id'])['must_change_password']);

        $this->withSession($session)->post('akses/pengguna/' . $super['id'] . '/update', [
            csrf_token()             => csrf_hash(),
            'admin_access_submitted' => '1',
            'role_id'                => (int) $adminRole['id'],
            'full_name'              => $super['full_name'],
            'username'               => $super['username'],
            'email'                  => $super['email'],
            'menu_modes'             => ['beranda' => 'read'],
        ])->assertRedirectTo('/akses/pengguna?tab=admin');
        $superAssign = (new UserRoleAssignmentModel())
            ->where('user_id', (int) $super['id'])
            ->where('revoked_at', null)
            ->first();
        $this->assertSame('super_admin', (new RoleModel())->find((int) $superAssign['role_id'])['code']);
    }
}
