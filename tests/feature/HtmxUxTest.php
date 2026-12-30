<?php

namespace Tests\Feature;

use App\Database\Seeds\CoreSeeder;
use App\Models\MpzCategoryModel;
use App\Models\MpzUnitModel;
use App\Models\RoleModel;
use App\Models\ServiceModel;
use App\Models\UserModel;
use App\Models\UserRoleAssignmentModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class HtmxUxTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $seed        = CoreSeeder::class;
    protected $namespace   = 'App';

    public function testHtmxUnauthenticatedRequestReceivesHxRedirect(): void
    {
        $res = $this->withHeaders(['HX-Request' => 'true'])
            ->get('mpz');

        $res->assertStatus(200);
        $this->assertNotEmpty($res->response()->getHeaderLine('HX-Redirect'));
        $this->assertStringContainsString('/login', $res->response()->getHeaderLine('HX-Redirect'));
    }

    public function testHtmxCsrfHeaderIsEmittedAndRevokedUserRedirects(): void
    {
        $admin = (new UserModel())->where('email', 'admin.laz@lazwaf-alazhar.local')->first();

        $res = $this->withSession(['user_id' => (int) $admin['id'], 'last_activity_ts' => time()])
            ->withHeaders(['HX-Request' => 'true'])
            ->get('beranda');

        $res->assertStatus(200);
        $this->assertNotEmpty($res->response()->getHeaderLine('X-CSRF-TOKEN'));
        $body = (string) $res->response()->getBody();
        $this->assertStringContainsString('id="app-main"', $body);
        $this->assertStringContainsString('htmx.min.js', $body);

        (new UserModel())->update($admin['id'], ['status' => 'REVOKED']);
        $revoked = $this->withSession(['user_id' => (int) $admin['id'], 'last_activity_ts' => time()])
            ->withHeaders(['HX-Request' => 'true'])
            ->get('mpz');

        $revoked->assertStatus(200);
        $this->assertStringContainsString('/login', $revoked->response()->getHeaderLine('HX-Redirect'));
    }

    public function testHtmxLiveFilterReturnsMpzResultsFragment(): void
    {
        $admin = (new UserModel())->where('email', 'admin.laz@lazwaf-alazhar.local')->first();
        $cat   = (new MpzCategoryModel())->where('code', 'YAYASAN')->first();

        (new MpzUnitModel())->insert([
            'code'               => 'YYS-HTMX-01',
            'name'               => 'Yayasan Pencarian HTMX',
            'category_id'        => $cat['id'],
            'leader_title'       => 'Ketua Yayasan',
            'partnership_status' => 'ACTIVE',
            'created_by'         => $admin['id'],
        ]);

        $res = $this->withSession(['user_id' => (int) $admin['id'], 'last_activity_ts' => time()])
            ->withHeaders(['HX-Request' => 'true'])
            ->get('mpz?q=HTMX');

        $res->assertStatus(200);
        $body = (string) $res->response()->getBody();
        $this->assertStringContainsString('id="mpz-results"', $body);
        $this->assertStringContainsString('Yayasan Pencarian HTMX', $body);
        $res->assertSee('1 MPZ ditemukan', '#mpz-result-summary');
    }

    public function testDatabaseMpzNameFilterHonorsUnitScope(): void
    {
        $category = (new MpzCategoryModel())->where('code', 'YAYASAN')->first();
        $units    = new MpzUnitModel();
        $common   = [
            'category_id'        => $category['id'],
            'leader_title'       => 'Ketua Yayasan',
            'partnership_status' => 'ACTIVE',
        ];
        $allowedId = $units->insert(['code' => 'MPZ-SCOPE-A', 'name' => 'Unit Dalam Cakupan'] + $common, true);
        $otherId   = $units->insert(['code' => 'MPZ-SCOPE-B', 'name' => 'Unit Di Luar Cakupan'] + $common, true);
        $userId    = (new UserModel())->insert([
            'email'         => 'pic-scope@example.test',
            'full_name'     => 'PIC Scope MPZ',
            'password_hash' => password_hash('SandiUjiScope', PASSWORD_DEFAULT),
            'status'        => 'ACTIVE',
        ], true);
        $role = (new RoleModel())->where('code', 'mpz')->first();
        (new UserRoleAssignmentModel())->insert([
            'user_id'         => $userId,
            'role_id'         => $role['id'],
            'scope_type'      => 'UNIT',
            'scope_unit_id'   => $allowedId,
            'valid_from'      => date('Y-m-d'),
            'assigned_reason' => 'Uji batas unit',
        ]);

        $session = ['user_id' => (int) $userId, 'last_activity_ts' => time()];
        $list    = $this->withSession($session)->get('mpz');
        $list->assertSee('Unit Dalam Cakupan', '#mpz-results');
        $list->assertDontSee('Unit Di Luar Cakupan');

        $blocked = $this->withSession($session)->get('mpz?unit_id=' . $otherId);
        $blocked->assertSee('Tidak ada MPZ yang cocok');
        $blocked->assertDontSee('Unit Di Luar Cakupan');
    }

    public function testHtmxConsecutivePostsWorkWithRotatedCsrfHeader(): void
    {
        $super = (new UserModel())->where('username', 'superadmin')->first();

        $first = $this->withSession(['user_id' => (int) $super['id'], 'last_activity_ts' => time()])
            ->withHeaders(['HX-Request' => 'true'])
            ->post('master/akad', [
                csrf_token()          => csrf_hash(),
                'code'                => 'AKAD_HTMX_A',
                'name'                => 'Akad Uji A',
                'group_code'          => 'INFAK',
                'service_code'        => 'ZISWAF',
                'default_laz_percent' => '10',
                'sort_order'          => 91,
            ]);

        $first->assertRedirect();
        $rotatedToken = $first->response()->getHeaderLine('X-CSRF-TOKEN');
        $this->assertNotEmpty($rotatedToken);

        $second = $this->withSession(['user_id' => (int) $super['id'], 'last_activity_ts' => time()])
            ->withHeaders(['HX-Request' => 'true', 'X-CSRF-TOKEN' => $rotatedToken])
            ->post('master/akad', [
                'code'                => 'AKAD_HTMX_B',
                'name'                => 'Akad Uji B',
                'group_code'          => 'INFAK',
                'service_code'        => 'ZISWAF',
                'default_laz_percent' => '15',
                'sort_order'          => 92,
            ]);

        $second->assertRedirect();
        $db = \Config\Database::connect();
        $this->assertNotNull($db->table('akad_items')->where('code', 'AKAD_HTMX_A')->get()->getRowArray());
        $this->assertNotNull($db->table('akad_items')->where('code', 'AKAD_HTMX_B')->get()->getRowArray());
    }
}
