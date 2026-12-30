<?php

namespace Tests\Unit;

use App\Database\Seeds\CoreSeeder;
use App\Libraries\AlAzharPeduliCampaignSyncService;
use App\Libraries\AuditService;
use App\Libraries\HijriCalendar;
use App\Models\CampaignModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

class CampaignSyncTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $seed      = CoreSeeder::class;
    protected $namespace = 'App';

    public function testSyncCreatesCampaignsWithAutoSuggestedServicesAndPreservesAdminEditsOnResync(): void
    {
        $pages = [
            1 => [
                'success' => true,
                'result'  => [
                    [
                        'id'               => 101,
                        'judul'            => 'Hidupkan Asa Palestina',
                        'kategori'         => 'Kemanusiaan',
                        'path'             => '/donasi/vgkq',
                        'unlimited'        => 'Y',
                        'tanggal_berakhir' => null,
                    ],
                    [
                        'id'               => 102,
                        'judul'            => 'Berbagi Buka Puasa',
                        'kategori'         => 'Nyala Ramadan',
                        'path'             => '/donasi/buka-puasa',
                        'unlimited'        => 'N',
                        'tanggal_berakhir' => '2027-03-09',
                    ],
                ],
            ],
            2 => [
                'success' => true,
                'result'  => [],
            ],
        ];

        $sync    = new AlAzharPeduliCampaignSyncService(new AuditService(), null, static fn (int $p): array => $pages[$p] ?? ['success' => true, 'result' => []]);
        $summary = $sync->sync();

        $this->assertSame(2, $summary['fetched']);
        $this->assertSame(2, $summary['created']);
        $this->assertSame(0, $summary['updated']);

        $model = new CampaignModel();
        $pal   = $model->where('external_id', 101)->first();
        $ram   = $model->where('external_id', 102)->first();
        $this->assertNotNull($pal);
        $this->assertNotNull($ram);
        $this->assertSame('ZISWAF', $pal['service_code']);
        $this->assertSame('KEMANUSIAAN', $pal['akad_group']);
        $this->assertSame('https://donasi.alazharpeduli.or.id/donasi/vgkq', $pal['external_url']);
        $this->assertSame('RAMADAN', $ram['service_code']);
        $this->assertSame('2027-03-09', $ram['ends_at']);

        // Admin locally customizes service_code and status
        $model->update((int) $pal['id'], [
            'service_code' => null,
            'status'       => 'CLOSED',
        ]);

        // Re-sync with updated portal title must NOT overwrite admin's service_code or status
        $pages[1]['result'][0]['judul'] = 'Hidupkan Asa Palestina (Batch 2)';
        $resync = (new AlAzharPeduliCampaignSyncService(new AuditService(), null, static fn (int $p): array => $pages[$p] ?? ['success' => true, 'result' => []]))->sync();

        $this->assertSame(0, $resync['created']);
        $this->assertSame(2, $resync['updated']);

        $palAfter = $model->find((int) $pal['id']);
        $this->assertSame('Hidupkan Asa Palestina (Batch 2)', $palAfter['name']);
        $this->assertNull($palAfter['service_code']);
        $this->assertSame('CLOSED', $palAfter['status']);
    }

    public function testAdditionalCustomServiceIsAllowedYearRoundByHijriCalendar(): void
    {
        // Regular non-Ramadan/non-Qurban date (e.g. 2026-12-30)
        $this->assertTrue(HijriCalendar::isServiceAllowed('ZISWAF', '2026-12-30'));
        $this->assertFalse(HijriCalendar::isServiceAllowed('RAMADAN', '2026-12-30'));
        $this->assertFalse(HijriCalendar::isServiceAllowed('QURBAN', '2026-12-30'));
        $this->assertTrue(HijriCalendar::isServiceAllowed('AMALIYAH_MUHARRAM', '2026-12-30'));
    }
}
