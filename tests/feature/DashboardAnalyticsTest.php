<?php

namespace Tests\Feature;

use App\Database\Seeds\CoreSeeder;
use App\Libraries\AuditService;
use App\Libraries\DepositService;
use App\Libraries\PermissionCatalog;
use App\Libraries\RefundService;
use App\Models\MpzCategoryModel;
use App\Models\MpzUnitModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class DashboardAnalyticsTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $seed      = CoreSeeder::class;
    protected $namespace = 'App';

    private function mockProof(): UploadedFile
    {
        $file = $this->createMock(UploadedFile::class);
        $file->method('getMimeType')->willReturn('application/pdf');
        $file->expects($this->once())->method('move')->willReturn(true);

        return $file;
    }

    public function testDashboardOverviewReflectsRealAnalyticsAndScopesByRole(): void
    {
        $admin     = (new UserModel())->where('username', 'admin.laz')->first();
        $adminSess = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];

        $sekolah = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();
        $yayasan = (new MpzCategoryModel())->where('code', 'YAYASAN')->first();
        $uModel  = new MpzUnitModel();

        $unitA = (int) $uModel->insert([
            'code' => 'DSH-A', 'name' => 'SDIA Alpha', 'category_id' => (int) $sekolah['id'],
            'affiliation_type' => 'INTERNAL', 'internal_type' => 'CABANG', 'partnership_status' => 'ACTIVE',
        ], true);
        $unitB = (int) $uModel->insert([
            'code' => 'DSH-B', 'name' => 'Yayasan Beta', 'category_id' => (int) $yayasan['id'],
            'affiliation_type' => 'EXTERNAL', 'partnership_status' => 'ACTIVE',
        ], true);

        $this->db->table('qurban_catalog')->insert([
            'animal' => 'KAMBING', 'zone' => 'Nasional', 'variant' => 'Standard',
            'unit_label' => 'Ekor', 'price_rp' => 3000000, 'is_active' => 1,
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
            'created_by' => (int) $admin['id'],
        ]);
        $catId = (int) $this->db->insertID();

        $this->db->table('mpz_bank_accounts')->insert([
            'unit_id' => $unitA, 'bank_name' => 'BSI', 'account_number_enc' => 'enc',
            'account_number_last4' => '1111', 'account_holder' => 'SDIA Alpha',
            'verification_status' => 'VERIFIED', 'is_active' => 1,
        ]);
        $bankA = (int) $this->db->insertID();

        $depSvc = new DepositService(new AuditService(), ['id' => (int) $admin['id']]);
        $refSvc = new RefundService(new AuditService(), ['id' => (int) $admin['id']]);

        // Unit A: ZISWAF 1.000.000 ZAKAT_MAAL (12,5% => L=125.000, K=875.000) -> REFUNDED.
        $depA1 = $depSvc->save([
            'unit_id' => (string) $unitA, 'service' => 'ZISWAF', 'deposit_date' => '2026-05-10',
            'submission_key' => bin2hex(random_bytes(16)),
            'items' => [['code' => 'ZAKAT_MAAL', 'amount' => '1000000']],
        ], null, $this->mockProof());
        $depSvc->decide($this->db->table('deposits')->where('id', $depA1)->get()->getRowArray(), ['status' => 'APPROVED', 'revision' => '1'], []);
        $refSvc->processBatch($unitA, [$depA1], [], $bankA, '2026-05-11', '', $this->mockProof());

        // Unit A: Qurban LAZ 2 Kambing (6.000.000, 100% LAZ => NO_REFUND).
        $depA2 = $depSvc->save([
            'unit_id' => (string) $unitA, 'service' => 'QURBAN', 'channel' => 'LAZ', 'deposit_date' => '2026-05-12',
            'submission_key' => bin2hex(random_bytes(16)),
            'items' => [['catalog_id' => (string) $catId, 'qty' => '2']],
        ], null, $this->mockProof());
        $depSvc->decide(
            $this->db->table('deposits')->where('id', $depA2)->get()->getRowArray(),
            ['status' => 'APPROVED', 'revision' => '1'],
            $this->db->table('deposit_lines')->where('deposit_id', $depA2)->get()->getResultArray()
        );

        // Unit B: ZISWAF 500.000 INFAQ (default 20% => L=100.000, K=400.000) -> PENDING_REFUND.
        $depB1 = $depSvc->save([
            'unit_id' => (string) $unitB, 'service' => 'ZISWAF', 'deposit_date' => '2026-05-13',
            'submission_key' => bin2hex(random_bytes(16)),
            'items' => [['code' => 'INFAQ', 'amount' => '500000']],
        ], null, $this->mockProof());
        $depSvc->decide($this->db->table('deposits')->where('id', $depB1)->get()->getRowArray(), ['status' => 'APPROVED', 'revision' => '1'], []);

        // Unit B: SUBMITTED deposit (must NOT be counted in total penghimpunan!).
        $depSvc->save([
            'unit_id' => (string) $unitB, 'service' => 'ZISWAF', 'deposit_date' => '2026-05-14',
            'submission_key' => bin2hex(random_bytes(16)),
            'items' => [['code' => 'INFAQ', 'amount' => '9999000']],
        ], null, $this->mockProof());

        // Admin sees combined totals: H = 7.500.000, L = 6.225.000, K = 1.275.000 (Sudah 875.000, Belum 400.000), 2 Kambing.
        $dash = $this->withSession($adminSess)->get('beranda?year=2026');
        $dash->assertOK();
        $dash->assertSee('Dashboard Overview');
        $dash->assertSee('Rp 7.500.000');
        $dash->assertSee('Rp 6.225.000');
        $dash->assertSee('Rp 1.275.000');
        $dash->assertSee('Rp 875.000');
        $dash->assertSee('Rp 400.000');
        $dash->assertSee('2 Ekor');
        $dash->assertSee('2 MPZ');
        $dash->assertSee('SDIA Alpha');
        $dash->assertSee('Yayasan Beta');
        $dash->assertSee('Top 3 Penghimpunan');
        $dash->assertSee('dash-trend-chart');
        $dash->assertSee('dash-service-donut');
        $dash->assertSee('dash-top-units-chart');
        $dash->assertSee('dash-category-chart');
        $dash->assertSee('Komposisi Layanan');
        $dash->assertSee('Sebaran Penghimpunan per Kategori');
        $dash->assertSee('1 setoran menunggu verifikasi');
        $dash->assertSee('data-nav-badge="mpz"');
        $dash->assertSee('1 unit MPZ belum mengisi nomor rekening');
        $dash->assertSee('data-nav-badge="review"');
        $dash->assertSee('1 setoran perlu diverifikasi');
        $dash->assertSee('Belum Isi Rekening');
        $dash->assertDontSee('Rp 9.999.000');

        // Filter service=ZISWAF narrows H to 1.500.000 and Qurban Kambing to 0.
        $filtered = $this->withSession($adminSess)->get('beranda?year=2026&service=ZISWAF');
        $filtered->assertOK();
        $filtered->assertSee('Rp 1.500.000');
        $filtered->assertSee('0 Ekor');

        // Mitra MPZ (Unit A only) sees tailored dashboard with Rincian per Jenis Akad and NO Unit B data!
        $picId = (int) (new UserModel())->insert([
            'email' => 'pic.dash@example.test', 'username' => 'pic.dash', 'full_name' => 'PIC Dash Alpha',
            'password_hash' => password_hash('password', PASSWORD_DEFAULT), 'status' => 'ACTIVE',
        ], true);
        $mpzRole = (new RoleModel())->where('code', PermissionCatalog::ROLE_MPZ)->first();
        $this->db->table('user_role_assignments')->insert([
            'user_id' => $picId, 'role_id' => (int) $mpzRole['id'],
            'scope_type' => 'UNIT', 'scope_unit_id' => $unitA, 'valid_from' => date('Y-m-d'),
        ]);
        $picDash = $this->withSession(['user_id' => $picId, 'last_activity_ts' => time()])->get('beranda?year=2026');
        $picDash->assertOK();
        $picDash->assertSee('Beranda Mitra MPZ');
        $picDash->assertSee('Rp 7.000.000');
        $picDash->assertSee('Rincian per Jenis Akad');
        $picDash->assertDontSee('data-nav-badge="mpz"');
        $picDash->assertDontSee('data-nav-badge="review"');
        $picDash->assertDontSee('Top 3 Penghimpunan');
        $picDash->assertDontSee('Yayasan Beta');

        // Mitra MPZ (Unit B without bank account) sees "!" badge and amber reminder banner.
        $picBId = (int) (new UserModel())->insert([
            'email' => 'pic.b@example.test', 'username' => 'pic.b', 'full_name' => 'PIC Beta',
            'password_hash' => password_hash('password', PASSWORD_DEFAULT), 'status' => 'ACTIVE',
        ], true);
        $this->db->table('user_role_assignments')->insert([
            'user_id' => $picBId, 'role_id' => (int) $mpzRole['id'],
            'scope_type' => 'UNIT', 'scope_unit_id' => $unitB, 'valid_from' => date('Y-m-d'),
        ]);
        $picBDash = $this->withSession(['user_id' => $picBId, 'last_activity_ts' => time()])->get('beranda');
        $picBDash->assertOK();
        $picBDash->assertSee('data-nav-badge="mpz"');
        $picBDash->assertSee('Nomor rekening pengembalian belum diisi');
        $picBDash->assertSee('Isi Rekening');
        $picBDash->assertDontSee('data-nav-badge="review"');

        $picBShow = $this->withSession(['user_id' => $picBId, 'last_activity_ts' => time()])->get("mpz/$unitB");
        $picBShow->assertOK();
        $picBShow->assertSee('Nomor rekening belum diisi.');
    }

    public function testMpzActivitySegmentsClassifyLoyalMomentumAndProspek(): void
    {
        $admin     = (new UserModel())->where('username', 'admin.laz')->first();
        $adminSess = ['user_id' => (int) $admin['id'], 'last_activity_ts' => time()];
        $cat       = (new MpzCategoryModel())->first();
        $uModel    = new MpzUnitModel();

        $uLoyal    = (int) $uModel->insert(['code' => 'SEG-L', 'name' => 'MPZ Loyal Uji', 'category_id' => (int) $cat['id'], 'affiliation_type' => 'EXTERNAL', 'partnership_status' => 'ACTIVE'], true);
        $uMomentum = (int) $uModel->insert(['code' => 'SEG-M', 'name' => 'MPZ Momentum Uji', 'category_id' => (int) $cat['id'], 'affiliation_type' => 'INTERNAL', 'partnership_status' => 'ACTIVE'], true);
        $uModel->insert(['code' => 'SEG-P', 'name' => 'MPZ Prospek Uji', 'category_id' => (int) $cat['id'], 'affiliation_type' => 'INTERNAL', 'partnership_status' => 'ACTIVE'], true);

        $depSvc = new DepositService(new AuditService(), ['id' => (int) $admin['id']]);

        $dL = $depSvc->save([
            'unit_id' => (string) $uLoyal, 'service' => 'ZISWAF', 'deposit_date' => '2026-04-01',
            'submission_key' => bin2hex(random_bytes(16)), 'items' => [['code' => 'INFAQ', 'amount' => '100000']],
        ], null, $this->mockProof());
        $depSvc->decide($this->db->table('deposits')->where('id', $dL)->get()->getRowArray(), ['status' => 'APPROVED', 'revision' => '1'], []);

        $dM = $depSvc->save([
            'unit_id' => (string) $uMomentum, 'service' => 'RAMADAN', 'deposit_date' => '2026-03-15',
            'submission_key' => bin2hex(random_bytes(16)), 'items' => [['code' => 'ZAKAT_FITRAH', 'amount' => '45000']],
        ], null, $this->mockProof());
        $depSvc->decide($this->db->table('deposits')->where('id', $dM)->get()->getRowArray(), ['status' => 'APPROVED', 'revision' => '1'], []);

        $dash = $this->withSession($adminSess)->get('beranda?year=2026');
        $dash->assertOK();
        $dash->assertSee('Kategori Keaktifan MPZ');
        $dash->assertSee('dash-segment-bar');
        $dash->assertSee('dash-segment-donut');
        $dash->assertSee('3 unit');
        $dash->assertSee('Loyal');
        $dash->assertSee('Momentum');
        $dash->assertSee('Prospek');
        $dash->assertSee('33,3%');

        // Mitra MPZ never sees the cross-MPZ segmentation card.
        $mpzRole = (new RoleModel())->where('code', PermissionCatalog::ROLE_MPZ)->first();
        $picId   = (int) (new UserModel())->insert([
            'email' => 'pic.seg@example.test', 'username' => 'pic.seg', 'full_name' => 'PIC Seg',
            'password_hash' => password_hash('password', PASSWORD_DEFAULT), 'status' => 'ACTIVE',
        ], true);
        $this->db->table('user_role_assignments')->insert([
            'user_id' => $picId, 'role_id' => (int) $mpzRole['id'],
            'scope_type' => 'UNIT', 'scope_unit_id' => $uLoyal, 'valid_from' => date('Y-m-d'),
        ]);
        $picDash = $this->withSession(['user_id' => $picId, 'last_activity_ts' => time()])->get('beranda?year=2026');
        $picDash->assertOK();
        $picDash->assertDontSee('Kategori Keaktifan MPZ');
    }
}
