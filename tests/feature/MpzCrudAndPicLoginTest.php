<?php

namespace Tests\Feature;

use App\Database\Seeds\CoreSeeder;
use App\Libraries\AuthService;
use App\Models\AuditEventModel;
use App\Models\InvitationModel;
use App\Models\MpzBankAccountModel;
use App\Models\MpzCategoryModel;
use App\Models\MpzUnitModel;
use App\Models\RegionMembershipModel;
use App\Models\RegionModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use App\Models\UserRoleAssignmentModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class MpzCrudAndPicLoginTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $seed        = CoreSeeder::class;
    protected $namespace   = 'App';

    private function createMpzAccountViaUserManagement(array $session, int $unitId, array $data): array
    {
        $this->withSession($session)->post('akses/pengguna', [
            csrf_token()    => csrf_hash(),
            'user_group'    => 'mpz',
            'full_name'     => $data['full_name'],
            'email'         => $data['email'],
            'username'      => $data['username'] ?? '',
            'phone'         => $data['phone'] ?? '',
            'scope_unit_id' => $unitId,
            'password'      => $data['password'],
            'send_email'    => '0',
            'reason'        => $data['reason'] ?? 'Akun PIC uji',
        ])->assertRedirectTo('/akses/pengguna?tab=mpz');

        $user = (new UserModel())->where('email', strtolower($data['email']))->first();
        $this->assertNotNull($user);
        if (! empty($data['clear_must_change'])) {
            (new UserModel())->update((int) $user['id'], ['must_change_password' => 0]);
            $user = (new UserModel())->find((int) $user['id']);
        }

        return $user;
    }

    public function testCreateMpzIgnoresPicFieldsAndRequiresUserManagementForAccounts(): void
    {
        $admin    = (new UserModel())->where('username', 'admin.laz')->first();
        $category = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();
        $session  = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        $otherUnitId = (int) (new MpzUnitModel())->insert([
            'code'               => 'MPZ-OTHER-01',
            'name'               => 'Unit Lain Di Luar Cakupan',
            'category_id'        => (int) $category['id'],
            'leader_title'       => 'Kepala Sekolah',
            'partnership_status' => 'ACTIVE',
            'active_from'        => date('Y-m-d'),
            'created_by'         => (int) $admin['id'],
        ], true);

        // Even if tampered PIC fields are posted to /mpz, no user account may be created.
        $created = $this->withSession($session)->post('mpz', [
            csrf_token()                => csrf_hash(),
            'name'                      => 'SD Islam Al Azhar 99 Uji',
            'foundation_name'           => 'YPI Al Azhar',
            'category_id'               => (int) $category['id'],
            'leader_title'              => 'Kepala Sekolah',
            'leader_name'               => 'Ust. Ahmad Fauzi',
            'pic_name'                  => 'Budi Santoso',
            'pic_title'                 => 'Koordinator ZISWAF',
            'phone'                     => '081234567890',
            'email'                     => 'pic.sdia99@example.test',
            'address'                   => 'Jl. Uji Direktori No. 1',
            'partnership_status'        => 'ACTIVE',
            'pic_access_mode'           => 'direct',
            'pic_account_name'          => 'Budi Santoso',
            'pic_account_email'         => 'pic.sdia99@example.test',
            'pic_account_username'      => 'pic.ilegal',
            'pic_password'              => 'SandiPic#2026',
            'pic_password_confirmation' => 'SandiPic#2026',
        ]);

        $unit = (new MpzUnitModel())->where('name', 'SD Islam Al Azhar 99 Uji')->first();
        $this->assertNotNull($unit);
        $created->assertRedirectTo('mpz/' . $unit['id']);
        $this->assertNull((new UserModel())->where('email', 'pic.sdia99@example.test')->first());
        $this->assertNull((new UserModel())->where('username', 'pic.ilegal')->first());

        // Data MPZ list offers "+ Buat akun" link to Manajemen Pengguna (no modal account creation).
        $listPage = $this->withSession($session)->get('mpz');
        $listPage->assertStatus(200);
        $listPage->assertSee('akses/pengguna?tab=mpz&amp;create_unit=' . $unit['id']);
        $listPage->assertDontSee('name="pic_account_username"');
        $listPage->assertDontSee('name="pic_password"');

        // Create account properly via Manajemen Pengguna.
        $picUser = $this->createMpzAccountViaUserManagement($session, (int) $unit['id'], [
            'full_name'         => 'Budi Santoso',
            'email'             => 'pic.sdia99@example.test',
            'phone'             => '081234567890',
            'password'          => 'SandiPic#2026',
            'clear_must_change' => true,
        ]);

        $this->assertSame('ACTIVE', $picUser['status']);
        $this->assertNotEmpty($picUser['username']);
        $this->assertTrue(password_verify('SandiPic#2026', (string) $picUser['password_hash']));

        // PIC can log in using generated username and using email.
        foreach ([$picUser['username'], $picUser['email']] as $identifier) {
            $login = $this->withSession([])->post('login', [
                csrf_token() => csrf_hash(),
                'identifier' => $identifier,
                'password'   => 'SandiPic#2026',
            ]);
            $login->assertRedirectTo('/beranda');
            $login->assertSessionHas('user_id', (int) $picUser['id']);
        }

        $picSession = ['user_id' => (int) $picUser['id'], 'last_activity_ts' => time()];

        // Tailored Mitra MPZ dashboard shows own unit only and never renders forbidden master/program links.
        $dashboard = $this->withSession($picSession)->get('beranda');
        $dashboard->assertStatus(200);
        $dashboard->assertSee('Beranda Mitra MPZ');
        $dashboard->assertSee('Profil MPZ');
        $dashboard->assertSee('Input ZISWAF');
        $dashboard->assertDontSee('Verifikasi Pengajuan');
        $dashboard->assertDontSee('Perjanjian & Tarif MPZ');
        $dashboard->assertSee('SD Islam Al Azhar 99 Uji');
        $dashboard->assertDontSee('Unit Lain Di Luar Cakupan');
        $dashboard->assertDontSee('Atur Periode');

        // Own MPZ detail is accessible; adding a return bank account works.
        $detail = $this->withSession($picSession)->get('mpz/' . $unit['id']);
        $detail->assertStatus(200);
        $detail->assertSee('SD Islam Al Azhar 99 Uji');
        $detail->assertDontSee('Hapus MPZ');
        $detail->assertDontSee('Tambah PIC');
        $detail->assertDontSee('add-pic-dialog');

        $addBank = $this->withSession($picSession)->post('mpz/' . $unit['id'] . '/rekening', [
            csrf_token()     => csrf_hash(),
            'bank_name'      => 'BSI',
            'account_number' => '71234567890',
            'account_holder' => 'SD Islam Al Azhar 99 Uji',
            'is_primary'     => '1',
        ]);
        $addBank->assertRedirectTo('mpz/' . $unit['id']);
        $this->assertSame(1, (new MpzBankAccountModel())->where('unit_id', $unit['id'])->countAllResults());

        // Cross-unit read and admin CRUD actions are forbidden for PIC.
        $this->withSession($picSession)->get('mpz/' . $otherUnitId)->assertStatus(403);
        $this->withSession($picSession)->get('mpz/tambah')->assertStatus(403);
        $this->withSession($picSession)->get('mpz/' . $unit['id'] . '/edit')->assertStatus(403);
        $this->withSession($picSession)->post('mpz/' . $unit['id'] . '/hapus', [
            csrf_token()    => csrf_hash(),
            'delete_reason' => 'Percobaan ilegal',
        ])->assertStatus(403);
    }

    public function testMultiPicManagementExistingUserAssignmentAndRevocationViaUserManagement(): void
    {
        $admin    = (new UserModel())->where('username', 'admin.laz')->first();
        $category = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();
        $mpzRole  = (new RoleModel())->where('code', 'mpz')->first();
        $session  = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        $unitModel = new MpzUnitModel();
        $unitA     = (int) $unitModel->insert([
            'code'               => 'MPZ-MULTI-A',
            'name'               => 'Unit Multi PIC A',
            'category_id'        => (int) $category['id'],
            'leader_title'       => 'Kepala Sekolah',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ], true);
        $unitB     = (int) $unitModel->insert([
            'code'               => 'MPZ-MULTI-B',
            'name'               => 'Unit Multi PIC B',
            'category_id'        => (int) $category['id'],
            'leader_title'       => 'Kepala Sekolah',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ], true);

        $pic1 = $this->createMpzAccountViaUserManagement($session, $unitA, [
            'full_name'         => 'PIC Satu Kampus',
            'email'             => 'pic1.kampus@example.test',
            'username'          => 'pic.kampus.a',
            'password'          => 'KampusSatu#2026',
            'clear_must_change' => true,
        ]);
        $pic3 = $this->createMpzAccountViaUserManagement($session, $unitA, [
            'full_name'         => 'PIC Ketiga Unit A',
            'email'             => 'pic3.unita@example.test',
            'username'          => 'pic.tiga.a',
            'password'          => 'KampusTiga#2026',
            'clear_must_change' => true,
        ]);

        // Assign existing PIC #1 also to Unit B via unified Edit Pengguna MPZ.
        $this->withSession($session)->post("akses/pengguna/{$pic1['id']}/update", [
            csrf_token()         => csrf_hash(),
            'unit_ids_submitted' => '1',
            'scope_unit_ids'     => [$unitA, $unitB],
            'full_name'          => 'PIC Satu Kampus',
            'username'           => 'pic.kampus.a',
            'email'              => 'pic1.kampus@example.test',
        ])->assertRedirectTo('/akses/pengguna?tab=mpz');

        // PIC #1 can access both Unit A and Unit B.
        $pic1Session = ['user_id' => (int) $pic1['id'], 'last_activity_ts' => time()];
        $this->withSession($pic1Session)->get("mpz/{$unitA}")->assertStatus(200);
        $this->withSession($pic1Session)->get("mpz/{$unitB}")->assertStatus(200);

        // Directory shows "2 akun PIC aktif" and Kelola link for Unit A.
        $listPage = $this->withSession($session)->get('mpz');
        $listPage->assertStatus(200);
        $listPage->assertSee('2 akun PIC aktif');
        $listPage->assertSee('akses/pengguna?tab=mpz&amp;unit_id=' . $unitA);

        // Detail tab Akun PIC links to Manajemen Pengguna and still allows unlinking.
        $detailA = $this->withSession($session)->get("mpz/{$unitA}");
        $detailA->assertSee('Kelola di Manajemen Pengguna');
        $detailA->assertDontSee('add-pic-dialog');

        // Revoke PIC #3 assignment on Unit A -> immediately blocks session and future login.
        $pic3Assignment = (new UserRoleAssignmentModel())
            ->where('user_id', (int) $pic3['id'])
            ->where('scope_unit_id', $unitA)
            ->where('revoked_at', null)
            ->first();
        $this->assertNotNull($pic3Assignment);

        $this->withSession($session)->post("mpz/{$unitA}/pic/{$pic3Assignment['id']}/cabut", [
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo("mpz/{$unitA}");

        $auth  = new AuthService();
        $retry = $auth->attemptLogin('pic.tiga.a', 'KampusTiga#2026');
        $this->assertFalse($retry['ok']);

        // PIC #1 remains unaffected on Unit A and Unit B.
        $this->withSession($pic1Session)->get("mpz/{$unitA}")->assertStatus(200);
    }

    public function testSoftDeleteMpzClosesMembershipsAndRevokesPicLogins(): void
    {
        $admin    = (new UserModel())->where('username', 'admin.laz')->first();
        $category = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();
        $mpzRole  = (new RoleModel())->where('code', 'mpz')->first();
        $region   = (new RegionModel())->first();
        $session  = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        $unitModel = new MpzUnitModel();
        $unitA     = (int) $unitModel->insert([
            'code'               => 'MPZ-DEL-A',
            'name'               => 'Unit Akan Dihapus',
            'category_id'        => (int) $category['id'],
            'region_id'          => (int) $region['id'],
            'leader_title'       => 'Kepala Sekolah',
            'partnership_status' => 'ACTIVE',
            'active_from'        => date('Y-m-d'),
            'created_by'         => (int) $admin['id'],
        ], true);
        $unitB     = (int) $unitModel->insert([
            'code'               => 'MPZ-KEEP-B',
            'name'               => 'Unit Tetap Aktif',
            'category_id'        => (int) $category['id'],
            'leader_title'       => 'Kepala Sekolah',
            'partnership_status' => 'ACTIVE',
            'active_from'        => date('Y-m-d'),
            'created_by'         => (int) $admin['id'],
        ], true);

        (new RegionMembershipModel())->insert([
            'region_id'  => (int) $region['id'],
            'unit_id'    => $unitA,
            'valid_from' => date('Y-m-d'),
            'created_by' => (int) $admin['id'],
        ]);

        $db = \Config\Database::connect();
        $db->table('mpz_groups')->insert([
            'code'       => 'GRP-DEL-TEST',
            'name'       => 'Grup Uji Hapus',
            'group_type' => 'KAMPUS',
            'status'     => 'ACTIVE',
        ]);
        $groupId = (int) $db->insertID();
        $db->table('mpz_group_members')->insert([
            'group_id'   => $groupId,
            'unit_id'    => $unitA,
            'valid_from' => date('Y-m-d'),
            'created_by' => (int) $admin['id'],
        ]);

        // Single-unit PIC on Unit A.
        $singleUser = $this->createMpzAccountViaUserManagement($session, $unitA, [
            'full_name'         => 'PIC Khusus Unit A',
            'email'             => 'single.pic@example.test',
            'username'          => 'pic.single.a',
            'password'          => 'SinglePic#2026',
            'clear_must_change' => true,
        ]);

        // Multi-unit PIC on Unit A and Unit B.
        $multiUser = $this->createMpzAccountViaUserManagement($session, $unitA, [
            'full_name'         => 'PIC Multi Unit',
            'email'             => 'multi.pic@example.test',
            'username'          => 'pic.multi.ab',
            'password'          => 'MultiPic#2026',
            'clear_must_change' => true,
        ]);
        $this->withSession($session)->post("akses/pengguna/{$multiUser['id']}/update", [
            csrf_token()         => csrf_hash(),
            'unit_ids_submitted' => '1',
            'scope_unit_ids'     => [$unitA, $unitB],
            'full_name'          => 'PIC Multi Unit',
            'username'           => 'pic.multi.ab',
            'email'              => 'multi.pic@example.test',
        ])->assertRedirectTo('/akses/pengguna?tab=mpz');

        // Pending invitation row directly in DB to ensure soft delete still cleans up legacy records.
        (new InvitationModel())->insert([
            'email'         => 'pending.del@example.test',
            'full_name'     => 'PIC Pending Hapus',
            'token_hash'    => hash('sha256', 'legacy-del-token'),
            'role_id'       => (int) $mpzRole['id'],
            'scope_type'    => 'UNIT',
            'scope_unit_id' => $unitA,
            'status'        => 'SENT',
            'expires_at'    => gmdate('Y-m-d H:i:s', time() + 3600),
            'reason'        => 'Legacy test',
        ]);

        // Missing deletion reason must be rejected.
        $this->withSession($session)->post("mpz/{$unitA}/hapus", [
            csrf_token()    => csrf_hash(),
            'delete_reason' => 'no',
        ])->assertRedirect();
        $this->assertNotNull($unitModel->find($unitA));

        // Valid soft delete succeeds and cascades cleanly.
        $deleted = $this->withSession($session)->post("mpz/{$unitA}/hapus", [
            csrf_token()    => csrf_hash(),
            'delete_reason' => 'Unit duplikat pada pendataan awal',
        ]);
        $deleted->assertRedirectTo('/mpz');

        $this->assertNull($unitModel->find($unitA));
        $archived = $unitModel->withDeleted()->find($unitA);
        $this->assertNotNull($archived);
        $this->assertNotEmpty($archived['deleted_at']);
        $this->assertSame('INACTIVE', $archived['partnership_status']);

        // Active region and group memberships are closed.
        $this->assertSame(0, (new RegionMembershipModel())->where('unit_id', $unitA)->where('valid_to', null)->countAllResults());
        $this->assertSame(0, \Config\Database::connect()->table('mpz_group_members')->where('unit_id', $unitA)->where('valid_to', null)->countAllResults());

        // Legacy pending invitation for Unit A is revoked.
        $invAfter = (new InvitationModel())->where('email', 'pending.del@example.test')->first();
        $this->assertSame('REVOKED', $invAfter['status']);

        // Single-unit PIC login is immediately blocked; active session is terminated.
        $auth        = new AuthService();
        $singleLogin = $auth->attemptLogin('pic.single.a', 'SinglePic#2026');
        $this->assertFalse($singleLogin['ok']);

        $kicked = $this->withSession(['user_id' => (int) $singleUser['id'], 'last_activity_ts' => time()])->get('mpz');
        $kicked->assertRedirectTo('/login');

        // Multi-unit PIC can still log in and access Unit B, but not deleted Unit A.
        $auth->resetCache();
        $multiLogin = $auth->attemptLogin('pic.multi.ab', 'MultiPic#2026');
        $this->assertTrue($multiLogin['ok']);
        $this->assertSame([$unitB], $auth->accessibleUnitIds());

        // Audit record exists.
        $audit = (new AuditEventModel())->where('action', 'MPZ_UNIT_DELETE')->where('entity_id', (string) $unitA)->first();
        $this->assertNotNull($audit);
    }

    public function testAdminLazCannotRevokeNonMpzOrCrossUnitAssignmentViaPicEndpoint(): void
    {
        $admin    = (new UserModel())->where('username', 'admin.laz')->first();
        $super    = (new UserModel())->where('username', 'superadmin')->first();
        $category = (new MpzCategoryModel())->where('code', 'YAYASAN')->first();
        $session  = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        $unitModel = new MpzUnitModel();
        $unitA     = (int) $unitModel->insert([
            'code'               => 'MPZ-GUARD-A',
            'name'               => 'Unit Guard A',
            'category_id'        => (int) $category['id'],
            'leader_title'       => 'Ketua Yayasan',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ], true);
        $unitB     = (int) $unitModel->insert([
            'code'               => 'MPZ-GUARD-B',
            'name'               => 'Unit Guard B',
            'category_id'        => (int) $category['id'],
            'leader_title'       => 'Ketua Yayasan',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ], true);

        $superAssignment = (new UserRoleAssignmentModel())
            ->where('user_id', (int) $super['id'])
            ->where('revoked_at', null)
            ->first();
        $this->assertNotNull($superAssignment);

        // Attempt to revoke superadmin GLOBAL assignment through Unit A PIC endpoint must fail.
        $this->withSession($session)->post("mpz/{$unitA}/pic/{$superAssignment['id']}/cabut", [
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo("mpz/{$unitA}");
        $this->assertNull((new UserRoleAssignmentModel())->find($superAssignment['id'])['revoked_at']);

        // Create PIC on Unit B, then attempt to revoke via Unit A URL must fail.
        $mpzRole = (new RoleModel())->where('code', 'mpz')->first();
        $picId   = (int) (new UserModel())->insert([
            'email'         => 'guard.b@example.test',
            'username'      => 'guard.b',
            'full_name'     => 'PIC Guard B',
            'password_hash' => password_hash('GuardSandi#2026', PASSWORD_DEFAULT),
            'status'        => 'ACTIVE',
        ], true);
        $unitBAssignId = (int) (new UserRoleAssignmentModel())->insert([
            'user_id'         => $picId,
            'role_id'         => (int) $mpzRole['id'],
            'scope_type'      => 'UNIT',
            'scope_unit_id'   => $unitB,
            'valid_from'      => date('Y-m-d'),
            'assigned_reason' => 'Guard test',
        ], true);

        $this->withSession($session)->post("mpz/{$unitA}/pic/{$unitBAssignId}/cabut", [
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo("mpz/{$unitA}");
        $this->assertNull((new UserRoleAssignmentModel())->find($unitBAssignId)['revoked_at']);
    }

    public function testQuickModalCreateAndEditMpzNeverCreatesOrResetsPicAccounts(): void
    {
        $admin   = (new UserModel())->where('username', 'admin.laz')->first();
        $sdia    = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();
        $session = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        // Quick modal Tambah MPZ saves unit without creating any PIC account.
        $created = $this->withSession($session)->post('mpz', [
            csrf_token()      => csrf_hash(),
            'mpz_form_source' => 'index_modal',
            'category_id'     => (int) $sdia['id'],
            'name'            => 'SD Islam Al Azhar 37 Banjarbaru',
            'address'         => 'Jl. Ahmad Yani KM 5 Banjarbaru',
            'phone'           => '081111222333',
            'leader_name'     => 'Rahman Hilmi, S.Pd',
            'pic_name'        => 'PIC Banjarbaru',
            'email'           => 'pic37@example.test',
        ]);
        $created->assertRedirectTo('/mpz');

        $unit = (new MpzUnitModel())->where('name', 'SD Islam Al Azhar 37 Banjarbaru')->first();
        $this->assertNotNull($unit);
        $this->assertSame('Kepala Sekolah', $unit['leader_title']);
        $this->assertNull((new UserModel())->where('email', 'pic37@example.test')->first());

        // Table renders clean 7 columns with "+ Buat akun" linking to Manajemen Pengguna.
        $list = $this->withSession($session)->get('mpz');
        $list->assertStatus(200);
        $list->assertSee('KATEGORI');
        $list->assertSee('NAMA MITRA');
        $list->assertSee('AFILIASI');
        $list->assertSee('LOKASI');
        $list->assertSee('KONTAK');
        $list->assertSee('AKUN PIC');
        $list->assertSee('AKSI');
        $list->assertSee('Buat akun');
        $list->assertDontSee('Ubah sandi');
        $list->assertDontSee('Menunggu Aktivasi');
        $list->assertDontSee('Formulir lengkap');

        // Create account via Manajemen Pengguna, then edit MPZ ignoring tampered credentials.
        $this->createMpzAccountViaUserManagement($session, (int) $unit['id'], [
            'full_name'         => 'PIC Banjarbaru',
            'email'             => 'pic37@example.test',
            'username'          => 'sdia37b',
            'password'          => 'SDIA37B1',
            'clear_must_change' => true,
        ]);

        $edited = $this->withSession($session)->post('mpz/' . $unit['id'] . '/update', [
            csrf_token()           => csrf_hash(),
            'mpz_form_source'      => 'index_edit_modal',
            'edit_unit_id'         => (string) $unit['id'],
            'pic_account_username' => 'ZISAA36',
            'pic_password'         => 'desisuci',
            'category_id'          => (int) $sdia['id'],
            'name'                 => 'SD Islam Al Azhar 36 Bandung',
            'address'              => 'Jl. Patrakomala No. 50 Bandung',
            'phone'                => '081234567899',
            'leader_name'          => 'Siti Nurhayati, S.Pd.',
            'pic_name'             => 'Desi Suciati, M.Pd.I., Gr.',
            'email'                => 'sdia36@al-azhar.sch.id',
        ]);
        $edited->assertRedirectTo('/mpz');

        $listAfter = $this->withSession($session)->get('mpz');
        $listAfter->assertStatus(200);
        $listAfter->assertSee('SD Islam Al Azhar 36 Bandung');
        $listAfter->assertSee('SDIA37B');
        $listAfter->assertSee('Kelola');
        $listAfter->assertDontSee('ZISAA36');
        $listAfter->assertDontSee('desisuci');

        // Original username + password remain untouched by Data MPZ update.
        $auth = new AuthService();
        $this->assertTrue($auth->attemptLogin('SDIA37B', 'SDIA37B1')['ok']);
        $auth->resetCache();
        $this->assertFalse($auth->attemptLogin('ZISAA36', 'desisuci')['ok']);
    }

    public function testMitraCategoriesAffiliationLocationValidationAndCsvExport(): void
    {
        $admin     = (new UserModel())->where('username', 'admin.laz')->first();
        $catModel  = new MpzCategoryModel();
        $yayasan   = $catModel->where('code', 'YAYASAN')->first();
        $sekolah   = $catModel->where('code', 'SEKOLAH')->first();
        $komunitas = $catModel->where('code', 'KOMUNITAS')->first();
        $masjid    = $catModel->where('code', 'MASJID')->first();
        $this->assertNotNull($sekolah, 'Migration must seed SEKOLAH category.');

        $session = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        // Internal without Mitra/Cabang choice is rejected for Sekolah/Masjid when submitted from UI form.
        $missingSub = $this->withSession($session)->post('mpz', [
            csrf_token()            => csrf_hash(),
            'mpz_form_source'       => 'index_modal',
            'affiliation_submitted' => '1',
            'affiliation_type'      => 'INTERNAL',
            'internal_type'         => '',
            'category_id'           => (int) $sekolah['id'],
            'name'                  => 'Sekolah Tanpa Jenis',
            'address'               => 'Jl. Uji Jenis No. 1',
        ]);
        $missingSub->assertRedirect();
        $this->assertNull((new MpzUnitModel())->where('name', 'Sekolah Tanpa Jenis')->first());

        // Missing Alamat is rejected server-side.
        $missingAddress = $this->withSession($session)->post('mpz', [
            csrf_token()            => csrf_hash(),
            'mpz_form_source'       => 'index_modal',
            'affiliation_submitted' => '1',
            'affiliation_type'      => 'INTERNAL',
            'internal_type'         => 'CABANG',
            'category_id'           => (int) $sekolah['id'],
            'name'                  => 'Sekolah Tanpa Alamat',
            'address'               => '',
        ]);
        $missingAddress->assertRedirect();
        $this->assertSame('Alamat wajib diisi.', session()->getFlashdata('error'));
        $this->assertNull((new MpzUnitModel())->where('name', 'Sekolah Tanpa Alamat')->first());

        // Invalid postal code (non-5-digit) is rejected.
        $badPos = $this->withSession($session)->post('mpz', [
            csrf_token()            => csrf_hash(),
            'mpz_form_source'       => 'index_modal',
            'affiliation_submitted' => '1',
            'affiliation_type'      => 'INTERNAL',
            'internal_type'         => 'CABANG',
            'category_id'           => (int) $sekolah['id'],
            'name'                  => 'Sekolah Pos Salah',
            'address'               => 'Jl. Pos Salah No. 2',
            'postal_code'           => '12AB',
        ]);
        $badPos->assertRedirect();
        $this->assertSame('Kodepos harus terdiri dari 5 digit angka.', session()->getFlashdata('error'));

        // Phone containing letters is rejected server-side.
        $badPhone = $this->withSession($session)->post('mpz', [
            csrf_token()            => csrf_hash(),
            'mpz_form_source'       => 'index_modal',
            'affiliation_submitted' => '1',
            'affiliation_type'      => 'INTERNAL',
            'internal_type'         => 'CABANG',
            'category_id'           => (int) $sekolah['id'],
            'name'                  => 'Sekolah Telp Salah',
            'address'               => 'Jl. Telp Salah No. 3',
            'phone'                 => '0812abc',
        ]);
        $badPhone->assertRedirect();
        $this->assertSame('Nomor telepon hanya boleh berisi angka, spasi, +, -, titik, dan tanda kurung.', session()->getFlashdata('error'));
        $this->assertNull((new MpzUnitModel())->where('name', 'Sekolah Telp Salah')->first());

        // Internal Cabang (Sekolah) with full 6-field location + Kontak.
        $this->withSession($session)->post('mpz', [
            csrf_token()            => csrf_hash(),
            'mpz_form_source'       => 'index_modal',
            'affiliation_submitted' => '1',
            'affiliation_type'      => 'INTERNAL',
            'internal_type'         => 'CABANG',
            'category_id'           => (int) $sekolah['id'],
            'name'                  => 'Sekolah Al Azhar Uji Pusat',
            'address'               => 'Jl. Sisingamangaraja No. 1',
            'postal_code'           => '12110',
            'province'              => 'DKI Jakarta',
            'city'                  => 'Jakarta Selatan',
            'district'              => 'Kebayoran Baru',
            'subdistrict'           => 'Selong',
            'pic_name'              => 'Ahmad Kontak',
            'phone'                 => '081234560001',
            'email'                 => 'kontak.sekolah@example.test',
        ])->assertRedirectTo('/mpz');
        $sekolahUji = (new MpzUnitModel())->where('name', 'Sekolah Al Azhar Uji Pusat')->first();
        $this->assertNotNull($sekolahUji);
        $this->createMpzAccountViaUserManagement($session, (int) $sekolahUji['id'], [
            'full_name'         => 'Ahmad Kontak',
            'email'             => 'kontak.sekolah@example.test',
            'username'          => 'schuji01',
            'password'          => 'SandiUji1',
            'clear_must_change' => true,
        ]);

        // Internal Mitra (Masjid) in Jawa Barat.
        $this->withSession($session)->post('mpz', [
            csrf_token()            => csrf_hash(),
            'mpz_form_source'       => 'index_modal',
            'affiliation_submitted' => '1',
            'affiliation_type'      => 'INTERNAL',
            'internal_type'         => 'MITRA',
            'category_id'           => (int) $masjid['id'],
            'name'                  => 'Masjid Al Azhar Bandung',
            'address'               => 'Jl. Asia Afrika No. 10',
            'postal_code'           => '40111',
            'province'              => 'Jawa Barat',
            'city'                  => 'Kota Bandung',
            'district'              => 'Sumur Bandung',
            'subdistrict'           => 'Braga',
            'pic_name'              => 'Ust. Hasan',
            'phone'                 => '081234560002',
            'email'                 => 'masjid.bdg@example.test',
        ])->assertRedirectTo('/mpz');

        // External (Komunitas) forces internal_type to null even if tampered in POST.
        $this->withSession($session)->post('mpz', [
            csrf_token()            => csrf_hash(),
            'mpz_form_source'       => 'index_modal',
            'affiliation_submitted' => '1',
            'affiliation_type'      => 'EXTERNAL',
            'internal_type'         => 'CABANG',
            'category_id'           => (int) $komunitas['id'],
            'name'                  => '=Komunitas Formula Uji',
            'address'               => 'Jl. Pemuda No. 5',
            'postal_code'           => '60111',
            'province'              => 'Jawa Timur',
            'city'                  => 'Surabaya',
            'district'              => 'Genteng',
            'subdistrict'           => 'Embong Kaliasin',
            'pic_name'              => 'Rina Komunitas',
            'phone'                 => '081234560003',
            'email'                 => 'komunitas@example.test',
        ])->assertRedirectTo('/mpz');

        $externalUnit = (new MpzUnitModel())->where('name', '=Komunitas Formula Uji')->first();
        $this->assertNotNull($externalUnit);
        $this->assertSame('EXTERNAL', $externalUnit['affiliation_type']);
        $this->assertNull($externalUnit['internal_type']);
        $this->assertSame('Jawa Timur', $externalUnit['province']);
        $this->assertSame('Genteng', $externalUnit['district']);
        $this->assertSame('Embong Kaliasin', $externalUnit['subdistrict']);
        $this->assertSame('60111', $externalUnit['postal_code']);

        // Filters for affiliation, province, district, and subdistrict work properly inside #mpz-results.
        $extList = $this->withSession($session)->get('mpz?affiliation=EXTERNAL');
        $extList->assertStatus(200);
        $extList->assertSee('Komunitas Formula Uji', '#mpz-results');
        $extList->assertDontSee('Sekolah Al Azhar Uji Pusat', '#mpz-results');

        $jabarList = $this->withSession($session)->get('mpz?province=' . rawurlencode('Jawa Barat'));
        $jabarList->assertStatus(200);
        $jabarList->assertSee('Masjid Al Azhar Bandung', '#mpz-results');
        $jabarList->assertDontSee('Sekolah Al Azhar Uji Pusat', '#mpz-results');

        $districtList = $this->withSession($session)->get('mpz?q=Genteng');
        $districtList->assertStatus(200);
        $districtList->assertSee('Komunitas Formula Uji', '#mpz-results');
        $districtList->assertDontSee('Masjid Al Azhar Bandung', '#mpz-results');

        $subdistrictList = $this->withSession($session)->get('mpz?q=' . rawurlencode('Embong Kaliasin'));
        $subdistrictList->assertStatus(200);
        $subdistrictList->assertSee('Komunitas Formula Uji', '#mpz-results');
        $subdistrictList->assertDontSee('Sekolah Al Azhar Uji Pusat', '#mpz-results');

        // Export CSV respects filters, sanitizes formulas, and never exposes password/hash.
        $csvRes = $this->withSession($session)->get('mpz/ekspor?affiliation=EXTERNAL');
        $csvRes->assertStatus(200);
        $csvBody = (string) $csvRes->response()->getBody();
        $this->assertStringContainsString('text/csv', $csvRes->response()->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('Alamat,Kodepos,Provinsi,Kota,Kecamatan,Kelurahan', $csvBody);
        $this->assertStringContainsString("'=Komunitas Formula Uji", $csvBody);
        $this->assertStringContainsString('Jawa Timur', $csvBody);
        $this->assertStringContainsString('Genteng', $csvBody);
        $this->assertStringContainsString('Embong Kaliasin', $csvBody);
        $this->assertStringNotContainsString('Sekolah Al Azhar Uji Pusat', $csvBody);
        $this->assertStringNotContainsString('SandiUji1', $csvBody);

        // PIC scope is honored on Export CSV too.
        $picUser = (new UserModel())->where('username', 'schuji01')->first();
        $this->assertNotNull($picUser);
        $picCsv = $this->withSession(['user_id' => (int) $picUser['id'], 'last_activity_ts' => time()])->get('mpz/ekspor');
        $picCsv->assertStatus(200);
        $picCsvBody = (string) $picCsv->response()->getBody();
        $this->assertStringContainsString('Sekolah Al Azhar Uji Pusat', $picCsvBody);
        $this->assertStringNotContainsString('Masjid Al Azhar Bandung', $picCsvBody);
        $this->assertStringNotContainsString('SandiUji1', $picCsvBody);
    }

    public function testSimpleFormPreservesLegacyDataAffiliationPillsAndDetailTabs(): void
    {
        $admin    = (new UserModel())->where('username', 'admin.laz')->first();
        $catModel = new MpzCategoryModel();
        $sdia     = $catModel->where('code', 'SEKOLAH')->first();
        $masjid   = $catModel->where('code', 'MASJID')->first();
        $region   = (new RegionModel())->first();
        $session  = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        $unitModel = new MpzUnitModel();
        $legacyId  = (int) $unitModel->insert([
            'code'               => 'MPZ-LEGACY-01',
            'name'               => 'SD Legacy Al Azhar',
            'category_id'        => (int) $sdia['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'CABANG',
            'foundation_name'    => 'YPI Al Azhar',
            'region_id'          => $region ? (int) $region['id'] : null,
            'leader_title'       => 'Kepala Sekolah',
            'leader_name'        => 'Ust. Lama',
            'pic_title'          => 'Koordinator Lama',
            'sk_number'          => 'SK-LAMA-01',
            'sk_valid_until'     => '2027-12-31',
            'is_kpw'             => 1,
            'notes'              => 'Catatan historis wajib aman',
            'partnership_status' => 'ACTIVE',
            'active_from'        => '2025-01-01',
            'province'           => 'DKI Jakarta',
            'city'               => 'Jakarta Selatan',
            'regency'            => 'Kab. Administrasi Lama',
            'created_by'         => (int) $admin['id'],
        ], true);

        $simpleId = (int) $unitModel->insert([
            'code'               => 'MPZ-SIMPLE-01',
            'name'               => 'Masjid Eksternal Baru',
            'category_id'        => (int) $masjid['id'],
            'affiliation_type'   => 'EXTERNAL',
            'internal_type'      => null,
            'leader_title'       => 'Ketua DKM',
            'partnership_status' => 'ACTIVE',
            'province'           => 'Jawa Barat',
            'city'               => 'Kota Bogor',
            'pic_name'           => 'Pengurus Masjid',
            'phone'              => '081299990001',
            'email'              => 'dkm.bogor@example.test',
            'created_by'         => (int) $admin['id'],
        ], true);

        // Create and edit simple form pages omit Jenjang Sekolah & legacy inputs and show Nomer Rekening.
        $createPage = $this->withSession($session)->get('mpz/tambah');
        $createPage->assertStatus(200);
        $createPage->assertDontSee('Jenjang Sekolah');
        $createPage->assertDontSee('data-mitra-school-radio');
        $createPage->assertSee('Nomer Rekening');
        $createPage->assertSee('data-mitra-external-option="1"');
        $createPage->assertSee('Eksternal');
        $createPage->assertSee('Alamat');
        $createPage->assertSee('Kodepos');
        $createPage->assertSee('Provinsi');
        $createPage->assertSee('Kota');
        $createPage->assertSee('Kecamatan');
        $createPage->assertSee('Kelurahan');
        $createPage->assertDontSee('name="regency"');
        $createPage->assertDontSee('Kabupaten');
        $createPage->assertDontSee('Nomor SK / MoU / PKS');
        $createPage->assertDontSee('Yayasan pengelola');
        $createPage->assertDontSee('Formulir lengkap');

        // Operational quick tabs display real counts and Akun PIC filter replaces Afiliasi in the primary filter row.
        $listAll = $this->withSession($session)->get('mpz');
        $listAll->assertStatus(200);
        $listAll->assertSee('Semua');
        $listAll->assertSee('Belum Punya Akun');
        $listAll->assertSee('Belum Ada Rekening');
        $listAll->assertSee('Data Belum Lengkap');
        $listAll->assertSee('Nonaktif');
        $listAll->assertSee('filter_pic_status');
        $listAll->assertSee('data-active-quick=""');
        $listAll->assertDontSee('filter_unit_id');
        $listAll->assertDontSee('Formulir lengkap');
        $this->assertStringContainsString('Eksternal', $listAll->getBody());

        // Edit legacy unit through simplified page form without sending legacy fields -> must preserve legacy DB values.
        $updated = $this->withSession($session)->post("mpz/{$legacyId}/update", [
            csrf_token()            => csrf_hash(),
            'mpz_form_source'       => 'full_simple_form',
            'affiliation_submitted' => '1',
            'category_id'           => (int) $sdia['id'],
            'name'                  => 'SD Legacy Al Azhar Diperbarui',
            'affiliation_type'      => 'INTERNAL',
            'internal_type'         => 'MITRA',
            'address'               => 'Jl. Margonda Raya No. 12',
            'postal_code'           => '16424',
            'province'              => 'Jawa Barat',
            'city'                  => 'Kota Depok',
            'district'              => 'Beji',
            'subdistrict'           => 'Pondok Cina',
            'pic_name'              => 'PIC Baru Depok',
            'phone'                 => '081233334444',
            'email'                 => 'pic.depok@example.test',
        ]);
        $updated->assertRedirectTo("mpz/{$legacyId}");
        $this->createMpzAccountViaUserManagement($session, $legacyId, [
            'full_name'         => 'PIC Baru Depok',
            'email'             => 'pic.depok@example.test',
            'username'          => 'legdep01',
            'password'          => 'DepokBaru1',
            'clear_must_change' => true,
        ]);

        $afterLegacy = $unitModel->find($legacyId);
        $this->assertSame('SD Legacy Al Azhar Diperbarui', $afterLegacy['name']);
        $this->assertSame('MITRA', $afterLegacy['internal_type']);
        $this->assertSame('Jawa Barat', $afterLegacy['province']);
        $this->assertSame('Beji', $afterLegacy['district']);
        $this->assertSame('Pondok Cina', $afterLegacy['subdistrict']);
        $this->assertSame('Kab. Administrasi Lama', $afterLegacy['regency']);
        $this->assertSame('YPI Al Azhar', $afterLegacy['foundation_name']);
        $this->assertSame('Ust. Lama', $afterLegacy['leader_name']);
        $this->assertSame('Koordinator Lama', $afterLegacy['pic_title']);
        $this->assertSame('SK-LAMA-01', $afterLegacy['sk_number']);
        $this->assertSame('2027-12-31', $afterLegacy['sk_valid_until']);
        $this->assertSame(1, (int) $afterLegacy['is_kpw']);
        $this->assertSame('Catatan historis wajib aman', $afterLegacy['notes']);
        if ($region !== null) {
            $this->assertSame((int) $region['id'], (int) $afterLegacy['region_id']);
        }

        // Legacy unit detail displays tabs and conditional Informasi Tambahan card with saved data.
        $legacyDetail = $this->withSession($session)->get("mpz/{$legacyId}");
        $legacyDetail->assertStatus(200);
        $legacyDetail->assertSee('Profil');
        $legacyDetail->assertSee('Akun PIC');
        $legacyDetail->assertSee('Rekening');
        $legacyDetail->assertSee('Alamat');
        $legacyDetail->assertSee('Kodepos');
        $legacyDetail->assertSee('Provinsi');
        $legacyDetail->assertSee('Kota');
        $legacyDetail->assertSee('Kecamatan');
        $legacyDetail->assertSee('Kelurahan');
        $legacyDetail->assertSee('Beji');
        $legacyDetail->assertSee('Pondok Cina');
        $legacyDetail->assertSee('Kab. Administrasi Lama');
        $legacyDetail->assertSee('Informasi Tambahan (Data Tersimpan)');
        $legacyDetail->assertSee('SK-LAMA-01');
        $legacyDetail->assertSee('Ust. Lama');
        $legacyDetail->assertSee('YPI Al Azhar');
        $legacyDetail->assertSee('legdep01');
        $legacyDetail->assertDontSee('DepokBaru1');

        // Edit page uses simplified form without legacy inputs or inline PIC password fields.
        $editPage = $this->withSession($session)->get("mpz/{$legacyId}/edit");
        $editPage->assertStatus(200);
        $editPage->assertSee('Manajemen Pengguna');
        $editPage->assertSee('Eksternal');
        $editPage->assertDontSee('name="pic_password"');
        $editPage->assertDontSee('Nomor SK / MoU / PKS');
        $editPage->assertDontSee('Yayasan pengelola');
        $editPage->assertDontSee('Formulir lengkap');

        // Simple new unit detail hides empty Informasi Tambahan section completely.
        $simpleDetail = $this->withSession($session)->get("mpz/{$simpleId}");
        $simpleDetail->assertStatus(200);
        $simpleDetail->assertSee('Profil');
        $simpleDetail->assertSee('Akun PIC');
        $simpleDetail->assertSee('Rekening');
        $simpleDetail->assertSee('Eksternal');
        $simpleDetail->assertDontSee('Informasi Tambahan (Data Tersimpan)');
        $simpleDetail->assertDontSee('Nomor SK / MoU / PKS');

        // PIC scope is honored in affiliation counts and list filter.
        $auth = new AuthService();
        $ok   = $auth->attemptLogin('LEGDEP01', 'DepokBaru1');
        $this->assertTrue($ok['ok']);
        $picUser = (new UserModel())->where('username', 'legdep01')->first();
        $picList = $this->withSession(['user_id' => (int) $picUser['id'], 'last_activity_ts' => time()])->get('mpz');
        $picList->assertStatus(200);
        $picList->assertSee('1 MPZ terdaftar', '#mpz-result-summary');
        $picList->assertDontSee('Masjid Eksternal Baru', '#mpz-results');
    }

    public function testIndonesiaRegionLookupEndpointsAndCascadingSelectMarkup(): void
    {
        // Unauthenticated requests are blocked by auth filter.
        $guestRes = $this->withSession([])->get('referensi/wilayah/kota');
        $guestRes->assertRedirectTo('/login');

        $admin   = (new UserModel())->where('username', 'admin.laz')->first();
        $session = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        // Full list (no province filter) returns all 514 regencies/cities.
        $allKotaRes = $this->withSession($session)->get('referensi/wilayah/kota');
        $allKotaRes->assertStatus(200);
        $allKota = json_decode((string) $allKotaRes->response()->getBody(), true);
        $this->assertTrue($allKota['ok'] ?? false);
        $this->assertCount(514, $allKota['items'] ?? []);

        // All 38 helper provinces match app/Data/wilayah/provinces.json exactly.
        $jsonProvs = json_decode((string) file_get_contents(APPPATH . 'Data/wilayah/provinces.json'), true);
        $this->assertSame([], array_diff(mpz_indonesian_provinces(), array_column($jsonProvs, 'name')));
        $this->assertSame([], array_diff(array_column($jsonProvs, 'name'), mpz_indonesian_provinces()));

        // Filtered by DKI Jakarta (and full official alias) returns 6 cities/regencies including Jakarta Selatan.
        foreach (['DKI Jakarta', 'Daerah Khusus Ibukota Jakarta'] as $dkiName) {
            $dkiRes = $this->withSession($session)->get('referensi/wilayah/kota?province=' . rawurlencode($dkiName));
            $dkiRes->assertStatus(200);
            $dki = json_decode((string) $dkiRes->response()->getBody(), true);
            $this->assertSame('31', $dki['province_code'] ?? null);
            $this->assertCount(6, $dki['items'] ?? []);
            $this->assertContains('Kota Administrasi Jakarta Selatan', array_column($dki['items'], 'name'));
        }

        // Both "DI Yogyakarta" and "Daerah Istimewa Yogyakarta" resolve to province code 34.
        foreach (['DI Yogyakarta', 'Daerah Istimewa Yogyakarta'] as $diyName) {
            $diyRes = $this->withSession($session)->get('referensi/wilayah/kota?province=' . rawurlencode($diyName));
            $diyRes->assertStatus(200);
            $diy = json_decode((string) $diyRes->response()->getBody(), true);
            $this->assertSame('34', $diy['province_code'] ?? null);
            $this->assertCount(5, $diy['items'] ?? []);
        }

        // Districts lookup by code and by normalized legacy short name.
        $distRes = $this->withSession($session)->get('referensi/wilayah/kecamatan?regency_code=31.74');
        $distRes->assertStatus(200);
        $dist = json_decode((string) $distRes->response()->getBody(), true);
        $this->assertCount(10, $dist['items'] ?? []);
        $this->assertContains('Kebayoran Baru', array_column($dist['items'], 'name'));

        $distByNameRes = $this->withSession($session)->get(
            'referensi/wilayah/kecamatan?province=' . rawurlencode('DKI Jakarta') . '&city=' . rawurlencode('Jakarta Selatan')
        );
        $distByNameRes->assertStatus(200);
        $distByName = json_decode((string) $distByNameRes->response()->getBody(), true);
        $this->assertSame('31.74', $distByName['regency_code'] ?? null);
        $this->assertContains('Kebayoran Baru', array_column($distByName['items'], 'name'));

        // Villages lookup for Kebayoran Baru (31.74.07).
        $villRes = $this->withSession($session)->get('referensi/wilayah/kelurahan?district_code=31.74.07');
        $villRes->assertStatus(200);
        $vill = json_decode((string) $villRes->response()->getBody(), true);
        $this->assertCount(10, $vill['items'] ?? []);
        $this->assertContains('Selong', array_column($vill['items'], 'name'));
        $this->assertContains('Melawai', array_column($vill['items'], 'name'));

        // Path-traversal or malformed codes are rejected with HTTP 400.
        $this->withSession($session)->get('referensi/wilayah/kecamatan?regency_code=' . rawurlencode('../31'))->assertStatus(400);
        $this->withSession($session)->get('referensi/wilayah/kelurahan?district_code=' . rawurlencode('../../31'))->assertStatus(400);

        // Form renders searchable select controls for all 4 region fields.
        $createPage = $this->withSession($session)->get('mpz/tambah');
        $createPage->assertStatus(200);
        $createPage->assertSee('data-wilayah-role="province"');
        $createPage->assertSee('data-wilayah-role="city"');
        $createPage->assertSee('data-wilayah-role="district"');
        $createPage->assertSee('data-wilayah-role="subdistrict"');
        $createPage->assertSee('referensi/wilayah');

        // Clearing city from the UI form (disabled omitted district/subdistrict) clears old values when location_submitted=1.
        $category = (new MpzCategoryModel())->where('code', 'MASJID')->first();
        $unitModel = new MpzUnitModel();
        $unitId = (int) $unitModel->insert([
            'code'               => 'MPZ-CLR-LOC',
            'name'               => 'Masjid Uji Clear Lokasi',
            'category_id'        => (int) $category['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'MITRA',
            'leader_title'       => 'Ketua DKM',
            'address'            => 'Jl. Kebayoran No. 8',
            'province'           => 'DKI Jakarta',
            'city'               => 'Kota Administrasi Jakarta Selatan',
            'district'           => 'Kebayoran Baru',
            'subdistrict'        => 'Selong',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ], true);

        $this->withSession($session)->post("mpz/{$unitId}/update", [
            csrf_token()            => csrf_hash(),
            'mpz_form_source'       => 'full_simple_form',
            'affiliation_submitted' => '1',
            'location_submitted'    => '1',
            'category_id'           => (int) $category['id'],
            'name'                  => 'Masjid Uji Clear Lokasi',
            'affiliation_type'      => 'INTERNAL',
            'internal_type'         => 'MITRA',
            'address'               => 'Jl. Kebayoran No. 8',
            'province'              => 'DKI Jakarta',
            'city'                  => '',
        ])->assertRedirectTo("mpz/{$unitId}");

        $cleared = $unitModel->find($unitId);
        $this->assertNull($cleared['city']);
        $this->assertNull($cleared['district']);
        $this->assertNull($cleared['subdistrict']);
    }

    public function testToggleActiveInactiveReplacesDeleteUiAndKeepsDataAndPicIntact(): void
    {
        $admin     = (new UserModel())->where('username', 'admin.laz')->first();
        $category  = (new MpzCategoryModel())->where('code', 'YAYASAN')->first();
        $session   = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];
        $unitModel = new MpzUnitModel();

        $unitId = (int) $unitModel->insert([
            'code'               => 'MPZ-TOGGLE-01',
            'name'               => 'Yayasan Toggle Status',
            'category_id'        => (int) $category['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'MITRA',
            'leader_title'       => 'Ketua Yayasan',
            'address'            => 'Jl. Toggle No. 1',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ], true);

        // Attach an active PIC account via Manajemen Pengguna to verify it stays intact after deactivation.
        $this->createMpzAccountViaUserManagement($session, $unitId, [
            'full_name'         => 'PIC Toggle Uji',
            'email'             => 'pic.toggle@example.test',
            'username'          => 'pic.toggle',
            'password'          => 'ToggleSandi#2026',
            'clear_must_change' => true,
        ]);

        // List and detail pages expose Nonaktifkan toggle and hide Delete buttons.
        $listActive = $this->withSession($session)->get('mpz');
        $listActive->assertStatus(200);
        $listActive->assertSee('data-mpz-toggle-status="1"');
        $listActive->assertSee('data-target-status="INACTIVE"');
        $listActive->assertDontSee('data-mpz-delete-open');
        $listActive->assertDontSee('Hapus Unit MPZ');

        $detailActive = $this->withSession($session)->get("mpz/{$unitId}");
        $detailActive->assertStatus(200);
        $detailActive->assertSee('Nonaktifkan');
        $detailActive->assertDontSee('data-mpz-delete-open');

        // Deactivate without reason (optional) and return to filtered /mpz list.
        $deact = $this->withSession($session)->post("mpz/{$unitId}/status", [
            csrf_token()         => csrf_hash(),
            'partnership_status' => 'INACTIVE',
            'reason'             => '',
            'return_to'          => '/mpz?q=Toggle',
        ]);
        $deact->assertRedirectTo('/mpz?q=Toggle');

        $afterDeact = $unitModel->find($unitId);
        $this->assertNotNull($afterDeact);
        $this->assertSame('INACTIVE', $afterDeact['partnership_status']);
        $this->assertNotEmpty($afterDeact['active_to']);

        // PIC login stays active and intact.
        $auth = new AuthService();
        $this->assertTrue($auth->attemptLogin('pic.toggle', 'ToggleSandi#2026')['ok']);

        // UI now offers Aktifkan toggle with Nonaktif badge.
        $listInactive = $this->withSession($session)->get('mpz?q=Toggle');
        $listInactive->assertStatus(200);
        $listInactive->assertSee('data-target-status="ACTIVE"');
        $listInactive->assertSee('Nonaktif');

        // Reactivate back to ACTIVE (clears active_to).
        $react = $this->withSession($session)->post("mpz/{$unitId}/status", [
            csrf_token()         => csrf_hash(),
            'partnership_status' => 'ACTIVE',
            'reason'             => 'Aktif kembali',
            'return_to'          => 'https://evil.example/phish',
        ]);
        // External return_to is ignored (falls back to /mpz/{id}).
        $react->assertRedirectTo('/mpz/' . $unitId);

        $afterReact = $unitModel->find($unitId);
        $this->assertSame('ACTIVE', $afterReact['partnership_status']);
        $this->assertNull($afterReact['active_to']);

        // SUSPENDED still requires reason.
        $badSuspend = $this->withSession($session)->post("mpz/{$unitId}/status", [
            csrf_token()         => csrf_hash(),
            'partnership_status' => 'SUSPENDED',
            'reason'             => '',
        ]);
        $badSuspend->assertRedirect();
        $this->assertSame('ACTIVE', $unitModel->find($unitId)['partnership_status']);
    }

    public function testOperationalQuickTabsAndPicStatusFilterWorkWithBankAndScope(): void
    {
        $admin     = (new UserModel())->where('username', 'admin.laz')->first();
        $category  = (new MpzCategoryModel())->where('code', 'YAYASAN')->first();
        $session   = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];
        $unitModel = new MpzUnitModel();

        // Unit A: complete, has PIC, has verified bank, ACTIVE.
        $unitA = (int) $unitModel->insert([
            'code'               => 'MPZ-OP-A',
            'name'               => 'Unit Lengkap Siap',
            'category_id'        => (int) $category['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'MITRA',
            'leader_title'       => 'Ketua Yayasan',
            'address'            => 'Jl. Lengkap No. 1',
            'province'           => 'DKI Jakarta',
            'city'               => 'Kota Administrasi Jakarta Selatan',
            'district'           => 'Kebayoran Baru',
            'subdistrict'        => 'Selong',
            'phone'              => '081200001111',
            'email'              => 'lengkap@example.test',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ], true);
        $this->createMpzAccountViaUserManagement($session, $unitA, [
            'full_name'         => 'PIC Unit Lengkap',
            'email'             => 'pic.op.a@example.test',
            'username'          => 'pic.op.a',
            'password'          => 'OpLengkap#2026',
            'clear_must_change' => true,
        ]);
        (new MpzBankAccountModel())->insert([
            'unit_id'              => $unitA,
            'bank_name'            => 'BSI',
            'account_number_enc'   => 'encrypted-dummy',
            'account_number_last4' => '1234',
            'account_holder'       => 'Unit Lengkap Siap',
            'is_primary'           => 1,
            'verification_status'  => 'VERIFIED',
            'is_active'            => 1,
            'created_by'           => (int) $admin['id'],
        ]);

        // Unit B: has PIC, NO bank, incomplete contact, ACTIVE.
        $unitB = (int) $unitModel->insert([
            'code'               => 'MPZ-OP-B',
            'name'               => 'Unit Belum Rekening',
            'category_id'        => (int) $category['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'CABANG',
            'leader_title'       => 'Ketua Yayasan',
            'address'            => 'Jl. Belum Bank No. 2',
            'province'           => 'Jawa Barat',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ], true);
        $this->createMpzAccountViaUserManagement($session, $unitB, [
            'full_name'         => 'PIC Unit B',
            'email'             => 'pic.op.b@example.test',
            'username'          => 'pic.op.b',
            'password'          => 'OpBelumB#2026',
            'clear_must_change' => true,
        ]);

        // Unit C: NO PIC, NO bank, INACTIVE.
        $unitModel->insert([
            'code'               => 'MPZ-OP-C',
            'name'               => 'Unit Pending Nonaktif',
            'category_id'        => (int) $category['id'],
            'affiliation_type'   => 'EXTERNAL',
            'leader_title'       => 'Ketua Yayasan',
            'address'            => 'Jl. Nonaktif No. 3',
            'province'           => 'Jawa Timur',
            'partnership_status' => 'INACTIVE',
            'created_by'         => (int) $admin['id'],
        ]);

        // Unit D: NO PIC, ACTIVE.
        $unitModel->insert([
            'code'               => 'MPZ-OP-D',
            'name'               => 'Unit Kosong Akun',
            'category_id'        => (int) $category['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'MITRA',
            'leader_title'       => 'Ketua Yayasan',
            'address'            => 'Jl. Tanpa Akun No. 4',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ]);

        // Tab: Belum Punya Akun (includes both Unit C and Unit D since invitations are removed).
        $noPic = $this->withSession($session)->get('mpz?quick=no_pic');
        $noPic->assertSee('Unit Kosong Akun', '#mpz-results');
        $noPic->assertSee('Unit Pending Nonaktif', '#mpz-results');
        $noPic->assertDontSee('Unit Lengkap Siap', '#mpz-results');
        $noPic->assertDontSee('Menunggu Aktivasi');

        // Tab: Belum Ada Rekening.
        $noBank = $this->withSession($session)->get('mpz?quick=no_bank');
        $noBank->assertSee('Unit Belum Rekening', '#mpz-results');
        $noBank->assertSee('Unit Kosong Akun', '#mpz-results');
        $noBank->assertDontSee('Unit Lengkap Siap', '#mpz-results');

        // Tab: Data Belum Lengkap.
        $incomplete = $this->withSession($session)->get('mpz?quick=incomplete');
        $incomplete->assertSee('Unit Belum Rekening', '#mpz-results');
        $incomplete->assertDontSee('Unit Lengkap Siap', '#mpz-results');

        // Tab: Nonaktif.
        $inactive = $this->withSession($session)->get('mpz?quick=inactive');
        $inactive->assertSee('Unit Pending Nonaktif', '#mpz-results');
        $inactive->assertDontSee('Unit Lengkap Siap', '#mpz-results');

        // Combined filter: Akun PIC = Sudah Punya Akun + quick = Belum Ada Rekening -> only Unit B!
        $combo = $this->withSession($session)->get('mpz?pic_status=has_pic&quick=no_bank');
        $combo->assertSee('Unit Belum Rekening', '#mpz-results');
        $combo->assertDontSee('Unit Lengkap Siap', '#mpz-results');
        $combo->assertDontSee('Unit Kosong Akun', '#mpz-results');

        // Export CSV honors quick filter and includes Rekening Terverifikasi column.
        $csvRes = $this->withSession($session)->get('mpz/ekspor?pic_status=has_pic');
        $csvRes->assertStatus(200);
        $csvBody = (string) $csvRes->response()->getBody();
        $this->assertStringContainsString('Rekening Terverifikasi', $csvBody);
        $this->assertStringContainsString('Unit Lengkap Siap', $csvBody);
        $this->assertStringContainsString(',Ya,', $csvBody);
        $this->assertStringContainsString('Unit Belum Rekening', $csvBody);
        $this->assertStringContainsString(',Belum,', $csvBody);
        $this->assertStringNotContainsString('Unit Kosong Akun', $csvBody);

        // PIC scope is strictly honored.
        $picA = (new UserModel())->where('username', 'pic.op.a')->first();
        $picList = $this->withSession(['user_id' => (int) $picA['id'], 'last_activity_ts' => time()])->get('mpz?quick=no_bank');
        $picList->assertSee('Tidak ada MPZ yang cocok');
        $picList->assertDontSee('Unit Belum Rekening', '#mpz-results');
    }

    public function testYayasanKomunitasAlwaysExternalSekolahMasjidFlexibleAndInlineBankAccount(): void
    {
        $admin     = (new UserModel())->where('username', 'admin.laz')->first();
        $catModel  = new MpzCategoryModel();
        $sekolah   = $catModel->where('code', 'SEKOLAH')->first();
        $masjid    = $catModel->where('code', 'MASJID')->first();
        $yayasan   = $catModel->where('code', 'YAYASAN')->first();
        $komunitas = $catModel->where('code', 'KOMUNITAS')->first();
        $session   = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        // Yayasan and Komunitas are always forced to EXTERNAL even if INTERNAL is posted.
        foreach ([$yayasan, $komunitas] as $cat) {
            $this->withSession($session)->post('mpz', [
                csrf_token()            => csrf_hash(),
                'mpz_form_source'       => 'index_modal',
                'affiliation_submitted' => '1',
                'category_id'           => (int) $cat['id'],
                'name'                  => 'Uji Wajib Eksternal ' . $cat['code'],
                'affiliation_type'      => 'INTERNAL',
                'internal_type'         => 'CABANG',
                'address'               => 'Jl. Uji Eksternal No. 9',
            ])->assertRedirectTo('/mpz');
            $saved = (new MpzUnitModel())->where('name', 'Uji Wajib Eksternal ' . $cat['code'])->first();
            $this->assertNotNull($saved);
            $this->assertSame('EXTERNAL', $saved['affiliation_type']);
            $this->assertNull($saved['internal_type']);
        }

        // Sekolah and Masjid can choose either EXTERNAL or INTERNAL.
        foreach ([$sekolah, $masjid] as $cat) {
            $this->withSession($session)->post('mpz', [
                csrf_token()            => csrf_hash(),
                'mpz_form_source'       => 'index_modal',
                'affiliation_submitted' => '1',
                'category_id'           => (int) $cat['id'],
                'name'                  => 'Uji Eksternal Boleh ' . $cat['code'],
                'affiliation_type'      => 'EXTERNAL',
                'internal_type'         => '',
                'address'               => 'Jl. Uji Fleksibel No. 10',
            ])->assertRedirectTo('/mpz');
            $saved = (new MpzUnitModel())->where('name', 'Uji Eksternal Boleh ' . $cat['code'])->first();
            $this->assertNotNull($saved);
            $this->assertSame('EXTERNAL', $saved['affiliation_type']);
            $this->assertNull($saved['internal_type']);
        }

        // Partial bank input rolls back and never flashes raw account number.
        $partialBank = $this->withSession($session)->post('mpz', [
            csrf_token()            => csrf_hash(),
            'mpz_form_source'       => 'index_modal',
            'affiliation_submitted' => '1',
            'category_id'           => (int) $yayasan['id'],
            'name'                  => 'Yayasan Bank Tidak Lengkap',
            'affiliation_type'      => 'EXTERNAL',
            'address'               => 'Jl. Bank No. 1',
            'bank_name'             => 'BSI',
            'account_number'        => '712345678901',
            'account_holder'        => '',
        ]);
        $partialBank->assertRedirect();
        $this->assertNull((new MpzUnitModel())->where('name', 'Yayasan Bank Tidak Lengkap')->first());
        $old = session()->getFlashdata('_ci_old_input');
        $this->assertArrayNotHasKey('account_number', $old['post'] ?? []);

        // Yayasan EXTERNAL with complete inline bank account saves encrypted and masked.
        $this->withSession($session)->post('mpz', [
            csrf_token()            => csrf_hash(),
            'mpz_form_source'       => 'index_modal',
            'affiliation_submitted' => '1',
            'category_id'           => (int) $yayasan['id'],
            'name'                  => 'Yayasan Eksternal Bank',
            'affiliation_type'      => 'EXTERNAL',
            'address'               => 'Jl. Bank Lengkap No. 2',
            'bank_name'             => 'BSI',
            'account_number'        => '712345678901',
            'account_holder'        => 'Yayasan Eksternal Bank',
        ])->assertRedirectTo('/mpz');

        $unit = (new MpzUnitModel())->where('name', 'Yayasan Eksternal Bank')->first();
        $this->assertNotNull($unit);
        $this->assertSame('EXTERNAL', $unit['affiliation_type']);

        $bank = (new MpzBankAccountModel())->where('unit_id', (int) $unit['id'])->first();
        $this->assertNotNull($bank);
        $this->assertSame('BSI', $bank['bank_name']);
        $this->assertSame('8901', $bank['account_number_last4']);
        $this->assertSame('VERIFIED', $bank['verification_status']);
        $this->assertStringNotContainsString('712345678901', (string) $bank['account_number_enc']);

        // List page shows masked last4 in edit data attrs and never exposes raw account number.
        $listPage = $this->withSession($session)->get('mpz');
        $listPage->assertSee('data-bank-last4="8901"');
        $listPage->assertSee('filter_bank_status');
        $listPage->assertDontSee('filter_region_id');
        $listPage->assertDontSee('712345678901');

        // Newly added bank account is immediately active (verified) and excluded from "none".
        $verifiedBank = $this->withSession($session)->get('mpz?bank_status=verified');
        $verifiedBank->assertSee('Yayasan Eksternal Bank', '#mpz-results');
        $pendingBank = $this->withSession($session)->get('mpz?bank_status=pending');
        $pendingBank->assertDontSee('Yayasan Eksternal Bank', '#mpz-results');
        $noneBank = $this->withSession($session)->get('mpz?bank_status=none');
        $noneBank->assertDontSee('Yayasan Eksternal Bank', '#mpz-results');

        // Edit page shows masked saved bank hint.
        $editPage = $this->withSession($session)->get("mpz/{$unit['id']}/edit");
        $editPage->assertSee('****8901');
        $editPage->assertDontSee('712345678901');
    }

    public function testMapsRouteShowsMarkersRespectsScopeAndRemovedRoutesReturn404(): void
    {
        $admin     = (new UserModel())->where('username', 'admin.laz')->first();
        $catModel  = new MpzCategoryModel();
        $sekolah   = $catModel->where('code', 'SEKOLAH')->first();
        $yayasan   = $catModel->where('code', 'YAYASAN')->first();
        $session   = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];
        $unitModel = new MpzUnitModel();

        // Removed master modules must not resolve to any route (404 / PageNotFoundException).
        foreach (['master/kategori', 'master/yayasan', 'master/grup', 'master/wilayah'] as $removedPath) {
            try {
                $res = $this->withSession($session)->get($removedPath);
                $res->assertStatus(404);
            } catch (\CodeIgniter\Exceptions\PageNotFoundException $e) {
                $this->assertStringContainsString($removedPath, $e->getMessage());
            }
        }

        // Sidebar shows Maps and omits removed modules.
        foreach (['beranda', 'mpz'] as $pagePath) {
            $page = $this->withSession($session)->get($pagePath);
            $page->assertStatus(200);
            $page->assertSee('Maps', '#appSidebar');
            $page->assertDontSee('Grup dan Kampus', '#appSidebar');
            $page->assertDontSee('Kategori MPZ', '#appSidebar');
            $page->assertDontSee('Yayasan Pengelola', '#appSidebar');
            $page->assertDontSee('Wilayah Kemitraan', '#appSidebar');
        }

        $bdgId = (int) $unitModel->insert([
            'code'               => 'MPZ-MAP-BDG',
            'name'               => 'Sekolah Peta Bandung',
            'category_id'        => (int) $sekolah['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'CABANG',
            'leader_title'       => 'Kepala Sekolah',
            'address'            => 'Jl. Patrakomala No. 50',
            'province'           => 'Jawa Barat',
            'city'               => 'Kota Bandung',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ], true);

        $jakselId = (int) $unitModel->insert([
            'code'               => 'MPZ-MAP-JKS',
            'name'               => 'Yayasan Peta Jaksel',
            'category_id'        => (int) $yayasan['id'],
            'affiliation_type'   => 'EXTERNAL',
            'leader_title'       => 'Ketua Yayasan',
            'address'            => 'Jl. Sisingamangaraja No. 1',
            'province'           => 'DKI Jakarta',
            'city'               => 'Jakarta Selatan',
            'partnership_status' => 'INACTIVE',
            'created_by'         => (int) $admin['id'],
        ], true);

        $unitModel->insert([
            'code'               => 'MPZ-MAP-NON',
            'name'               => 'Unit Tanpa Lokasi Peta',
            'category_id'        => (int) $yayasan['id'],
            'affiliation_type'   => 'EXTERNAL',
            'leader_title'       => 'Ketua Yayasan',
            'address'            => 'Jl. Tanpa Kota No. 1',
            'partnership_status' => 'ACTIVE',
            'created_by'         => (int) $admin['id'],
        ]);

        $mapsPage = $this->withSession($session)->get('maps');
        $mapsPage->assertStatus(200);
        $body = $mapsPage->getBody();
        $this->assertStringContainsString('id="mpz-map"', $body);
        $this->assertStringContainsString('-6.91066', $body);
        $this->assertStringContainsString('107.60987', $body);
        $this->assertStringContainsString('-6.24778', $body);
        $this->assertStringContainsString('106.80764', $body);
        $mapsPage->assertSee('Sekolah Peta Bandung');
        $mapsPage->assertSee('Yayasan Peta Jaksel');
        $mapsPage->assertSee('Unit Tanpa Lokasi Peta');

        // Without province filter, no province highlight polygon is embedded.
        $this->assertStringNotContainsString('id="mpz-map-province-geo"', $body);

        // Filters narrow markers cleanly and embed the selected province GeoJSON highlight.
        $filtered = $this->withSession($session)->get('maps?category_group=SEKOLAH&province=' . rawurlencode('Jawa Barat') . '&status=ACTIVE');
        $filtered->assertStatus(200);
        $filtered->assertSee('Sekolah Peta Bandung');
        $filtered->assertSee('Area ditandai: Jawa Barat');
        $filtered->assertDontSee('Yayasan Peta Jaksel');
        $filtered->assertDontSee('Unit Tanpa Lokasi Peta');
        $filteredBody = $filtered->getBody();
        $this->assertStringContainsString('id="mpz-map-province-geo"', $filteredBody);
        $this->assertStringContainsString('"KODE_PROV":"32"', $filteredBody);

        // Newer Papua province code (93 = Papua Selatan) also highlights even with zero markers.
        $papuaFiltered = $this->withSession($session)->get('maps?province=' . rawurlencode('Papua Selatan'));
        $papuaFiltered->assertStatus(200);
        $papuaFiltered->assertSee('Area ditandai: Papua Selatan');
        $this->assertStringContainsString('"KODE_PROV":"93"', $papuaFiltered->getBody());

        // Distinct marker variants for Sekolah & Masjid (Cabang, Mitra, Eksternal) and affiliation filter.
        $masjid = $catModel->where('code', 'MASJID')->first();
        $variantSeeds = [
            ['code' => 'MPZ-VAR-SM', 'name' => 'Sekolah Mitra Uji', 'cat' => (int) $sekolah['id'], 'aff' => 'INTERNAL', 'sub' => 'MITRA', 'city' => 'Kota Bekasi', 'prov' => 'Jawa Barat'],
            ['code' => 'MPZ-VAR-SE', 'name' => 'Sekolah Eksternal Uji', 'cat' => (int) $sekolah['id'], 'aff' => 'EXTERNAL', 'sub' => null, 'city' => 'Kota Depok', 'prov' => 'Jawa Barat'],
            ['code' => 'MPZ-VAR-MC', 'name' => 'Masjid Cabang Uji', 'cat' => (int) $masjid['id'], 'aff' => 'INTERNAL', 'sub' => 'CABANG', 'city' => 'Jakarta Pusat', 'prov' => 'DKI Jakarta'],
            ['code' => 'MPZ-VAR-MM', 'name' => 'Masjid Mitra Uji', 'cat' => (int) $masjid['id'], 'aff' => 'INTERNAL', 'sub' => 'MITRA', 'city' => 'Jakarta Timur', 'prov' => 'DKI Jakarta'],
            ['code' => 'MPZ-VAR-ME', 'name' => 'Masjid Eksternal Uji', 'cat' => (int) $masjid['id'], 'aff' => 'EXTERNAL', 'sub' => null, 'city' => 'Jakarta Barat', 'prov' => 'DKI Jakarta'],
        ];
        foreach ($variantSeeds as $v) {
            $unitModel->insert([
                'code'               => $v['code'],
                'name'               => $v['name'],
                'category_id'        => $v['cat'],
                'affiliation_type'   => $v['aff'],
                'internal_type'      => $v['sub'],
                'leader_title'       => 'Pimpinan',
                'address'            => 'Jl. Uji Varian',
                'province'           => $v['prov'],
                'city'               => $v['city'],
                'partnership_status' => 'ACTIVE',
                'created_by'         => (int) $admin['id'],
            ]);
        }

        $allMapsBody = $this->withSession($session)->get('maps')->getBody();
        foreach (['SEKOLAH_INTERNAL_CABANG', 'SEKOLAH_INTERNAL_MITRA', 'SEKOLAH_EXTERNAL', 'MASJID_INTERNAL_CABANG', 'MASJID_INTERNAL_MITRA', 'MASJID_EXTERNAL'] as $expectedKey) {
            $this->assertStringContainsString('"marker_key":"' . $expectedKey . '"', $allMapsBody);
        }

        $cabangOnly = $this->withSession($session)->get('maps?affiliation=INTERNAL_CABANG');
        $cabangOnly->assertSee('Sekolah Peta Bandung');
        $cabangOnly->assertSee('Masjid Cabang Uji');
        $cabangOnly->assertDontSee('Sekolah Mitra Uji');
        $cabangOnly->assertDontSee('Masjid Mitra Uji');
        $cabangOnly->assertDontSee('Sekolah Eksternal Uji');
        $cabangOnly->assertDontSee('Masjid Eksternal Uji');

        $mitraOnly = $this->withSession($session)->get('maps?affiliation=INTERNAL_MITRA');
        $mitraOnly->assertSee('Sekolah Mitra Uji');
        $mitraOnly->assertSee('Masjid Mitra Uji');
        $mitraOnly->assertDontSee('Masjid Cabang Uji');
        $mitraOnly->assertDontSee('Masjid Eksternal Uji');

        $extOnly = $this->withSession($session)->get('maps?affiliation=EXTERNAL');
        $extOnly->assertSee('Sekolah Eksternal Uji');
        $extOnly->assertSee('Masjid Eksternal Uji');
        $extOnly->assertDontSee('Sekolah Peta Bandung');
        $extOnly->assertDontSee('Masjid Cabang Uji');

        // Unit-scoped PIC (MPZ) cannot open Maps (PRD §5.2: maps.read is not granted to mpz).
        $picRole = (new RoleModel())->where('code', 'mpz')->first();
        $picId   = (int) (new UserModel())->insert([
            'email'         => 'pic.maps@example.test',
            'username'      => 'pic.maps',
            'full_name'     => 'PIC Maps Uji',
            'password_hash' => password_hash('MapsSandi#2026', PASSWORD_DEFAULT),
            'status'        => 'ACTIVE',
        ], true);
        (new UserRoleAssignmentModel())->insert([
            'user_id'         => $picId,
            'role_id'         => (int) $picRole['id'],
            'scope_type'      => 'UNIT',
            'scope_unit_id'   => $bdgId,
            'valid_from'      => date('Y-m-d'),
            'assigned_reason' => 'Uji scope maps',
        ]);

        $this->withSession(['user_id' => $picId, 'last_activity_ts' => time()])->get('maps')->assertStatus(403);

        // Koordinator Regional with maps.read only sees their assigned unit on Maps.
        $koordRole = (new RoleModel())->where('code', 'koordinator_regional')->first();
        $koordId   = (int) (new UserModel())->insert([
            'email'         => 'koord.maps@example.test',
            'username'      => 'koord.maps',
            'full_name'     => 'Koordinator Maps Uji',
            'password_hash' => password_hash('MapsSandi#2026', PASSWORD_DEFAULT),
            'status'        => 'ACTIVE',
        ], true);
        (new UserRoleAssignmentModel())->insert([
            'user_id'         => $koordId,
            'role_id'         => (int) $koordRole['id'],
            'scope_type'      => 'UNIT',
            'scope_unit_id'   => $bdgId,
            'valid_from'      => date('Y-m-d'),
            'assigned_reason' => 'Uji scope maps koordinator',
        ]);

        $koordMaps = $this->withSession(['user_id' => $koordId, 'last_activity_ts' => time()])->get('maps');
        $koordMaps->assertStatus(200);
        $koordMaps->assertSee('Sekolah Peta Bandung');
        $koordMaps->assertDontSee('Yayasan Peta Jaksel');
        $koordMaps->assertDontSee('Unit Tanpa Lokasi Peta');
        $this->assertNotSame($bdgId, $jakselId);
    }
}
