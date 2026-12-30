<?php

namespace Tests\Feature;

use App\Database\Seeds\CoreSeeder;
use App\Database\Seeds\InternalSchoolSeeder;
use App\Models\InternalSchoolModel;
use App\Models\MpzCategoryModel;
use App\Models\MpzUnitModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class InternalSchoolTest extends CIUnitTestCase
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
        $this->assertNotNull($user);

        return ['user_id' => (int) $user['id'], 'last_activity_ts' => time()];
    }

    public function testSeededDirectoryHas235SchoolsAndSeederIsIdempotent(): void
    {
        $model = new InternalSchoolModel();
        $this->assertSame(235, $model->countAllResults());
        $this->assertSame(61, $model->where('source_group', 'YPI Al Azhar')->countAllResults());
        $this->assertSame(171, $model->where('source_group', 'Indikasi mitra')->countAllResults());
        $this->assertSame(3, $model->where('source_group', 'Perlu konfirmasi')->countAllResults());
        $this->assertSame(235, $model->where('mpz_unit_id', null)->countAllResults());

        // Re-seeding must not duplicate rows.
        $this->seed(InternalSchoolSeeder::class);
        $this->assertSame(235, $model->countAllResults());
    }

    public function testRbacAndSidebarVisibilityForInternalSchools(): void
    {
        $superSess = $this->sessionFor('superadmin');
        $adminSess = $this->sessionFor('admin.laz');
        $koordSess = $this->sessionFor('koordinator');

        $superPage = $this->withSession($superSess)->get('sekolah-al-azhar');
        $superPage->assertStatus(200);
        $superPage->assertSee('Sekolah Al Azhar', '#appSidebar');
        $superPage->assertSee('235');

        $adminPage = $this->withSession($adminSess)->get('sekolah-al-azhar');
        $adminPage->assertStatus(200);
        $adminPage->assertSee('Jadikan Mitra');

        // Koordinator Regional cannot open directory or partner schools.
        $this->withSession($koordSess)->get('sekolah-al-azhar')->assertStatus(403);
        $this->withSession($koordSess)->get('beranda')->assertDontSee('Sekolah Al Azhar', '#appSidebar');
        $this->withSession($koordSess)->post('sekolah-al-azhar/1/jadikan-mitra', [
            csrf_token()       => csrf_hash(),
            'affiliation_type' => 'INTERNAL',
            'internal_type'    => 'MITRA',
        ])->assertStatus(403);

        // Admin LAZ with sekolah menu set to 'none' is blocked.
        $adminUser = (new UserModel())->where('username', 'admin.laz')->first();
        (new UserModel())->update((int) $adminUser['id'], [
            'custom_permissions_json' => json_encode(['dashboard.view', 'mpz.read']),
        ]);
        $this->withSession($adminSess)->get('sekolah-al-azhar')->assertStatus(403);

        // Radio pill hover contrast classes exist in users view.
        $adminTab = $this->withSession($superSess)->get('akses/pengguna?tab=admin');
        $adminTab->assertStatus(200);
        $adminTab->assertSee('peer-checked:hover:bg-slate-800');
        $adminTab->assertSee('peer-checked:hover:bg-sky-800');
        $adminTab->assertSee('peer-checked:hover:bg-royal-blue-hover');
    }

    public function testFiltersSinglePartneringReferralEmailSafetyAndIdempotency(): void
    {
        $adminSess = $this->sessionFor('admin.laz');

        $filtered = $this->withSession($adminSess)->get('sekolah-al-azhar?source_group=YPI+Al+Azhar&level=SD&q=Surabaya');
        $filtered->assertStatus(200);
        $filtered->assertSee('SD Islam Al Azhar 11 Surabaya');
        $filtered->assertDontSee('TK Islam Al Azhar 1 Kebayoran Baru');

        $schoolModel = new InternalSchoolModel();
        $sd11        = $schoolModel->where('name', 'SD Islam Al Azhar 11 Surabaya')->first();
        $this->assertNotNull($sd11);

        $this->withSession($adminSess)->post('sekolah-al-azhar/' . $sd11['id'] . '/jadikan-mitra', [
            csrf_token()       => csrf_hash(),
            'affiliation_type' => 'INTERNAL',
            'internal_type'    => 'MITRA',
        ])->assertRedirectTo('/sekolah-al-azhar');

        $linked = $schoolModel->find((int) $sd11['id']);
        $this->assertNotNull($linked['mpz_unit_id']);

        $unit = (new MpzUnitModel())->find((int) $linked['mpz_unit_id']);
        $this->assertNotNull($unit);
        $this->assertSame('SD Islam Al Azhar 11 Surabaya', $unit['name']);
        $this->assertSame('YPI Al Azhar', $unit['foundation_name']);
        $this->assertSame('INTERNAL', $unit['affiliation_type']);
        $this->assertSame('MITRA', $unit['internal_type']);
        $this->assertSame('0315982608', $unit['phone']);
        $this->assertSame('admin@sdialazhar11.sch.id', $unit['email']);

        // Repeating partner call must NOT create a second MPZ unit.
        $countBefore = (new MpzUnitModel())->countAllResults();
        $this->withSession($adminSess)->post('sekolah-al-azhar/' . $sd11['id'] . '/jadikan-mitra', [
            csrf_token()       => csrf_hash(),
            'affiliation_type' => 'INTERNAL',
            'internal_type'    => 'MITRA',
        ])->assertRedirectTo('/sekolah-al-azhar');
        $this->assertSame($countBefore, (new MpzUnitModel())->countAllResults());

        // Referral email must NOT be copied to mpz_units.email.
        $referralSchool = $schoolModel->where('email_type', 'Rujukan')->first();
        $this->assertNotNull($referralSchool);
        $this->withSession($adminSess)->post('sekolah-al-azhar/' . $referralSchool['id'] . '/jadikan-mitra', [
            csrf_token()       => csrf_hash(),
            'affiliation_type' => 'EXTERNAL',
        ])->assertRedirectTo('/sekolah-al-azhar');
        $refLinked = $schoolModel->find((int) $referralSchool['id']);
        $refUnit   = (new MpzUnitModel())->find((int) $refLinked['mpz_unit_id']);
        $this->assertNull($refUnit['email']);

        // Unlinking preserves the MPZ unit.
        $this->withSession($adminSess)->post('sekolah-al-azhar/' . $sd11['id'] . '/lepas-tautan', [
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('/sekolah-al-azhar');
        $this->assertNull($schoolModel->find((int) $sd11['id'])['mpz_unit_id']);
        $this->assertNotNull((new MpzUnitModel())->find((int) $unit['id']));
    }

    public function testDuplicateLinkAndBulkPartnering(): void
    {
        $adminSess   = $this->sessionFor('admin.laz');
        $schoolModel = new InternalSchoolModel();
        $sdiaCat     = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();

        $sd1 = $schoolModel->where('name', 'SD Islam Al Azhar 1 Kebayoran Baru')->first();
        $sd2 = $schoolModel->where('name', 'SD Islam Al Azhar 2 Pasar Minggu')->first();
        $this->assertNotNull($sd1);
        $this->assertNotNull($sd2);

        // Pre-existing unit matching SD 1 name -> link mode avoids duplicate.
        $existingId = (int) (new MpzUnitModel())->insert([
            'code'               => 'EXISTING-SD1',
            'name'               => 'SD Islam Al Azhar 1 Kebayoran Baru',
            'category_id'        => (int) $sdiaCat['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'CABANG',
            'partnership_status' => 'ACTIVE',
        ], true);

        $page = $this->withSession($adminSess)->get('sekolah-al-azhar?q=Kebayoran+Baru&level=SD');
        $page->assertStatus(200);
        $page->assertSee('Ada MPZ mirip');

        $this->withSession($adminSess)->post('sekolah-al-azhar/' . $sd1['id'] . '/jadikan-mitra', [
            csrf_token()   => csrf_hash(),
            'partner_mode' => 'link',
            'link_unit_id' => $existingId,
        ])->assertRedirectTo('/sekolah-al-azhar');

        $this->assertSame($existingId, (int) $schoolModel->find((int) $sd1['id'])['mpz_unit_id']);
        $this->assertSame(1, (new MpzUnitModel())->where('name', 'SD Islam Al Azhar 1 Kebayoran Baru')->countAllResults());

        // Bulk partner SD 1 (already partnered -> skipped) and SD 2 (created).
        $this->withSession($adminSess)->post('sekolah-al-azhar/jadikan-mitra-massal', [
            csrf_token()       => csrf_hash(),
            'school_ids'       => [(int) $sd1['id'], (int) $sd2['id']],
            'affiliation_type' => 'INTERNAL',
            'internal_type'    => 'MITRA',
        ])->assertRedirectTo('/sekolah-al-azhar');

        $this->assertNotNull($schoolModel->find((int) $sd2['id'])['mpz_unit_id']);
        $this->assertSame(1, (new MpzUnitModel())->where('name', 'SD Islam Al Azhar 2 Pasar Minggu')->countAllResults());
        $this->assertSame(2, (new MpzUnitModel())->countAllResults());

        // Verify seeder preserves existing mpz_unit_id links.
        $this->seed(InternalSchoolSeeder::class);
        $this->assertSame($existingId, (int) $schoolModel->find((int) $sd1['id'])['mpz_unit_id']);
    }
}
