<?php

namespace Tests\Feature;

use App\Database\Seeds\CoreSeeder;
use App\Libraries\AccountNotificationService;
use App\Libraries\AuditService;
use App\Libraries\AuthService;
use App\Libraries\BankAccountCrypto;
use App\Libraries\FinancialCalculator;
use App\Libraries\InvitationService;
use App\Models\AkadRuleModel;
use App\Models\AuditEventModel;
use App\Models\MpzBankAccountModel;
use App\Models\MpzCategoryModel;
use App\Models\MpzGroupMemberModel;
use App\Models\MpzGroupModel;
use App\Models\MpzUnitModel;
use App\Models\OnboardingRequestModel;
use App\Models\PeriodModel;
use App\Models\RegionMembershipModel;
use App\Models\RegionModel;
use App\Models\RoleModel;
use App\Models\ServiceModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class CoreSystemTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $seed        = CoreSeeder::class;
    protected $namespace   = 'App';

    public function testFinancialCalculatorBasisPointsMatchPrd(): void
    {
        $result = FinancialCalculator::calculateBreakdown([
            ['amount_rp' => 101, 'bps' => 1250],
            ['amount_rp' => 103, 'bps' => 2000],
        ]);

        $this->assertSame(204, $result['total_himpun']);
        $this->assertSame(34, $result['dikelola_laz']);
        $this->assertSame(170, $result['dikembalikan']);
        $this->assertSame(13, $result['lines'][0]['laz_rp']);
        $this->assertSame(21, $result['lines'][1]['laz_rp']);
        $this->assertSame(1, FinancialCalculator::roundHalfUp(4, 1250));
        $this->assertSame('12,5%', FinancialCalculator::formatBpsPercent(1250));
    }

    public function testBankAccountCryptoEncryptsAndMasks(): void
    {
        $crypto = new BankAccountCrypto();
        $result = $crypto->encrypt('7123-4567-8901');

        $this->assertSame('8901', $result['last4']);
        $this->assertSame('****8901', $result['masked']);
        $this->assertStringNotContainsString('712345678901', $result['encrypted']);
        $this->assertSame('712345678901', $crypto->decrypt($result['encrypted']));

        $this->expectException(\InvalidArgumentException::class);
        $crypto->encrypt('ABC123456789');
    }

    public function testAuditServiceRedactsSensitiveKeys(): void
    {
        $audit = new AuditService();
        $audit->log(
            'TEST_REDACT',
            'USER',
            '1',
            'SUCCESS',
            'Pengujian sanitasi',
            [
                'email'          => 'uji@lembaga.org',
                'password'       => 'Rahasia123',
                'token'          => 'abcdef',
                'account_number' => '1234567890',
                'nested'         => ['secret_key' => 'xyz'],
            ]
        );

        $row  = (new AuditEventModel())->where('action', 'TEST_REDACT')->first();
        $meta = json_decode((string) $row['metadata_json'], true);

        $this->assertSame('uji@lembaga.org', $meta['email']);
        $this->assertSame('[REDACTED]', $meta['password']);
        $this->assertSame('[REDACTED]', $meta['token']);
        $this->assertSame('[REDACTED]', $meta['account_number']);
        $this->assertSame('[REDACTED]', $meta['nested']['secret_key']);
    }

    public function testLoginAcceptsUsernameOrEmailWithoutFlashingPassword(): void
    {
        $admin = (new UserModel())->where('email', 'admin.laz@lazwaf-alazhar.local')->first();

        foreach ([' ADMIN.LAZ ', $admin['email']] as $identifier) {
            $login = $this->withSession([])->post('login', [
                csrf_token() => csrf_hash(),
                'identifier' => $identifier,
                'password'   => 'password',
            ]);
            $login->assertRedirectTo('/beranda');
            $login->assertSessionHas('user_id', (int) $admin['id']);
        }

        foreach (['superadmin', 'keuangan'] as $demoUsername) {
            $demoUser = (new UserModel())->where('username', $demoUsername)->first();
            $this->assertNotNull($demoUser);
            $login = $this->withSession([])->post('login', [
                csrf_token() => csrf_hash(),
                'identifier' => $demoUsername,
                'password'   => 'password',
            ]);
            $login->assertRedirectTo('/beranda');
            $login->assertSessionHas('user_id', (int) $demoUser['id']);
        }

        $emptyPassword = $this->withSession([])->post('login', [
            csrf_token() => csrf_hash(),
            'identifier' => 'admin.laz',
            'password'   => '',
        ]);
        $emptyPassword->assertRedirect();
        $emptyPassword->assertSessionMissing('user_id');
        $emptyPassword->assertSessionHas('login_identifier', 'admin.laz');
        $emptyPassword->assertSessionHas('error', 'Masukkan kata sandi Anda.');
        $emptyPassword->assertSessionMissing('_ci_old_input');

        $rejected = $this->withSession([])->post('login', [
            csrf_token() => csrf_hash(),
            'identifier' => 'admin.laz',
            'password'   => 'SalahSandi!',
        ]);
        $rejected->assertRedirect();
        $rejected->assertSessionMissing('user_id');
        $rejected->assertSessionHas('login_identifier', 'admin.laz');
        $rejected->assertSessionMissing('_ci_old_input');

        $loginAfterFail = $this->withSession([
            'login_identifier' => 'admin.laz',
            'error'            => 'Username/email atau kata sandi tidak sesuai.',
            '__ci_vars'        => [
                'login_identifier' => 'old',
                'error'            => 'old',
            ],
        ])->get('login');
        $loginAfterFail->assertStatus(200);
        $loginAfterFail->assertSee('value="admin.laz"');
        $loginAfterFail->assertDontSee('SalahSandi!');
    }

    public function testAuthLoginLockoutAndImmediateRevocation(): void
    {
        $auth  = new AuthService();
        $email = 'admin.laz@lazwaf-alazhar.local';

        foreach (['admin.laz', $email, 'admin.laz', $email, 'admin.laz'] as $identifier) {
            $fail = $auth->attemptLogin($identifier, 'SalahSandi!');
            $this->assertFalse($fail['ok']);
        }

        $locked = $auth->attemptLogin($email, 'password');
        $this->assertFalse($locked['ok']);
        $this->assertStringContainsString('terkunci', strtolower((string) $locked['error']));

        (new UserModel())->where('email', $email)
            ->set(['locked_until' => null, 'failed_login_attempts' => 0])
            ->update();

        $ok = $auth->attemptLogin('admin.laz', 'password');
        $this->assertTrue($ok['ok']);
        $this->assertArrayNotHasKey('password_hash', $ok['user']);

        // Immediate revocation must take effect on next currentUser() lookup.
        (new UserModel())->update($ok['user']['id'], ['status' => 'REVOKED']);
        $auth->resetCache();
        $this->assertNull($auth->currentUser());
    }

    public function testInvitationSingleUseActivationAndTokenHashStorage(): void
    {
        $mpzRole = (new RoleModel())->where('code', 'mpz')->first();
        $cat     = (new MpzCategoryModel())->where('code', 'YAYASAN')->first();
        $unitId  = (new MpzUnitModel())->insert([
            'code'               => 'YYS-TEST-01',
            'name'               => 'Yayasan Uji Mandiri',
            'category_id'        => $cat['id'],
            'leader_title'       => 'Ketua Yayasan',
            'partnership_status' => 'ACTIVE',
            'active_from'        => date('Y-m-d'),
        ], true);

        $service = new InvitationService();
        $created = $service->create([
            'email'         => 'pic.yayasan@example.org',
            'full_name'     => 'PIC Uji Yayasan',
            'role_id'       => $mpzRole['id'],
            'scope_type'    => 'UNIT',
            'scope_unit_id' => $unitId,
            'reason'        => 'Undangan uji',
        ]);

        $this->assertNotSame($created['token'], $created['invitation']['token_hash']);
        $this->assertSame(hash('sha256', $created['token']), $created['invitation']['token_hash']);

        $accepted = $service->accept($created['token'], 'KuatSandi#2026', 'PIC Uji Yayasan');
        $this->assertSame('pic.yayasan@example.org', $accepted['email']);

        // Token reuse must fail.
        $this->assertNull($service->findValidByToken($created['token']));

        // Newly activated user must only access the assigned unit.
        $auth = new AuthService();
        $login = $auth->attemptLogin($accepted['username'], 'KuatSandi#2026');
        $this->assertTrue($login['ok']);
        $this->assertSame($accepted['user_id'], $login['user']['id']);
        $this->assertSame([(int) $unitId], $auth->accessibleUnitIds());
        $this->assertTrue($auth->canAccessUnit((int) $unitId));
        $this->assertFalse($auth->canAccessUnit(999999));
    }

    public function testExtensibleCategoryYayasanGroupAndBankAccountSod(): void
    {
        $admin = (new UserModel())->where('email', 'admin.laz@lazwaf-alazhar.local')->first();
        $fin   = (new UserModel())->where('email', 'keuangan@lazwaf-alazhar.local')->first();

        $catModel = new MpzCategoryModel();
        $newCatId = $catModel->insert([
            'code'                 => 'PONTREN',
            'name'                 => 'Pondok Pesantren',
            'entity_group'         => 'PENDIDIKAN_AL_AZHAR',
            'default_leader_title' => 'Pimpinan Pondok',
            'is_active'            => 1,
        ], true);

        $yayasanCat = $catModel->where('code', 'YAYASAN')->first();
        $unitModel  = new MpzUnitModel();
        $unitA = (int) $unitModel->insert([
            'code'               => 'YYS-001',
            'name'               => 'Yayasan Mitra Satu',
            'category_id'        => $yayasanCat['id'],
            'leader_title'       => 'Ketua Yayasan',
            'partnership_status' => 'ACTIVE',
            'created_by'         => $admin['id'],
        ], true);
        $unitB = (int) $unitModel->insert([
            'code'               => 'PNT-001',
            'name'               => 'Pondok Pesantren Mitra',
            'category_id'        => $newCatId,
            'leader_title'       => 'Pimpinan Pondok',
            'partnership_status' => 'ACTIVE',
            'created_by'         => $admin['id'],
        ], true);

        $groupId = (int) (new MpzGroupModel())->insert([
            'code'       => 'GRP-YYS-01',
            'name'       => 'Jaringan Yayasan Uji',
            'group_type' => 'JARINGAN_YAYASAN',
            'status'     => 'ACTIVE',
        ], true);
        $memberModel = new MpzGroupMemberModel();
        $memberModel->insert(['group_id' => $groupId, 'unit_id' => $unitA, 'valid_from' => date('Y-m-d')]);
        $memberModel->insert(['group_id' => $groupId, 'unit_id' => $unitB, 'valid_from' => date('Y-m-d')]);

        $this->assertSame(2, $memberModel->where('group_id', $groupId)->where('valid_to', null)->countAllResults());

        // Add encrypted bank account as admin, verify SoD blocks self-verification.
        $crypto = (new BankAccountCrypto())->encrypt('9988776655');
        $bankId = (int) (new MpzBankAccountModel())->insert([
            'unit_id'              => $unitA,
            'bank_name'            => 'BSI',
            'account_number_enc'   => $crypto['encrypted'],
            'account_number_last4' => $crypto['last4'],
            'account_holder'       => 'Yayasan Mitra Satu',
            'is_primary'           => 1,
            'verification_status'  => 'PENDING',
            'is_active'            => 1,
            'created_by'           => $admin['id'],
        ], true);

        $token = csrf_hash();
        $blocked = $this->withSession(['user_id' => (int) $admin['id'], 'last_activity_ts' => time()])
            ->post("mpz/{$unitA}/rekening/{$bankId}/verifikasi", [
                csrf_token()        => $token,
                'decision'          => 'VERIFIED',
                'verification_note' => 'Self test',
            ]);
        $blocked->assertRedirect();
        $this->assertSame('PENDING', (new MpzBankAccountModel())->find($bankId)['verification_status']);

        // Different user with bank_accounts.verify succeeds.
        $this->withSession(['user_id' => (int) $fin['id'], 'last_activity_ts' => time()])
            ->post("mpz/{$unitA}/rekening/{$bankId}/verifikasi", [
                csrf_token()        => csrf_hash(),
                'decision'          => 'VERIFIED',
                'verification_note' => 'Cocok dengan buku rekening',
            ]);
        $updated = (new MpzBankAccountModel())->find($bankId);
        $this->assertSame('VERIFIED', $updated['verification_status']);
        $this->assertSame((int) $fin['id'], (int) $updated['verified_by']);

        // Also ensure bank_accounts.verify blocks creator if creator holds both roles.
        $finBankId = (int) (new MpzBankAccountModel())->insert([
            'unit_id'              => $unitA,
            'bank_name'            => 'Muamalat',
            'account_number_enc'   => $crypto['encrypted'],
            'account_number_last4' => $crypto['last4'],
            'account_holder'       => 'Yayasan Mitra Satu',
            'is_primary'           => 0,
            'verification_status'  => 'PENDING',
            'is_active'            => 1,
            'created_by'           => $fin['id'],
        ], true);

        $sodRes = $this->withSession(['user_id' => (int) $fin['id'], 'last_activity_ts' => time()])
            ->post("mpz/{$unitA}/rekening/{$finBankId}/verifikasi", [
                csrf_token()        => csrf_hash(),
                'decision'          => 'VERIFIED',
                'verification_note' => 'Self verify',
            ]);
        $sodRes->assertRedirect();
        $stillPending = (new MpzBankAccountModel())->find($finBankId);
        $this->assertSame('PENDING', $stillPending['verification_status']);
    }

    public function testPublicOnboardingSubmissionAndAdminApprovalFlow(): void
    {
        $yayasanCat = (new MpzCategoryModel())->where('code', 'YAYASAN')->first();
        $sekolahCat = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();

        // Seed an existing internal unit to ensure public /ajukan-akses never enumerates it.
        (new MpzUnitModel())->insert([
            'code'               => 'PRIV-001',
            'name'               => 'Unit Rahasia Internal Uji',
            'category_id'        => (int) $sekolahCat['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'CABANG',
            'leader_title'       => 'Kepala Sekolah',
            'partnership_status' => 'ACTIVE',
        ]);

        // Public form renders Data MPZ fields, omits affiliation inputs, and hides existing units dropdown.
        $formPage = $this->withSession([])->get('ajukan-akses');
        $formPage->assertStatus(200);
        $formPage->assertSee('Gabung MPZ');
        $formPage->assertSee('Data Mitra');
        $formPage->assertSee('Lokasi');
        $formPage->assertSee('Kontak');
        $formPage->assertSee('Nomer Rekening');
        $formPage->assertSee('ajukan-akses/wilayah');
        $formPage->assertDontSee('name="affiliation_type"');
        $formPage->assertDontSee('name="internal_type"');
        $formPage->assertDontSee('Unit Rahasia Internal Uji');
        $formPage->assertDontSee('onboarding_unit_id');

        // Public region lookup endpoint works for unauthenticated visitors.
        $publicKota = $this->withSession([])->get('ajukan-akses/wilayah/kota');
        $publicKota->assertStatus(200);
        $kotaJson = json_decode((string) $publicKota->response()->getBody(), true);
        $this->assertTrue($kotaJson['ok'] ?? false);
        $this->assertCount(514, $kotaJson['items'] ?? []);

        // Partial bank input is rejected and raw account number is never flashed.
        $partialBank = $this->withSession([])->post('ajukan-akses', [
            csrf_token()     => csrf_hash(),
            'category_id'    => (int) $yayasanCat['id'],
            'name'           => 'Yayasan Rekening Kurang',
            'address'        => 'Jl. Gagal Bank No. 1',
            'pic_name'       => 'Pengurus Gagal',
            'email'          => 'gagal.bank@cahayaumat.test',
            'bank_name'      => 'BSI',
            'account_number' => '700112233445',
            'account_holder' => '',
        ]);
        $partialBank->assertRedirectTo('/ajukan-akses');
        $oldInput = session()->getFlashdata('_ci_old_input');
        $this->assertArrayNotHasKey('account_number', $oldInput['post'] ?? []);
        $this->assertNull((new OnboardingRequestModel())->where('applicant_email', 'gagal.bank@cahayaumat.test')->first());

        // Complete submission ignores tampered affiliation (stays null until LAZ decides) and encrypts bank.
        $submit = $this->withSession([])->post('ajukan-akses', [
            csrf_token()            => csrf_hash(),
            'affiliation_submitted' => '1',
            'category_id'           => (int) $yayasanCat['id'],
            'name'                  => 'Yayasan Cahaya Umat',
            'affiliation_type'      => 'INTERNAL',
            'internal_type'         => 'CABANG',
            'address'               => 'Jl. Cahaya Umat No. 12',
            'postal_code'           => '40111',
            'province'              => 'Jawa Barat',
            'city'                  => 'Kota Bandung',
            'district'              => 'Sumur Bandung',
            'subdistrict'           => 'Braga',
            'pic_name'              => 'Pengurus Uji',
            'phone'                 => '081200000001',
            'email'                 => 'sekretaris@cahayaumat.test',
            'bank_name'             => 'BSI',
            'account_number'        => '712399887766',
            'account_holder'        => 'Yayasan Cahaya Umat',
        ]);
        $submit->assertRedirectTo('/ajukan-akses');

        $req = (new OnboardingRequestModel())->where('applicant_email', 'sekretaris@cahayaumat.test')->first();
        $this->assertNotNull($req);
        $this->assertSame('SUBMITTED', $req['status']);
        $this->assertNull($req['affiliation_type']);
        $this->assertNull($req['internal_type']);
        $this->assertSame('Jawa Barat', $req['province']);
        $this->assertSame('Kota Bandung', $req['city']);
        $this->assertSame('Sumur Bandung', $req['district']);
        $this->assertSame('Braga', $req['subdistrict']);
        $this->assertSame('40111', $req['postal_code']);
        $this->assertSame('7766', $req['bank_account_last4']);
        $this->assertStringNotContainsString('712399887766', (string) $req['bank_account_number_enc']);

        // Admin queue renders full submitted metadata + "Ditentukan LAZ" + masked bank only, without revision option.
        $admin   = (new UserModel())->where('email', 'admin.laz@lazwaf-alazhar.local')->first();
        $session = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];
        $queue   = $this->withSession($session)->get('akses/onboarding');
        $queue->assertStatus(200);
        $queue->assertSee('Yayasan Cahaya Umat');
        $queue->assertSee('Kota Bandung');
        $queue->assertSee('Ditentukan LAZ');
        $queue->assertSee('****7766');
        $queue->assertDontSee('712399887766');
        $queue->assertDontSee('Minta revisi');
        $queue->assertDontSee('Perlu Revisi');
        $queue->assertDontSee('from:select');
        $queue->assertSee('akun dibuat menyusul');

        // REVISION_REQUESTED decision is no longer accepted.
        $this->withSession($session)->post("akses/onboarding/{$req['id']}/putusan", [
            csrf_token()  => csrf_hash(),
            'decision'    => 'REVISION_REQUESTED',
            'review_note' => 'Tes revisi',
        ])->assertRedirect();
        $this->assertSame('SUBMITTED', (new OnboardingRequestModel())->find($req['id'])['status']);

        // Sekolah request requires LAZ to specify Mitra/Cabang when approving as INTERNAL.
        $this->withSession([])->post('ajukan-akses', [
            csrf_token()       => csrf_hash(),
            'category_id'      => (int) $sekolahCat['id'],
            'name'             => 'Sekolah Baru Gabung',
            'affiliation_type' => 'EXTERNAL',
            'address'          => 'Jl. Sekolah Baru No. 5',
            'pic_name'         => 'Kepala Sekolah Uji',
            'email'            => 'kepsek@sekolahbaru.test',
        ])->assertRedirectTo('/ajukan-akses');
        $sekolahReq = (new OnboardingRequestModel())->where('applicant_email', 'kepsek@sekolahbaru.test')->first();
        $this->assertNotNull($sekolahReq);
        $this->assertNull($sekolahReq['affiliation_type']);

        $missingSub = $this->withSession($session)->post("akses/onboarding/{$sekolahReq['id']}/putusan", [
            csrf_token()       => csrf_hash(),
            'decision'         => 'APPROVED',
            'affiliation_type' => 'INTERNAL',
            'internal_type'    => '',
        ]);
        $missingSub->assertRedirectTo('/akses/onboarding');
        $this->assertSame('SUBMITTED', (new OnboardingRequestModel())->find($sekolahReq['id'])['status']);

        $this->withSession($session)->post("akses/onboarding/{$sekolahReq['id']}/putusan", [
            csrf_token()       => csrf_hash(),
            'decision'         => 'APPROVED',
            'affiliation_type' => 'INTERNAL',
            'internal_type'    => 'MITRA',
        ])->assertRedirectTo('/akses/onboarding');
        $approvedSekolahReq  = (new OnboardingRequestModel())->find($sekolahReq['id']);
        $approvedSekolahUnit = (new MpzUnitModel())->find((int) $approvedSekolahReq['unit_id']);
        $this->assertSame('INTERNAL', $approvedSekolahReq['affiliation_type']);
        $this->assertSame('MITRA', $approvedSekolahReq['internal_type']);
        $this->assertSame('INTERNAL', $approvedSekolahUnit['affiliation_type']);
        $this->assertSame('MITRA', $approvedSekolahUnit['internal_type']);
        $this->assertNull((new UserModel())->where('email', 'kepsek@sekolahbaru.test')->first());

        // Approving Yayasan forces EXTERNAL even if admin POST sends INTERNAL + CABANG, copies fields & encrypted bank (PENDING),
        // and does NOT create a user account or send an email automatically.
        $approve = $this->withSession($session)->post("akses/onboarding/{$req['id']}/putusan", [
            csrf_token()       => csrf_hash(),
            'decision'         => 'APPROVED',
            'affiliation_type' => 'INTERNAL',
            'internal_type'    => 'CABANG',
            'review_note'      => 'Data valid',
        ]);
        $approve->assertRedirectTo('/akses/onboarding');

        $after = (new OnboardingRequestModel())->find($req['id']);
        $this->assertSame('APPROVED', $after['status']);
        $this->assertSame('EXTERNAL', $after['affiliation_type']);
        $this->assertNull($after['internal_type']);
        $this->assertNotEmpty($after['unit_id']);
        $this->assertNull($after['invitation_id']);

        $newUnit = (new MpzUnitModel())->find((int) $after['unit_id']);
        $this->assertNotNull($newUnit);
        $this->assertSame('EXTERNAL', $newUnit['affiliation_type']);
        $this->assertNull($newUnit['internal_type']);
        $this->assertSame('Jl. Cahaya Umat No. 12', $newUnit['address']);
        $this->assertSame('40111', $newUnit['postal_code']);
        $this->assertSame('Jawa Barat', $newUnit['province']);
        $this->assertSame('Kota Bandung', $newUnit['city']);
        $this->assertSame('Sumur Bandung', $newUnit['district']);
        $this->assertSame('Braga', $newUnit['subdistrict']);
        $this->assertSame('Pengurus Uji', $newUnit['pic_name']);
        $this->assertSame('081200000001', $newUnit['phone']);

        $copiedBank = (new MpzBankAccountModel())->where('unit_id', (int) $newUnit['id'])->first();
        $this->assertNotNull($copiedBank);
        $this->assertSame('BSI', $copiedBank['bank_name']);
        $this->assertSame('7766', $copiedBank['account_number_last4']);
        $this->assertSame('VERIFIED', $copiedBank['verification_status']);
        $this->assertSame(1, (int) $copiedBank['is_primary']);
        $this->assertSame('712399887766', (new BankAccountCrypto())->decrypt((string) $copiedBank['account_number_enc']));

        // No account created and no login credentials notice/email triggered on approval.
        $this->assertNull((new UserModel())->where('email', 'sekretaris@cahayaumat.test')->first());
        $this->assertNull(session()->getFlashdata('account_credentials_notice'));
        $emailAudits = (new AuditEventModel())
            ->like('action', 'ACCOUNT_EMAIL_', 'after')
            ->findAll();
        $this->assertCount(0, $emailAudits);

        $approvedQueue = $this->withSession($session)->get('akses/onboarding');
        $approvedQueue->assertSee('Menunggu akun');
        $approvedQueue->assertSee('create_unit=' . (int) $newUnit['id']);

        // Later, admin creates the account manually in Manajemen Pengguna with send_email checked.
        $createAccount = $this->withSession($session)->post('akses/pengguna', [
            csrf_token()     => csrf_hash(),
            'user_group'     => 'mpz',
            'scope_unit_ids' => [(int) $newUnit['id']],
            'full_name'      => 'Pengurus Uji',
            'email'          => 'sekretaris@cahayaumat.test',
            'password'       => 'SandiBaru#123',
            'send_email'     => '1',
        ]);
        $createAccount->assertRedirectTo('/akses/pengguna?tab=mpz');

        $newUser = (new UserModel())->where('email', 'sekretaris@cahayaumat.test')->first();
        $this->assertNotNull($newUser);
        $this->assertSame('ACTIVE', $newUser['status']);
        $this->assertTrue(password_verify('SandiBaru#123', (string) $newUser['password_hash']));

        $notice = session()->getFlashdata('account_credentials_notice');
        $this->assertIsArray($notice);
        $this->assertSame('sekretaris@cahayaumat.test', $notice['email'] ?? null);
        $this->assertFalse($notice['email_sent'] ?? true);

        // Onboarding queue now recognizes the active MPZ account for the approved unit.
        $afterAccountQueue = $this->withSession($session)->get('akses/onboarding?status=APPROVED');
        $afterAccountQueue->assertSee('Akun aktif');
        $afterAccountQueue->assertDontSee('create_unit=' . (int) $newUnit['id']);

        $auditRows = (new AuditEventModel())->findAll();
        foreach ($auditRows as $row) {
            $this->assertStringNotContainsString('SandiBaru#123', (string) ($row['metadata_json'] ?? ''));
            $this->assertStringNotContainsString('SandiBaru#123', (string) ($row['reason'] ?? ''));
            $this->assertStringNotContainsString('712399887766', (string) ($row['metadata_json'] ?? ''));
            $this->assertStringNotContainsString('712399887766', (string) ($row['reason'] ?? ''));
        }
    }

    public function testPublicOnboardingToggleHidesLinkAndBlocksPublicSubmission(): void
    {
        $admin      = (new UserModel())->where('username', 'admin.laz')->first();
        $fin        = (new UserModel())->where('username', 'keuangan')->first();
        $yayasanCat = (new MpzCategoryModel())->where('code', 'YAYASAN')->first();
        $adminSess  = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        // Default enabled: login page links to Gabung MPZ and onboarding page shows Aktif badge.
        $loginOpen = $this->withSession([])->get('login');
        $loginOpen->assertStatus(200);
        $loginOpen->assertSee('Gabung MPZ');

        $queueOpen = $this->withSession($adminSess)->get('akses/onboarding');
        $queueOpen->assertSee('Nonaktifkan Gabung MPZ');

        // Unauthorized role (koordinator_regional lacks onboarding.review) cannot toggle setting.
        $koord = (new UserModel())->where('username', 'koordinator')->first();
        $this->withSession(['user_id' => (int) $koord['id'], 'last_activity_ts' => time()])
            ->post('akses/onboarding/pengaturan', [
                csrf_token() => csrf_hash(),
                'enabled'    => '0',
            ])
            ->assertStatus(403);

        // Disable public Gabung MPZ.
        $this->withSession($adminSess)->post('akses/onboarding/pengaturan', [
            csrf_token() => csrf_hash(),
            'enabled'    => '0',
        ])->assertRedirectTo('/akses/onboarding');

        $loginClosed = $this->withSession([])->get('login');
        $loginClosed->assertStatus(200);
        $loginClosed->assertDontSee('href="' . site_url('ajukan-akses') . '"');
        $loginClosed->assertSee('Pendaftaran mandiri Gabung MPZ sedang ditutup sementara');

        $closedForm = $this->withSession([])->get('ajukan-akses');
        $closedForm->assertStatus(200);
        $closedForm->assertSee('Pendaftaran Gabung MPZ Ditutup Sementara');
        $closedForm->assertDontSee('Kirim Permohonan Gabung MPZ');

        $blockedPost = $this->withSession([])->post('ajukan-akses', [
            csrf_token()  => csrf_hash(),
            'category_id' => (int) $yayasanCat['id'],
            'name'        => 'Yayasan Ditolak Saat Tutup',
            'address'     => 'Jl. Tutup No. 1',
            'pic_name'    => 'Pemohon Ditolak',
            'email'       => 'tutup@example.test',
        ]);
        $blockedPost->assertRedirectTo('/ajukan-akses');
        $this->assertNull((new OnboardingRequestModel())->where('applicant_email', 'tutup@example.test')->first());

        $queueClosed = $this->withSession($adminSess)->get('akses/onboarding');
        $queueClosed->assertSee('Aktifkan Gabung MPZ');

        // Re-enable public Gabung MPZ.
        $this->withSession($adminSess)->post('akses/onboarding/pengaturan', [
            csrf_token() => csrf_hash(),
            'enabled'    => '1',
        ])->assertRedirectTo('/akses/onboarding');

        $this->withSession([])->get('login')->assertSee('Gabung MPZ');
        $this->withSession([])->get('ajukan-akses')->assertSee('Kirim Permohonan Gabung MPZ');

        $toggleAudits = (new AuditEventModel())->where('action', 'ONBOARDING_PUBLIC_TOGGLE')->findAll();
        $this->assertCount(2, $toggleAudits);
    }

    public function testAccountNotificationServiceSkipsPlaceholderAndLogsSafely(): void
    {
        $notifier = new AccountNotificationService();
        $res      = $notifier->sendLoginInfo([
            'user_id'   => 99,
            'full_name' => 'PIC Placeholder',
            'email'     => 'pic.unit@mpz.local',
            'username'  => 'pic.unit',
            'password'  => 'SandiRahasia#99',
        ], ['mode' => 'create', 'send_email' => true]);

        $this->assertFalse($res['sent']);
        $this->assertSame('SKIPPED', $res['status']);
        $row = (new AuditEventModel())->where('action', 'ACCOUNT_EMAIL_SKIPPED')->orderBy('id', 'DESC')->first();
        $this->assertNotNull($row);
        $this->assertStringNotContainsString('SandiRahasia#99', (string) ($row['metadata_json'] ?? ''));
        $this->assertStringNotContainsString('SandiRahasia#99', (string) ($row['reason'] ?? ''));
    }

    public function testCoreSeederResetsExistingBootstrapAccountsToPassword(): void
    {
        $userModel = new UserModel();
        foreach (['superadmin', 'admin.laz', 'keuangan'] as $username) {
            $user = $userModel->where('username', $username)->first();
            $this->assertNotNull($user);
            $userModel->update((int) $user['id'], [
                'password_hash'         => password_hash('SandiAcakLama#99', PASSWORD_DEFAULT),
                'must_change_password'  => 1,
                'status'                => 'SUSPENDED',
                'failed_login_attempts' => 5,
                'locked_until'          => gmdate('Y-m-d H:i:s', time() + 600),
            ]);
        }

        $this->seed(CoreSeeder::class);

        foreach (['superadmin', 'admin.laz', 'keuangan'] as $username) {
            $refreshed = $userModel->where('username', $username)->first();
            $this->assertNotNull($refreshed);
            $this->assertSame('ACTIVE', $refreshed['status']);
            $this->assertSame(0, (int) $refreshed['must_change_password']);
            $this->assertSame(0, (int) $refreshed['failed_login_attempts']);
            $this->assertNull($refreshed['locked_until']);
            $this->assertTrue(password_verify('password', (string) $refreshed['password_hash']));
        }
    }

    public function testProgramPagesShowMatchingServicesAndAcceptPercentInput(): void
    {
        $this->assertSame(0, FinancialCalculator::parsePercentToBps('0'));
        $this->assertSame(1250, FinancialCalculator::parsePercentToBps('12,5'));
        $this->assertSame(1250, FinancialCalculator::parsePercentToBps('12.5'));
        $this->assertSame(1225, FinancialCalculator::parsePercentToBps('12,25'));
        $this->assertSame(2000, FinancialCalculator::parsePercentToBps('20'));
        $this->assertSame(10000, FinancialCalculator::parsePercentToBps('100%'));
        $this->assertNull(FinancialCalculator::parsePercentToBps('100,01'));
        $this->assertNull(FinancialCalculator::parsePercentToBps('-1'));
        $this->assertNull(FinancialCalculator::parsePercentToBps('12,345'));
        $this->assertNull(FinancialCalculator::parsePercentToBps(''));
        $this->assertSame('12,5', FinancialCalculator::formatBpsInput(1250));
        $this->assertSame('20', FinancialCalculator::formatBpsInput(2000));

        $super = (new UserModel())->where('username', 'superadmin')->first();
        $admin = (new UserModel())->where('username', 'admin.laz')->first();
        $sess  = ['user_id' => (int) $super['id'], 'last_activity_ts' => time()];

        $this->withSession($sess)->get('program')->assertRedirectTo('/program/ziswaf');
        $this->withSession($sess)->get('master/periode')->assertRedirectTo('/program/ziswaf');

        $ziswaf = $this->withSession($sess)->get('program/ziswaf');
        $ziswaf->assertStatus(200);
        $ziswaf->assertSee('Program ZISWAF');
        $ziswaf->assertSee('Amaliyah Ramadhan');
        $ziswaf->assertSee('Amaliyah Qurban');
        $ziswaf->assertSee('Zakat Maal');
        $ziswaf->assertDontSee('Zakat Fitrah');
        $ziswaf->assertDontSee('Qurban Melalui LAZ');

        $ramadan = $this->withSession($sess)->get('program/ramadhan');
        $ramadan->assertStatus(200);
        $ramadan->assertSee('Program Amaliyah Ramadhan');
        $ramadan->assertSee('Zakat Fitrah');
        $ramadan->assertSee('Zakat Maal');
        $ramadan->assertDontSee('Qurban Melalui LAZ');

        $qurban = $this->withSession($sess)->get('program/qurban');
        $qurban->assertStatus(200);
        $qurban->assertSee('Program Amaliyah Qurban');
        $qurban->assertSee('Qurban Melalui LAZ');
        $qurban->assertSee('Qurban Melalui Mitra (Pengembalian)');
        $qurban->assertDontSee('Zakat Fitrah');
        $qurban->assertDontSee('Zakat Maal');

        $qurbanPeriod = (new PeriodModel())->where('code', 'QURBAN-1447H')->first();
        $this->withSession($sess)
            ->get('master/periode/' . (int) $qurbanPeriod['id'] . '/akad')
            ->assertRedirectTo('/program/qurban?period=' . (int) $qurbanPeriod['id']);

        // Reject invalid percent input.
        $this->withSession($sess)->post('master/periode/' . (int) $qurbanPeriod['id'] . '/akad', [
            csrf_token()          => csrf_hash(),
            'akad_code'           => 'QURBAN_TEST',
            'akad_name'           => 'Qurban Gagal',
            'default_laz_percent' => '150',
            'effective_from'      => '2026-03-01',
        ])->assertRedirect();
        $this->assertNull((new AkadRuleModel())->where('akad_code', 'QURBAN_TEST')->first());

        // Create and edit a service/akad using Indonesian decimal percentage.
        $this->withSession($sess)->post('master/periode/' . (int) $qurbanPeriod['id'] . '/akad', [
            csrf_token()              => csrf_hash(),
            'akad_code'               => 'QURBAN_KOLEKTIF',
            'akad_name'               => 'Qurban Kolektif',
            'default_laz_percent'     => '15,25',
            'effective_from'          => '2026-03-01',
            'requires_return_account' => '1',
        ])->assertRedirectTo('/program/qurban?period=' . (int) $qurbanPeriod['id']);

        $created = (new AkadRuleModel())->where('akad_code', 'QURBAN_KOLEKTIF')->first();
        $this->assertNotNull($created);
        $this->assertSame(1525, (int) $created['default_laz_bps']);
        $this->assertSame('DRAFT', $created['status']);

        $this->withSession($sess)->post('master/akad/' . (int) $created['id'] . '/update', [
            csrf_token()              => csrf_hash(),
            'akad_name'               => 'Qurban Kolektif Updated',
            'default_laz_percent'     => '12,5',
            'effective_from'          => '2026-03-05',
            'allow_admin_override'    => '1',
        ])->assertRedirectTo('/program/qurban?period=' . (int) $qurbanPeriod['id']);

        $updated = (new AkadRuleModel())->find((int) $created['id']);
        $this->assertSame('Qurban Kolektif Updated', $updated['akad_name']);
        $this->assertSame(1250, (int) $updated['default_laz_bps']);
        $this->assertSame(0, (int) $updated['requires_return_account']);

        // Update period & service metadata.
        $this->withSession($sess)->post('master/periode/' . (int) $qurbanPeriod['id'] . '/update', [
            csrf_token()     => csrf_hash(),
            'name'           => 'Amaliyah Qurban 1447 H Revisi',
            'hijri_label'    => '1447 H',
            'gregorian_year' => '2026',
            'starts_at'      => '2026-03-01',
            'ends_at'        => '2026-08-01',
            'status'         => 'OPEN',
        ])->assertRedirectTo('/program/qurban?period=' . (int) $qurbanPeriod['id']);
        $this->assertSame('Amaliyah Qurban 1447 H Revisi', (new PeriodModel())->find((int) $qurbanPeriod['id'])['name']);

        $qurbanSrv = (new ServiceModel())->where('code', 'QURBAN')->first();
        $this->withSession($sess)->post('master/layanan/' . (int) $qurbanSrv['id'] . '/update', [
            csrf_token()  => csrf_hash(),
            'name'        => 'Amaliyah Qurban Updated',
            'description' => 'Deskripsi program qurban.',
            'sort_order'  => '25',
        ])->assertRedirectTo('/master/layanan');
        $this->assertSame('Amaliyah Qurban Updated', (new ServiceModel())->find((int) $qurbanSrv['id'])['name']);

        // Admin LAZ can view program pages by default, but cannot mutate unless enabled by Superadmin.
        $adminSess = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];
        $this->withSession($adminSess)->get('program/ziswaf')->assertStatus(200);
        $this->withSession($adminSess)->post('master/akad/' . (int) $created['id'] . '/update', [
            csrf_token()          => csrf_hash(),
            'akad_name'           => 'Bypass',
            'default_laz_percent' => '10',
            'effective_from'      => '2026-03-01',
        ])->assertStatus(403);
        $this->withSession($adminSess)->post('master/layanan/' . (int) $qurbanSrv['id'] . '/update', [
            csrf_token() => csrf_hash(),
            'name'       => 'Bypass',
        ])->assertStatus(403);
    }

    public function testAdminPageNeverExposesPasswordHashOrPlaintext(): void
    {
        $super = (new UserModel())->where('email', 'superadmin@lazwaf-alazhar.local')->first();
        $res   = $this->withSession(['user_id' => (int) $super['id'], 'last_activity_ts' => time()])
            ->get('akses/pengguna');

        $res->assertStatus(200);
        $res->assertDontSee('password_hash');
        $res->assertDontSee('AdminMpz#2026!');
    }
}
