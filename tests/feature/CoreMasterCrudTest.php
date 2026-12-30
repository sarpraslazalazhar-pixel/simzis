<?php

use App\Database\Seeds\CoreSeeder;
use App\Libraries\CollectionPolicy;
use App\Libraries\PermissionCatalog;
use App\Models\AkadItemModel;
use App\Models\CampaignModel;
use App\Models\ChannelModel;
use App\Models\InternalSchoolModel;
use App\Models\MpzCategoryModel;
use App\Models\MpzUnitModel;
use App\Models\RegionModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use App\Models\UserRoleAssignmentModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class CoreMasterCrudTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $seed      = CoreSeeder::class;
    protected $namespace = 'App';

    private function adminSession(string $username = 'superadmin'): array
    {
        $user = (new UserModel())->where('username', $username)->first();
        $this->assertNotNull($user);

        return [
            'user_id'          => (int) $user['id'],
            'last_activity_ts' => time(),
        ];
    }

    public function testMasterCrudAndDeleteGuards(): void
    {
        $session = $this->adminSession('superadmin');

        // 1. Regional CRUD
        $this->withSession($session)->post('master/regional', [
            csrf_token()        => csrf_hash(),
            'code'              => 'REG-KALTIM',
            'name'              => 'Kalimantan Timur',
            'province'          => 'Kalimantan Timur',
            'relationship_type' => 'MITRA',
            'accent_color'      => 'teal',
        ])->assertRedirectTo('master/regional');

        $region = (new RegionModel())->where('code', 'REG-KALTIM')->first();
        $this->assertNotNull($region);

        $this->withSession($session)->post('master/regional/' . $region['id'] . '/update', [
            csrf_token()        => csrf_hash(),
            'code'              => 'REG-KALTIM',
            'name'              => 'Regional Kalimantan Timur',
            'province'          => 'Kalimantan Timur',
            'relationship_type' => 'CABANG',
            'accent_color'      => 'blue',
        ])->assertRedirectTo('master/regional');

        $this->assertSame('Regional Kalimantan Timur', (new RegionModel())->find($region['id'])['name']);

        $this->withSession($session)->get('master/regional')
            ->assertOK()
            ->assertSee('Regional Kalimantan Timur');

        // 2. Kanal CRUD
        $this->withSession($session)->post('master/kanal', [
            csrf_token()  => csrf_hash(),
            'code'        => 'EXTERNAL_KAMPUS',
            'name'        => 'Eksternal Kampus',
            'parent_type' => 'EXTERNAL',
            'sort_order'  => 40,
        ])->assertRedirectTo('master/kanal');

        $channel = (new ChannelModel())->where('code', 'EXTERNAL_KAMPUS')->first();
        $this->assertNotNull($channel);
        $this->assertSame('EXTERNAL', $channel['parent_type']);

        // 3. Kategori MPZ simple CRUD (name-only auto-generates code)
        $this->assertSame(4, (new MpzCategoryModel())->countAllResults());
        $this->withSession($session)->post('master/kategori', [
            csrf_token()  => csrf_hash(),
            'name'        => 'Pondok Pesantren',
            'description' => 'Unit pesantren mitra.',
        ])->assertRedirectTo('master/kategori');

        $cat = (new MpzCategoryModel())->where('code', 'PONDOK_PESANTREN')->first();
        $this->assertNotNull($cat);
        $this->assertSame('PENDIDIKAN_AL_AZHAR', $cat['entity_group']);

        $this->withSession($session)->post('master/kategori/' . $cat['id'] . '/update', [
            csrf_token()  => csrf_hash(),
            'name'        => 'Pesantren',
            'description' => 'Diperbarui.',
        ])->assertRedirectTo('master/kategori');
        $this->assertSame('Pesantren', (new MpzCategoryModel())->find($cat['id'])['name']);

        // 4. Data Layanan CRUD + Kelola Akad + delete guard for system services
        $infaqAkad = (new AkadItemModel())->where('code', 'INFAQ')->first();
        $this->assertNotNull($infaqAkad);
        $this->withSession($session)->post('master/layanan', [
            csrf_token()   => csrf_hash(),
            'code'         => 'AMALIYAH_MUHARRAM',
            'name'         => 'Amaliyah Muharram',
            'segment_type' => 'MOMENTUM',
            'sort_order'   => 40,
            'description'  => 'Layanan santunan yatim bulan Muharram.',
            'akad_ids'     => [(int) $infaqAkad['id']],
        ])->assertRedirectTo('master/layanan');

        $svcMuh = $this->db->table('services')->where('code', 'AMALIYAH_MUHARRAM')->get()->getRowArray();
        $this->assertNotNull($svcMuh);
        $this->assertSame('MOMENTUM', $svcMuh['segment_type']);
        $this->assertArrayHasKey('AMALIYAH_MUHARRAM', CollectionPolicy::activeServices());
        $this->assertArrayHasKey('INFAQ', CollectionPolicy::items('AMALIYAH_MUHARRAM'));

        // System service ZISWAF cannot be deleted
        $ziswafSvc = $this->db->table('services')->where('code', 'ZISWAF')->get()->getRowArray();
        $this->assertNotNull($ziswafSvc);
        $this->withSession($session)->post('master/layanan/' . $ziswafSvc['id'] . '/hapus', [
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('master/layanan');
        $this->assertNotNull($this->db->table('services')->where('id', $ziswafSvc['id'])->get()->getRowArray());

        // 5. Data Akad CRUD + dynamic reflection in CollectionPolicy
        $this->withSession($session)->post('master/akad', [
            csrf_token()          => csrf_hash(),
            'code'                => 'KEMANUSIAAN_GAZA',
            'name'                => 'Kemanusiaan Palestina',
            'group_code'          => 'KEMANUSIAAN',
            'service_ids'         => [(int) $ziswafSvc['id'], (int) $svcMuh['id']],
            'default_laz_percent' => '100',
            'sort_order'          => 95,
        ])->assertRedirectTo('master/akad');

        $akad = (new AkadItemModel())->where('code', 'KEMANUSIAAN_GAZA')->first();
        $this->assertNotNull($akad);
        $this->assertSame(10000, (int) $akad['default_laz_bps']);
        $this->assertArrayHasKey('KEMANUSIAAN_GAZA', CollectionPolicy::items('ZISWAF'));
        $this->assertArrayHasKey('KEMANUSIAAN_GAZA', CollectionPolicy::items('AMALIYAH_MUHARRAM'));
        $this->assertSame(10000, CollectionPolicy::defaultBps('KEMANUSIAAN_GAZA'));

        // 6. Campaign CRUD (local manual + single service dropdown)
        $this->withSession($session)->post('master/campaign', [
            csrf_token()   => csrf_hash(),
            'code'         => 'CMP-GAZA-2026',
            'name'         => 'Peduli Palestina 2026',
            'akad_group'   => 'KEMANUSIAAN',
            'akad_item_id' => (int) $akad['id'],
            'service_code' => 'AMALIYAH_MUHARRAM',
            'status'       => 'ACTIVE',
        ])->assertRedirectTo('master/campaign');

        $campaign = (new CampaignModel())->where('code', 'CMP-GAZA-2026')->first();
        $this->assertNotNull($campaign);
        $this->assertSame('AMALIYAH_MUHARRAM', $campaign['service_code']);
        $this->assertSame('LOCAL', $campaign['source']);

        // Delete guard: regional linked to unit cannot be deleted
        $unitId = (int) (new MpzUnitModel())->insert([
            'code'               => 'MPZ-TEST-KALTIM',
            'name'               => 'MPZ Sekolah Kaltim',
            'category_id'        => (int) $cat['id'],
            'channel_id'         => (int) $channel['id'],
            'region_id'          => (int) $region['id'],
            'affiliation_type'   => 'EXTERNAL',
            'partnership_status' => 'ACTIVE',
            'active_from'        => date('Y-m-d'),
        ], true);
        $this->assertGreaterThan(0, $unitId);

        $this->withSession($session)->post('master/regional/' . $region['id'] . '/hapus', [
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('master/regional');
        $this->assertNotNull((new RegionModel())->find($region['id']));

        // Delete guard: channel linked to unit cannot be deleted
        $this->withSession($session)->post('master/kanal/' . $channel['id'] . '/hapus', [
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('master/kanal');
        $this->assertNotNull((new ChannelModel())->find($channel['id']));

        // 6. Sekolah CRUD + region_id assignment
        $this->withSession($session)->post('sekolah-al-azhar', [
            csrf_token()   => csrf_hash(),
            'name'         => 'SD Islam Al Azhar Uji Kaltim',
            'level'        => 'SD',
            'source_group' => 'YPI Al Azhar',
            'province'     => 'Kalimantan Timur',
            'city'         => 'Balikpapan',
            'region_id'    => (int) $region['id'],
        ])->assertRedirectTo('sekolah-al-azhar');

        $school = (new InternalSchoolModel())->where('name', 'SD Islam Al Azhar Uji Kaltim')->first();
        $this->assertNotNull($school);
        $this->assertSame((int) $region['id'], (int) $school['region_id']);
    }

    public function testRegionalCoordinatorScopeAndCustomRules(): void
    {
        $session = $this->adminSession('superadmin');
        $jatim   = (new RegionModel())->where('code', 'REG-JATIM')->first();
        $jateng  = (new RegionModel())->where('code', 'REG-JATENG')->first();
        $cat     = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();
        $this->assertNotNull($jatim);
        $this->assertNotNull($jateng);

        $jatimUnitId = (int) (new MpzUnitModel())->insert([
            'code'               => 'MPZ-JATIM-01',
            'name'               => 'MPZ Sekolah Jatim',
            'category_id'        => (int) $cat['id'],
            'region_id'          => (int) $jatim['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'MITRA',
            'partnership_status' => 'ACTIVE',
            'active_from'        => date('Y-m-d'),
        ], true);

        $jatengUnitId = (int) (new MpzUnitModel())->insert([
            'code'               => 'MPZ-JATENG-01',
            'name'               => 'MPZ Sekolah Jateng',
            'category_id'        => (int) $cat['id'],
            'region_id'          => (int) $jateng['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'MITRA',
            'partnership_status' => 'ACTIVE',
            'active_from'        => date('Y-m-d'),
        ], true);

        // Create Koordinator Regional Jatim via scope_region_ids[]
        $koordRole = (new RoleModel())->where('code', PermissionCatalog::ROLE_KOORDINATOR_REGIONAL)->first();
        $this->withSession($session)->post('akses/pengguna', [
            csrf_token()       => csrf_hash(),
            'user_group'       => 'admin',
            'role_id'          => (int) $koordRole['id'],
            'full_name'        => 'Koord Jatim',
            'email'            => 'koord.jatim@test.local',
            'username'         => 'koord.jatim',
            'password'         => 'Rahasia123!',
            'scope_region_ids' => [(int) $jatim['id']],
        ])->assertRedirectTo('/akses/pengguna?tab=admin');

        $koordUser = (new UserModel())->where('username', 'koord.jatim')->first();
        $this->assertNotNull($koordUser);
        $koordSession = [
            'user_id'          => (int) $koordUser['id'],
            'last_activity_ts' => time(),
        ];

        // Koordinator Jatim sees MPZ Sekolah Jatim, NOT MPZ Sekolah Jateng
        $this->withSession($koordSession)->get('mpz')
            ->assertOK()
            ->assertSee('MPZ Sekolah Jatim')
            ->assertDontSee('MPZ Sekolah Jateng');

        // Direct access to Jateng unit returns 403
        $this->withSession($koordSession)->get('mpz/' . $jatengUnitId)
            ->assertStatus(403);

        // Adding another MPZ to Regional Jawa Timur automatically becomes visible!
        (new MpzUnitModel())->insert([
            'code'               => 'MPZ-JATIM-02',
            'name'               => 'MPZ Surabaya Baru',
            'category_id'        => (int) $cat['id'],
            'region_id'          => (int) $jatim['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'MITRA',
            'partnership_status' => 'ACTIVE',
            'active_from'        => date('Y-m-d'),
        ]);
        $this->withSession($koordSession)->get('mpz')
            ->assertOK()
            ->assertSee('MPZ Surabaya Baru');

        // Koordinator Regional cannot access Data Rules or Master Data CRUD
        $this->withSession($koordSession)->get('akses/rules')->assertStatus(403);
        $this->withSession($koordSession)->get('master/regional')->assertStatus(403);

        // Superadmin can create a custom rule in Data Rules
        $this->withSession($session)->post('akses/rules', [
            csrf_token()  => csrf_hash(),
            'code'        => 'auditor_regional',
            'name'        => 'Auditor Regional',
            'scope_mode'  => 'REGIONAL',
            'description' => 'Auditor read-only per wilayah.',
            'menu_modes'  => [
                'beranda'  => 'read',
                'mpz'      => 'read',
                'riwayat'  => 'read',
                'campaign' => 'read',
            ],
        ])->assertRedirectTo('/akses/rules');

        $customRule = (new RoleModel())->where('code', 'auditor_regional')->first();
        $this->assertNotNull($customRule);
        $this->assertSame('REGIONAL', $customRule['scope_mode']);
        $this->assertSame(0, (int) $customRule['is_system']);

        // Superadmin role cannot be modified/locked out
        $superRole = (new RoleModel())->where('code', PermissionCatalog::ROLE_SUPER_ADMIN)->first();
        $this->withSession($session)->post('akses/rules/' . $superRole['id'] . '/update', [
            csrf_token() => csrf_hash(),
            'name'       => 'Coba Matikan',
            'menu_modes' => [],
        ])->assertRedirectTo('/akses/rules');
        $this->assertSame('Superadmin', (new RoleModel())->find($superRole['id'])['name']);

        // Ensure unused custom rule can be deleted cleanly
        $this->withSession($session)->post('akses/rules/' . $customRule['id'] . '/hapus', [
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('/akses/rules');
        $this->assertNull((new RoleModel())->find($customRule['id']));

        // Keep unit ID check clean
        $this->assertGreaterThan(0, $jatimUnitId);
    }

    public function testKoordinatorPusatLabelAndCampaignTransaction(): void
    {
        $pusatRole = (new RoleModel())->where('code', PermissionCatalog::ROLE_ADMIN_LAZ)->first();
        $this->assertSame('Koordinator Pusat', $pusatRole['name']);

        $mpzRole = (new RoleModel())->where('code', PermissionCatalog::ROLE_MPZ)->first();
        $this->assertSame('User MPZ', $mpzRole['name']);

        $session = $this->adminSession('superadmin');
        $this->withSession($session)->get('akses/rules')
            ->assertOK()
            ->assertSee('Superadmin')
            ->assertSee('Koordinator Pusat')
            ->assertSee('Koordinator Regional')
            ->assertSee('User MPZ');

        // Verify new master routes load cleanly for Superadmin
        $this->withSession($session)->get('master/regional')->assertOK();
        $this->withSession($session)->get('master/kanal')->assertOK();
        $this->withSession($session)->get('master/kategori')->assertOK();
        $this->withSession($session)->get('master/akad')->assertOK();
        $this->withSession($session)->get('master/akad?tab=qurban')->assertOK()->assertSee('Katalog Qurban');
        $this->withSession($session)->get('master/campaign')->assertOK();
    }

    public function testDynamicMasterOptionsAppearAndLinkOnMpzFormAndRemovedRoutes404(): void
    {
        $session = $this->adminSession('superadmin');

        // 1. Create custom category, channel, and unpartnered school
        $this->withSession($session)->post('master/kategori', [
            csrf_token()           => csrf_hash(),
            'code'                 => 'PONPES',
            'name'                 => 'Pondok Pesantren Baru',
            'entity_group'         => 'PENDIDIKAN_AL_AZHAR',
            'default_leader_title' => 'Pimpinan Pondok',
            'sort_order'           => 120,
        ])->assertRedirectTo('master/kategori');
        $cat = (new MpzCategoryModel())->where('code', 'PONPES')->first();
        $this->assertNotNull($cat);

        $this->withSession($session)->post('master/kanal', [
            csrf_token()  => csrf_hash(),
            'code'        => 'EXTERNAL_KAMPUS_2',
            'name'        => 'Mitra Kampus Eksternal',
            'parent_type' => 'EXTERNAL',
            'sort_order'  => 50,
        ])->assertRedirectTo('master/kanal');
        $chan = (new ChannelModel())->where('code', 'EXTERNAL_KAMPUS_2')->first();
        $this->assertNotNull($chan);

        $this->withSession($session)->post('sekolah-al-azhar', [
            csrf_token()   => csrf_hash(),
            'name'         => 'SD Islam Al Azhar Auto Link',
            'level'        => 'SD',
            'source_group' => 'YPI Al Azhar',
            'province'     => 'Jawa Barat',
            'city'         => 'Bandung',
        ])->assertRedirectTo('sekolah-al-azhar');
        $school = (new InternalSchoolModel())->where('name', 'SD Islam Al Azhar Auto Link')->first();
        $this->assertNotNull($school);

        // 2. Both new master options and school picker appear dynamically in /mpz/tambah
        $this->withSession($session)->get('mpz/tambah')
            ->assertOK()
            ->assertSee('Pondok Pesantren Baru')
            ->assertSee('Mitra Kampus Eksternal')
            ->assertSee('SD Islam Al Azhar Auto Link');

        // 3. Save MPZ using dynamic channel_id + internal_school_id -> links school & syncs affiliation_type
        $this->withSession($session)->post('mpz', [
            csrf_token()         => csrf_hash(),
            'category_id'        => (int) $cat['id'],
            'channel_id'         => (int) $chan['id'],
            'internal_school_id' => (int) $school['id'],
            'name'               => 'MPZ Pondok Link Test',
            'address'            => 'Jl. Pendidikan No. 1',
            'province'           => 'Jawa Barat',
            'city'               => 'Bandung',
            'partnership_status' => 'ACTIVE',
        ])->assertRedirect();

        $createdUnit = (new MpzUnitModel())->where('name', 'MPZ Pondok Link Test')->first();
        $this->assertNotNull($createdUnit);
        $this->assertSame((int) $chan['id'], (int) $createdUnit['channel_id']);
        $this->assertSame('EXTERNAL', $createdUnit['affiliation_type']);

        $linkedSchool = (new InternalSchoolModel())->find((int) $school['id']);
        $this->assertSame((int) $createdUnit['id'], (int) $linkedSchool['mpz_unit_id']);

        // 4. Obsolete routes return 404
        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->withSession($session)->get('program/perjanjian');
    }

    public function testMasterPeriodeRouteReturns404(): void
    {
        $session = $this->adminSession('superadmin');
        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->withSession($session)->get('master/periode');
    }

    public function testAssignMpzUnitsFromMasterRegionalAndMpzFormOmitsRegional(): void
    {
        $session = $this->adminSession('superadmin');
        $cat     = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();
        $jatim   = (new RegionModel())->where('code', 'REG-JATIM')->first();
        $this->assertNotNull($cat);
        $this->assertNotNull($jatim);

        $unitId = (int) (new MpzUnitModel())->insert([
            'code'               => 'MPZ-REG-SYNC-1',
            'name'               => 'SD Uji Assign Regional',
            'category_id'        => (int) $cat['id'],
            'affiliation_type'   => 'INTERNAL',
            'internal_type'      => 'MITRA',
            'partnership_status' => 'ACTIVE',
            'active_from'        => date('Y-m-d'),
        ], true);

        // Form Tambah MPZ keeps Internal/Eksternal buttons and does not ask for Regional.
        $formRes = $this->withSession($session)->get('mpz/tambah');
        $formRes->assertOK()
            ->assertSee('Status Internal')
            ->assertSee('Eksternal')
            ->assertDontSee('name="region_id"');

        // Assign MPZ unit directly from Master Data Regional.
        $this->withSession($session)->post('master/regional/' . (int) $jatim['id'] . '/mpz', [
            csrf_token() => csrf_hash(),
            'unit_ids'   => [$unitId],
        ])->assertRedirectTo('/master/regional');

        $this->assertSame((int) $jatim['id'], (int) (new MpzUnitModel())->find($unitId)['region_id']);

        // Uncheck removes regional assignment cleanly.
        $this->withSession($session)->post('master/regional/' . (int) $jatim['id'] . '/mpz', [
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('/master/regional');

        $this->assertNull((new MpzUnitModel())->find($unitId)['region_id']);
    }

    public function testDeleteRegionAllowsArchivedMembershipsAndDetachesSchoolsButBlocksCoordinatorAndInvitation(): void
    {
        $session     = $this->adminSession('superadmin');
        $regionModel = new RegionModel();
        $cat         = (new MpzCategoryModel())->where('code', 'SEKOLAH')->first();
        $this->assertNotNull($cat);

        // 1. Region with soft-deleted MPZ unit + closed membership + linked school can be deleted cleanly.
        $regId = (int) $regionModel->insert([
            'code'              => 'REG-DEL-OK',
            'name'              => 'Regional Hapus Uji',
            'relationship_type' => 'MITRA',
            'status'            => 'ACTIVE',
        ], true);

        $unitModel = new MpzUnitModel();
        $unitId    = (int) $unitModel->insert([
            'code'               => 'MPZ-DEL-UNIT',
            'name'               => 'Unit Terhapus Uji',
            'category_id'        => (int) $cat['id'],
            'region_id'          => $regId,
            'affiliation_type'   => 'EXTERNAL',
            'partnership_status' => 'INACTIVE',
            'active_from'        => date('Y-m-d', strtotime('-10 days')),
        ], true);
        \Config\Database::connect()->table('region_memberships')->insert([
            'region_id'     => $regId,
            'unit_id'       => $unitId,
            'valid_from'    => date('Y-m-d', strtotime('-10 days')),
            'valid_to'      => date('Y-m-d', strtotime('-1 day')),
            'change_reason' => 'Dilepas sebelum uji hapus regional.',
            'created_at'    => gmdate('Y-m-d H:i:s'),
            'updated_at'    => gmdate('Y-m-d H:i:s'),
        ]);
        $unitModel->delete($unitId);

        $schoolId = (int) (new InternalSchoolModel())->insert([
            'name'         => 'SD Uji Lepas Regional',
            'level'        => 'SD',
            'source_group' => 'YPI Al Azhar',
            'region_id'    => $regId,
        ], true);

        $this->withSession($session)->get('master/regional')
            ->assertOK()
            ->assertSee('Sekolah')
            ->assertSee('1 data sekolah akan dilepas dari regional ini');

        $this->withSession($session)->post('master/regional/' . $regId . '/hapus', [
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('master/regional');

        $this->assertNull($regionModel->find($regId));
        $this->assertNull((new InternalSchoolModel())->find($schoolId)['region_id']);
        $deletedUnit = \Config\Database::connect()->table('mpz_units')->where('id', $unitId)->get()->getRowArray();
        $this->assertNull($deletedUnit['region_id']);
        $this->assertSame(0, \Config\Database::connect()->table('region_memberships')->where('region_id', $regId)->countAllResults());

        // 2. Region referenced by invitation is safely blocked instead of throwing FK error.
        $invRegId = (int) $regionModel->insert([
            'code'              => 'REG-DEL-INV',
            'name'              => 'Regional Undangan Uji',
            'relationship_type' => 'MITRA',
            'status'            => 'ACTIVE',
        ], true);
        $koordRole = \Config\Database::connect()->table('roles')->where('code', 'koordinator_regional')->get()->getRowArray();
        \Config\Database::connect()->table('invitations')->insert([
            'email'           => 'undangan-reg@example.com',
            'token_hash'      => hash('sha256', 'reg-del-inv-token'),
            'role_id'         => (int) $koordRole['id'],
            'scope_type'      => 'REGION',
            'scope_region_id' => $invRegId,
            'status'          => 'SENT',
            'expires_at'      => gmdate('Y-m-d H:i:s', strtotime('+1 day')),
            'created_at'      => gmdate('Y-m-d H:i:s'),
            'updated_at'      => gmdate('Y-m-d H:i:s'),
        ]);

        $this->withSession($session)->post('master/regional/' . $invRegId . '/hapus', [
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('master/regional');

        $this->assertNotNull($regionModel->find($invRegId));
    }
}
