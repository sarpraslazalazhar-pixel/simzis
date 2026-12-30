<?php

namespace Tests\Feature;

use App\Database\Seeds\CoreSeeder;
use App\Libraries\AuditService;
use App\Libraries\CollectionPolicy as Policy;
use App\Libraries\DepositService;
use App\Libraries\PermissionCatalog;
use App\Libraries\ProofStorage;
use App\Libraries\RefundService;
use App\Models\MpzCategoryModel;
use App\Models\MpzUnitModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use InvalidArgumentException;

final class CollectionsTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate = true;
    protected $refresh = true;
    protected $seed = CoreSeeder::class;
    protected $namespace = 'App';

    private array $admin;
    private array $super;
    private array $pic;
    private int $unit;
    private int $other;
    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = ['user_id' => (int) (new UserModel())->where('username', 'superadmin')->first()['id'], 'last_activity_ts' => time()];
        $this->admin = ['user_id' => (int) (new UserModel())->where('username', 'admin.laz')->first()['id'], 'last_activity_ts' => time()];
        $picUserId   = (int) (new UserModel())->insert([
            'email'         => 'pic.collections@example.test',
            'username'      => 'pic.collections',
            'full_name'     => 'PIC Uji Setoran',
            'password_hash' => password_hash('password', PASSWORD_DEFAULT),
            'status'        => 'ACTIVE',
        ], true);
        $this->pic   = ['user_id' => $picUserId, 'last_activity_ts' => time()];
        $base        = ['category_id' => (new MpzCategoryModel())->first()['id'], 'partnership_status' => 'ACTIVE'];
        $this->unit  = (int) (new MpzUnitModel())->insert($base + ['code' => 'TEST-A', 'name' => 'Unit Satu', 'affiliation_type' => 'INTERNAL']);
        $this->other = (int) (new MpzUnitModel())->insert($base + ['code' => 'TEST-B', 'name' => 'Unit Lain', 'affiliation_type' => 'EXTERNAL']);
        // A second global reader role (without collections.read) must not broaden the unit-scoped grant.
        $readerRoleId = (int) (new RoleModel())->insert([
            'code'             => 'test_global_reader',
            'name'             => 'Global Reader Uji',
            'permissions_json' => json_encode(['dashboard.view', 'mpz.read']),
            'is_system'        => 0,
            'is_active'        => 1,
        ], true);
        $this->db->table('user_role_assignments')->insert([
            'user_id'    => $this->pic['user_id'],
            'role_id'    => $readerRoleId,
            'scope_type' => 'GLOBAL',
            'valid_from' => date('Y-m-d'),
        ]);
        $this->db->table('user_role_assignments')->insert([
            'user_id'       => $this->pic['user_id'],
            'role_id'       => (new RoleModel())->where('code', 'mpz')->first()['id'],
            'scope_type'    => 'UNIT',
            'scope_unit_id' => $this->unit,
            'valid_from'    => date('Y-m-d'),
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        $this->tempFiles = [];
        parent::tearDown();
    }

    private function payload(int $unit): array
    {
        return [
            'unit_id'        => (string) $unit,
            'service'        => 'ZISWAF',
            'items'          => ['INFAQ' => '1000000'],
            'submission_key' => bin2hex(random_bytes(16)),
            'deposit_date'   => '2026-11-12',
        ];
    }

    private function mockProof(string $mime = 'application/pdf', bool $expectMove = true): UploadedFile
    {
        $file = $this->createMock(UploadedFile::class);
        $file->method('getMimeType')->willReturn($mime);
        $file->expects($expectMove ? $this->once() : $this->never())->method('move')->willReturn(true);

        return $file;
    }

    private function submit(int $unit, array $actor, array $overrides = []): int
    {
        $service = new DepositService(new AuditService(), ['id' => $actor['user_id']]);

        return $service->save($overrides + $this->payload($unit), null, $this->mockProof());
    }

    private function row(int $id): array
    {
        return $this->db->table('deposits')->where('id', $id)->get()->getRowArray();
    }

    private function send(array $actor, string $path, array $input)
    {
        return $this->withSession($actor)->post($path, [csrf_token() => csrf_hash()] + $input);
    }

    private function insertBankAccount(int $unitId, string $status = 'VERIFIED'): int
    {
        $this->db->table('mpz_bank_accounts')->insert([
            'unit_id'              => $unitId,
            'bank_name'            => 'BSI',
            'account_number_enc'   => 'test-enc',
            'account_number_last4' => '4321',
            'account_holder'       => 'Rekening Unit ' . $unitId,
            'verification_status'  => $status,
            'is_active'            => 1,
        ]);

        return (int) $this->db->insertID();
    }

    public function testUnitScopeAppliesToListProofEditAndTerms(): void
    {
        $own        = $this->submit($this->unit, $this->pic);
        $other      = $this->submit($this->other, $this->admin);
        $adminEntry = $this->submit($this->unit, $this->admin);

        foreach (['penghimpunan/input', 'penghimpunan/riwayat'] as $path) {
            $page = $this->withSession($this->pic)->get($path);
            $page->assertOK();
            $page->assertSee('Unit Satu');
            $page->assertDontSee('Unit Lain');
        }

        // History page contains the popup modal button and form.
        $hist = $this->withSession($this->pic)->get('penghimpunan/riwayat');
        $hist->assertSee('data-dialog-open="deposit-create-dialog"');
        $hist->assertSee('id="deposit-create-dialog"');
        $hist->assertSee('Input Ziswaf');
        // Unit label hides internal unit code and shows location when available.
        $this->assertSame('SDIA Siliwangi · Kota Bandung, Jawa Barat', mpz_unit_label([
            'name' => 'SDIA Siliwangi', 'code' => 'MPZ-5EE9A4AF80FF3BC5', 'city' => 'Kota Bandung', 'province' => 'Jawa Barat',
        ]));
        $this->assertSame('Yayasan IT', mpz_unit_label([
            'name' => 'Yayasan IT', 'code' => 'MPZ-6DC9D49C6EBE4133', 'city' => '', 'province' => '',
        ]));
        $this->withSession($this->admin)->get('penghimpunan/riwayat')->assertDontSee('TEST-A');

        // Sidebar matches 3-stage menu without legacy standalone Input ZISWAF entry.
        $hist->assertDontSee('Input ZISWAF', '#appSidebar');
        $this->withSession($this->admin)->get('penghimpunan/riwayat')->assertSee('Verifikasi Setoran', '#appSidebar');
        $this->withSession($this->admin)->get('penghimpunan/riwayat')->assertSee('Pengembalian Dana', '#appSidebar');

        $this->withSession($this->pic)->get("penghimpunan/$own/edit")->assertOK();
        $this->withSession($this->pic)->get("penghimpunan/$adminEntry")->assertOK();
        foreach (["$other", "$other/bukti", "$other/edit", "$adminEntry/edit", 'verifikasi',
            "ketentuan?unit_id={$this->other}&service=ZISWAF&date=2026-11-12"] as $path) {
            $this->withSession($this->pic)->get('penghimpunan/' . $path)->assertStatus(403);
        }
        $this->send($this->pic, 'penghimpunan/input', $this->payload($this->other))->assertStatus(403);
        $this->send($this->pic, "penghimpunan/$own/edit", $this->payload($this->other))->assertStatus(403);
        $this->send($this->pic, "penghimpunan/$own/verifikasi", ['status' => 'APPROVED'])->assertStatus(403);

        // Filter assertion scoped to table body (popup dropdown intentionally lists all active units).
        $filter = $this->withSession($this->admin)->get('penghimpunan/riwayat?affiliation=EXTERNAL&service=ZISWAF&from=2026-11-01&until=2026-11-30&q=Lain');
        $filter->assertSee('Unit Lain', 'tbody');
        $filter->assertDontSee('Unit Satu', 'tbody');

        $this->withSession($this->admin)->get('penghimpunan/verifikasi')->assertSee('3 setoran');
        $this->db->table('mpz_units')->where('id', $this->unit)->update(['deleted_at' => date('Y-m-d H:i:s')]);
        $this->withSession($this->admin)->get("penghimpunan/$own")->assertStatus(403);
    }

    public function testStageOneRepeatableRowsSaveWithoutRatesOrAgreement(): void
    {
        // Repeatable rows with optional description & NO agreement / NO bank account.
        $id = $this->submit($this->unit, $this->pic, [
            'service' => 'ZISWAF',
            'items'   => [
                ['code' => 'ZAKAT_MAAL', 'amount' => '1.000.000', 'description' => 'Donatur Kelas 5A'],
                ['code' => 'INFAQ', 'amount' => '500.000', 'description' => 'Infaq Jumat'],
            ],
        ]);
        $dep = $this->row($id);
        $this->assertSame('SUBMITTED', $dep['status']);
        $this->assertSame('NOT_READY', $dep['refund_status']);
        $this->assertNull($dep['account_id']);
        $this->assertNull($dep['agreement_id']);
        $this->assertNull($dep['laz_rp']);
        $this->assertNull($dep['return_rp']);
        $this->assertSame(1500000, (int) $dep['amount_rp']);

        $lines = $this->db->table('deposit_lines')->where('deposit_id', $id)->orderBy('id')->get()->getResultArray();
        $this->assertCount(2, $lines);
        $this->assertSame('Donatur Kelas 5A', $lines[0]['description']);
        $this->assertSame(1250, (int) $lines[0]['default_bps']);
        $this->assertNull($lines[0]['bps']);
        $this->assertNull($lines[0]['laz_rp']);
        $this->assertNull($lines[0]['return_rp']);
        $this->assertSame('Infaq Jumat', $lines[1]['description']);
        $this->assertSame(2000, (int) $lines[1]['default_bps']);

        // Qurban MPZ works in Stage 1 without any prior agreement (date inside Dzulhijjah 1447 H).
        $qId = $this->submit($this->unit, $this->pic, [
            'service'      => 'QURBAN',
            'channel'      => 'MPZ',
            'deposit_date' => '2026-05-20',
            'items'        => [
                ['code' => 'KAMBING', 'price' => '2500000', 'qty' => '2', 'description' => 'Titipan qurban guru'],
            ],
        ]);
        $qDep = $this->row($qId);
        $this->assertSame(5000000, (int) $qDep['amount_rp']);
        $this->assertNull($qDep['agreement_id']);
        $this->assertSame('NOT_READY', $qDep['refund_status']);

        // Missing proof from history_popup redirects back to history and sets reopen_deposit_dialog flash.
        $res = $this->send($this->pic, 'penghimpunan/input', $this->payload($this->unit) + ['form_origin' => 'history_popup']);
        $res->assertRedirectTo('/penghimpunan/riwayat');
        $res->assertSessionHas('reopen_deposit_dialog', '1');
    }

    public function testStageTwoSingleAndBulkVerificationWithoutRates(): void
    {
        $idA = $this->submit($this->unit, $this->pic);
        $idB = $this->submit($this->unit, $this->pic, [
            'items' => [['code' => 'ZAKAT_MAAL', 'amount' => '1000000', 'description' => '']],
        ]);

        // Seed active Qurban catalog item for LAZ channel.
        $this->send($this->super, 'master/akad/katalog-qurban', [
            'animal' => 'SAPI', 'zone' => 'Uji', 'variant' => 'A', 'unit_label' => 'Ekor',
            'price_rp' => '25000000', 'is_active' => '1',
        ])->assertRedirect();
        $cat = $this->db->table('qurban_catalog')->get()->getRowArray();
        $idLaz = $this->submit($this->unit, $this->admin, [
            'service'      => 'QURBAN',
            'channel'      => 'LAZ',
            'deposit_date' => '2026-05-20',
            'items'        => [['catalog_id' => (string) $cat['id'], 'qty' => '1', 'description' => 'Sapi kolektif']],
        ]);

        // Verification UI exposes only Setuju and Tolak (no Minta Revisi).
        $verDetail = $this->withSession($this->admin)->get("penghimpunan/$idA");
        $verDetail->assertOK();
        $verDetail->assertSee('Disetujui (Sah &amp; Terverifikasi)');
        $verDetail->assertSee('Tolak');
        $verDetail->assertDontSee('Minta Revisi');
        $verQueue = $this->withSession($this->admin)->get('penghimpunan/verifikasi');
        $verQueue->assertOK();
        $verQueue->assertDontSee('Minta Revisi');

        // REVISION decision is rejected on single verification.
        $this->send($this->admin, "penghimpunan/$idA/verifikasi", [
            'status'   => 'REVISION',
            'note'     => 'Tidak dipakai',
            'revision' => '1',
        ])->assertRedirectTo("/penghimpunan/$idA");
        $this->assertSame('SUBMITTED', $this->row($idA)['status']);

        // Stage 2 approves WITHOUT requiring agreement rates or bank account.
        $this->send($this->admin, "penghimpunan/$idA/verifikasi", [
            'status'   => 'APPROVED',
            'revision' => '1',
        ])->assertRedirectTo("/penghimpunan/$idA");

        $rowA = $this->row($idA);
        $this->assertSame('APPROVED', $rowA['status']);
        $this->assertSame('PENDING_REFUND', $rowA['refund_status']);
        $this->assertNull($rowA['laz_rp']);
        $this->assertNull($rowA['return_rp']);
        $this->assertSame(2, $this->db->table('deposit_events')->where('deposit_id', $idA)->countAllResults());

        // Approved deposit cannot be verified again or edited/cancelled.
        $this->send($this->admin, "penghimpunan/$idA/verifikasi", ['status' => 'APPROVED', 'revision' => '2'])->assertStatus(403);
        $this->send($this->pic, "penghimpunan/$idA/batal", ['revision' => '2', 'note' => 'Batal'])->assertStatus(403);
        $this->withSession($this->admin)->get("penghimpunan/$idA/edit")->assertStatus(403);

        // Bulk verify rejects REVISION and REJECTED without note.
        $this->send($this->admin, 'penghimpunan/verifikasi/massal', [
            'status'      => 'REVISION',
            'note'        => 'Catatan',
            'deposit_ids' => [$idB],
        ])->assertRedirectTo('/penghimpunan/verifikasi');
        $this->assertSame('SUBMITTED', $this->row($idB)['status']);

        $this->send($this->admin, 'penghimpunan/verifikasi/massal', [
            'status'      => 'REJECTED',
            'note'        => '',
            'deposit_ids' => [$idB],
        ])->assertRedirectTo('/penghimpunan/verifikasi');
        $this->assertSame('SUBMITTED', $this->row($idB)['status']);

        // Bulk approve processes regular deposit -> PENDING_REFUND and Qurban LAZ -> NO_REFUND (100% LAZ frozen).
        $this->send($this->admin, 'penghimpunan/verifikasi/massal', [
            'status'      => 'APPROVED',
            'deposit_ids' => [$idB, $idLaz],
        ])->assertRedirectTo('/penghimpunan/verifikasi');

        $rowB   = $this->row($idB);
        $rowLaz = $this->row($idLaz);
        $this->assertSame('APPROVED', $rowB['status']);
        $this->assertSame('PENDING_REFUND', $rowB['refund_status']);
        $this->assertSame('APPROVED', $rowLaz['status']);
        $this->assertSame('NO_REFUND', $rowLaz['refund_status']);
        $this->assertSame(25000000, (int) $rowLaz['laz_rp']);
        $this->assertSame(0, (int) $rowLaz['return_rp']);
    }

    public function testStageThreeRefundBatchDefaultsCustomOverrideProofAndLocks(): void
    {
        $service = new DepositService(new AuditService(), ['id' => $this->admin['user_id']]);

        // Deposit 1 (Unit A): Zakat Maal 1.000.000 (default 12,5%) + Infaq 500.000 (default 20%).
        $dep1 = $this->submit($this->unit, $this->pic, [
            'items' => [
                ['code' => 'ZAKAT_MAAL', 'amount' => '1000000', 'description' => 'Zakat bulanan'],
                ['code' => 'INFAQ', 'amount' => '500000', 'description' => 'Infaq kegiatan'],
            ],
        ]);
        // Deposit 2 (Unit A): Wakaf Umum 300.000 (default 100% LAZ -> NO_REFUND).
        $dep2 = $this->submit($this->unit, $this->pic, [
            'items' => [['code' => 'WAKAF_UMUM', 'amount' => '300000', 'description' => 'Wakaf sumur']],
        ]);
        // Deposit 3 (Unit A): Submitted (NOT verified yet).
        $depPending = $this->submit($this->unit, $this->pic, [
            'items' => [['code' => 'INFAQ', 'amount' => '200000']],
        ]);
        // Deposit 4 (Unit B): Other unit.
        $depOther = $this->submit($this->other, $this->admin, [
            'items' => [['code' => 'INFAQ', 'amount' => '400000']],
        ]);
        // Deposit 5 (Unit A): Wakaf-only for zero-return batch test (no bank/proof required).
        $depZero = $this->submit($this->unit, $this->pic, [
            'items' => [['code' => 'WAKAF_UMUM', 'amount' => '150000']],
        ]);

        foreach ([$dep1, $dep2, $depOther, $depZero] as $dId) {
            $service->decide($this->row($dId), ['status' => 'APPROVED', 'revision' => '1'], []);
        }

        // Queue groups by MPZ unit.
        $queue = $this->withSession($this->admin)->get('pengembalian-dana');
        $queue->assertOK();
        $queue->assertSee('Unit Satu');
        $queue->assertSee('Unit Lain');

        $unitPage = $this->withSession($this->admin)->get("pengembalian-dana/mpz/{$this->unit}");
        $unitPage->assertOK();
        $unitPage->assertSee('12,5');
        $unitPage->assertSee('20');
        $unitPage->assertSee('100');

        $refundService = new RefundService(new AuditService(), ['id' => $this->admin['user_id']]);

        // Rejects mixing transactions from different MPZ units.
        try {
            $refundService->processBatch($this->unit, [$dep1, $depOther], [], 0, '2026-12-28', '', null);
            $this->fail('Seharusnya menolak batch lintas unit MPZ.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('1 Unit MPZ', $e->getMessage());
        }

        // Rejects unverified (SUBMITTED) deposit.
        try {
            $refundService->processBatch($this->unit, [$depPending], [], 0, '2026-12-28', '', null);
            $this->fail('Seharusnya menolak transaksi belum diverifikasi.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('tidak sedang menunggu pengembalian', $e->getMessage());
        }

        // Bank account belonging to another MPZ unit must be rejected when return_rp > 0.
        $otherAcc = $this->insertBankAccount($this->other, 'VERIFIED');
        try {
            $refundService->processBatch($this->unit, [$dep1], [], $otherAcc, '2026-12-28', '', $this->mockProof('application/pdf', false));
            $this->fail('Seharusnya menolak rekening milik unit MPZ lain.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('rekening aktif', $e->getMessage());
        }

        // Active bank account required, missing proof rejected when return_rp > 0.
        $verifiedAcc = $this->insertBankAccount($this->unit, 'VERIFIED');
        try {
            $refundService->processBatch($this->unit, [$dep1], [], $verifiedAcc, '2026-12-28', '', null);
            $this->fail('Seharusnya mewajibkan bukti transfer.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('bukti transfer', $e->getMessage());
        }

        // Process batch for dep1 + dep2 with custom override: ZAKAT_MAAL 12,5% -> 10%.
        $zakatLine = $this->db->table('deposit_lines')
            ->where(['deposit_id' => $dep1, 'item_code' => 'ZAKAT_MAAL'])
            ->get()
            ->getRowArray();

        $batchId = $refundService->processBatch(
            $this->unit,
            [$dep1, $dep2],
            [(int) $zakatLine['id'] => '10'],
            $verifiedAcc,
            '2026-12-28',
            'Penyesuaian akhir tahun',
            $this->mockProof()
        );

        $batch = $this->db->table('refund_batches')->where('id', $batchId)->get()->getRowArray();
        $this->assertSame('REFUNDED', $batch['status']);
        $this->assertSame(1800000, (int) $batch['amount_rp']);
        $this->assertSame(500000, (int) $batch['laz_rp']);   // 100k (10% ZM) + 100k (20% Infaq) + 300k (100% Wakaf)
        $this->assertSame(1300000, (int) $batch['return_rp']); // 900k + 400k + 0
        $this->assertStringContainsString('Penyesuaian tarif: 1 rincian', (string) $batch['notes']);

        // Create actual dummy file so proof download endpoint works cleanly, tracked for cleanup.
        if (! is_dir(RefundService::DIRECTORY)) {
            mkdir(RefundService::DIRECTORY, 0775, true);
        }
        $dummyPath = RefundService::DIRECTORY . $batch['proof_file'];
        file_put_contents($dummyPath, '%PDF-1.4 dummy');
        $this->tempFiles[] = $dummyPath;

        $r1 = $this->row($dep1);
        $r2 = $this->row($dep2);
        $this->assertSame('REFUNDED', $r1['refund_status']);
        $this->assertSame(1300000, (int) $r1['return_rp']);
        $this->assertSame(200000, (int) $r1['laz_rp']);
        $this->assertSame('NO_REFUND', $r2['refund_status']);
        $this->assertSame(0, (int) $r2['return_rp']);
        $this->assertSame($batchId, (int) $r1['refund_batch_id']);
        $this->assertSame($batchId, (int) $r2['refund_batch_id']);

        $zLineAfter = $this->db->table('deposit_lines')->where('id', $zakatLine['id'])->get()->getRowArray();
        $this->assertSame(1250, (int) $zLineAfter['default_bps']);
        $this->assertSame(1000, (int) $zLineAfter['bps']);
        $this->assertSame(100000, (int) $zLineAfter['laz_rp']);
        $this->assertSame(900000, (int) $zLineAfter['return_rp']);

        // Detail pages show Custom badge & frozen amounts.
        $batchPage = $this->withSession($this->admin)->get("pengembalian-dana/batch/$batchId");
        $batchPage->assertOK();
        $batchPage->assertSee('Custom');
        $batchPage->assertSee('Rp1.300.000');

        $depPage = $this->withSession($this->admin)->get("penghimpunan/$dep1");
        $depPage->assertOK();
        $depPage->assertSee('Custom');
        $depPage->assertSee('Rp1.300.000');

        // Audit recorded.
        $this->assertSame(1, $this->db->table('audit_events')->where(['action' => 'REFUND_BATCH_CREATE', 'entity_id' => (string) $batchId])->countAllResults());

        // Double refund is rejected.
        try {
            $refundService->processBatch($this->unit, [$dep1], [], $verifiedAcc, '2026-12-28', '', $this->mockProof('application/pdf', false));
            $this->fail('Seharusnya mencegah double refund.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('tidak sedang menunggu pengembalian', $e->getMessage());
        }

        // Zero-return batch (100% LAZ) succeeds without bank account or proof.
        $zeroBatchId = $refundService->processBatch($this->unit, [$depZero], [], 0, '', 'Wakaf penuh LAZ', null);
        $zeroBatch   = $this->db->table('refund_batches')->where('id', $zeroBatchId)->get()->getRowArray();
        $this->assertSame('NO_REFUND', $zeroBatch['status']);
        $this->assertSame(0, (int) $zeroBatch['return_rp']);
        $this->assertNull($zeroBatch['account_id']);
        $this->assertNull($zeroBatch['proof_file']);

        // Scope & RBAC checks: PIC can view & download own batch proof, blocked from processing & other units.
        $this->withSession($this->pic)->get("pengembalian-dana/batch/$batchId")->assertOK();
        $proofRes = $this->withSession($this->pic)->get("pengembalian-dana/batch/$batchId/bukti");
        $proofRes->assertStatus(200);
        $download = $proofRes->response();
        $this->assertInstanceOf(\CodeIgniter\HTTP\DownloadResponse::class, $download);
        $download->buildHeaders();
        $this->assertStringContainsString("bukti-pengembalian-$batchId.pdf", $download->getHeaderLine('Content-Disposition'));
        $picRefunds = $this->withSession($this->pic)->get('pengembalian-dana?tab=riwayat');
        $picRefunds->assertOK();
        $picRefunds->assertSee('Unit Satu');
        $picRefunds->assertDontSee('Unit Lain');
        $this->withSession($this->pic)->get("pengembalian-dana/mpz/{$this->other}")->assertStatus(403);
        $this->send($this->pic, "pengembalian-dana/mpz/{$this->unit}/proses", ['deposit_ids' => [$depOther]])->assertStatus(403);

        // Koordinator Regional assigned only to $this->unit is read-only & blocked from $this->other.
        $koordRole = (new RoleModel())->where('code', PermissionCatalog::ROLE_KOORDINATOR_REGIONAL)->first();
        $koordId   = (int) (new UserModel())->insert([
            'email'         => 'koord.ref@example.test',
            'username'      => 'koord.ref',
            'full_name'     => 'Koord Uji Refund',
            'password_hash' => password_hash('password', PASSWORD_DEFAULT),
            'status'        => 'ACTIVE',
        ], true);
        $this->db->table('user_role_assignments')->insert([
            'user_id'       => $koordId,
            'role_id'       => (int) $koordRole['id'],
            'scope_type'    => 'UNIT',
            'scope_unit_id' => $this->unit,
            'valid_from'    => date('Y-m-d'),
        ]);
        $koordSess = ['user_id' => $koordId, 'last_activity_ts' => time()];
        $koordQueue = $this->withSession($koordSess)->get('pengembalian-dana?tab=riwayat');
        $koordQueue->assertOK();
        $koordQueue->assertSee('Unit Satu');
        $koordQueue->assertDontSee('Unit Lain');
        $this->withSession($koordSess)->get("pengembalian-dana/mpz/{$this->other}")->assertStatus(403);
        $this->send($koordSess, "pengembalian-dana/mpz/{$this->unit}/proses", ['deposit_ids' => [$dep1]])->assertStatus(403);
    }

    public function testProofRequiredDuplicateRevisionResubmissionAndCancellation(): void
    {
        $payload = $this->payload($this->unit);
        $this->send($this->pic, 'penghimpunan/input', $payload)->assertRedirect();
        $this->assertSame(0, $this->db->table('deposits')->countAllResults());
        $id    = $this->submit($this->unit, $this->pic, $payload);
        $proof = $this->row($id)['proof_file'];
        $this->send($this->pic, 'penghimpunan/input', $payload)->assertRedirectTo('/penghimpunan/riwayat');
        $this->assertSame(1, $this->db->table('deposits')->countAllResults());
        $path = "penghimpunan/$id";
        $this->send($this->admin, "$path/verifikasi", ['status' => 'REJECTED', 'note' => 'Nominal tidak sesuai', 'revision' => '1']);
        $this->assertSame('REJECTED', $this->row($id)['status']);
        $payload['items'] = ['INFAQ' => '40000'];
        $this->send($this->pic, "$path/edit", $payload + ['revision' => '1']);
        $this->assertSame('REJECTED', $this->row($id)['status']);
        $this->send($this->pic, "$path/edit", $payload + ['revision' => '2'])->assertRedirectTo('/' . $path);
        $this->assertSame('SUBMITTED', $this->row($id)['status']);
        $this->assertSame($proof, $this->row($id)['proof_file']);
        $this->assertSame(40000, (int) $this->row($id)['amount_rp']);
        $this->send($this->pic, "$path/batal", ['note' => 'Salah input', 'revision' => '3']);
        $this->assertSame('CANCELLED', $this->row($id)['status']);
        $this->withSession($this->pic)->get("$path/edit")->assertStatus(403);
    }

    public function testQurbanCatalogAndLocalCalculation(): void
    {
        $this->send($this->admin, 'master/akad/katalog-qurban', [
            'animal' => 'SAPI', 'zone' => 'Uji', 'variant' => 'A', 'unit_label' => 'Ekor',
            'price_rp' => '25000000', 'is_active' => '1',
        ])->assertStatus(403);
        $this->send($this->super, 'master/akad/katalog-qurban', [
            'animal' => 'SAPI', 'zone' => 'Uji', 'variant' => 'A', 'unit_label' => 'Ekor',
            'price_rp' => '25000000', 'is_active' => '1',
        ])->assertRedirect();
        $item  = $this->db->table('qurban_catalog')->get()->getRowArray();
        $input = [$item['id'] => ['price' => '25000000', 'qty' => '2']];
        $id    = $this->submit($this->unit, $this->admin, ['service' => 'QURBAN', 'channel' => 'LAZ', 'deposit_date' => '2026-05-20', 'items' => $input]);
        // Stage 1 leaves laz_rp & return_rp null; Stage 2 approval freezes 100% LAZ.
        $this->assertNull($this->row($id)['laz_rp']);
        $this->send($this->admin, "penghimpunan/$id/verifikasi", ['status' => 'APPROVED', 'revision' => '1'])->assertRedirect();
        $this->assertSame(50000000, (int) $this->row($id)['laz_rp']);
        $this->assertSame(0, (int) $this->row($id)['return_rp']);
        $this->assertSame('NO_REFUND', $this->row($id)['refund_status']);

        $lines = Policy::lines('QURBAN', 'MPZ', ['KAMBING' => ['price' => '2500001', 'qty' => '2']]);
        $calc  = Policy::calculate($lines, 'MPZ', ['id' => 8, 'rates' => ['KAMBING' => 2500], 'allow_local' => true]);
        $this->assertSame(1250001, $calc['totals']['laz_rp']);
        $this->assertSame(3750001, $calc['totals']['return_rp']);
        $this->expectException(InvalidArgumentException::class);
        Policy::lines('QURBAN', 'LAZ', [$item['id'] => ['price' => '1', 'qty' => '2']]);
    }

    public function testServiceRulesAndInvalidLines(): void
    {
        $this->assertCount(7, Policy::items('ZISWAF'));
        $this->assertCount(9, Policy::items('RAMADAN'));
        $this->assertSame(0, Policy::defaultBps('ZAKAT_FITRAH'));
        $this->assertSame(1250, Policy::defaultBps('ZAKAT_MAAL'));
        $this->assertSame(2000, Policy::defaultBps('INFAQ'));
        $this->assertSame(0, Policy::defaultBps('INFAQ_KHUSUS'));
        $this->assertSame(10000, Policy::defaultBps('FIDYAH'));
        $this->assertSame(1000, Policy::defaultBps('KAMBING', 'MPZ'));
        $this->assertSame(10000, Policy::defaultBps('KAMBING', 'LAZ'));
        $this->assertSame(1250, Policy::parsePercentToBps('12,5'));
        $this->assertSame(10000, Policy::parsePercentToBps('100%'));

        $this->withSession($this->admin)->get('master/akad?tab=qurban')->assertOK();
        $this->withSession($this->admin)->get('program/katalog-qurban')->assertRedirectTo('/master/akad?tab=qurban');

        $lines = Policy::lines('RAMADAN', 'REGULAR', ['FIDYAH' => '5000', 'ZAKAT_FITRAH' => '40000']);
        $calc  = Policy::calculate($lines, 'REGULAR', ['id' => 3, 'rates' => ['FIDYAH' => 10000, 'ZAKAT_FITRAH' => 0]]);
        $this->assertSame(40000, $calc['totals']['return_rp']);
        foreach ([['FIDYAH' => '100'], ['ZAKAT_FITRAH' => '100'], ['INFAQ' => '0'], ['INFAQ' => '-9'], ['INFAQ' => '1e10']] as $bad) {
            try {
                Policy::lines('ZISWAF', 'REGULAR', $bad);
                $this->fail('Rincian seharusnya ditolak');
            } catch (InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        Policy::calculate([], 'MPZ', ['allow_local' => false]);
    }

    public function testHijriSeasonEnforcementAndAdminOverride(): void
    {
        // Non-admin PIC can submit RAMADAN on Kemenag RI Ramadan date (2026-03-05).
        $ramId = $this->submit($this->unit, $this->pic, [
            'service'      => 'RAMADAN',
            'deposit_date' => '2026-03-05',
            'items'        => [['code' => 'ZAKAT_FITRAH', 'amount' => '150000', 'description' => 'Fitrah kelas 3']],
        ]);
        $this->assertSame('RAMADAN', $this->row($ramId)['service_code']);

        // Non-admin PIC cannot submit RAMADAN on Syawal / Rajab date (2026-03-21 = 1 Syawal 1447 H).
        try {
            (new DepositService(new AuditService(), ['id' => $this->pic['user_id']]))->save([
                'service'      => 'RAMADAN',
                'deposit_date' => '2026-03-21',
                'items'        => [['code' => 'ZAKAT_FITRAH', 'amount' => '150000']],
            ] + $this->payload($this->unit), null, $this->mockProof('application/pdf', false), false);
            $this->fail('Seharusnya menolak Amaliyah Ramadan di luar bulan Ramadan.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('1 Syawal 1447 H', $e->getMessage());
        }

        // Admin with collections.manage may override manually and audit records manual_service_override.
        $overrideId = (new DepositService(new AuditService(), ['id' => $this->admin['user_id']]))->save([
            'service'                 => 'RAMADAN',
            'deposit_date'            => '2026-12-29',
            'manual_service_override' => '1',
            'items'                   => [['code' => 'ZAKAT_FITRAH', 'amount' => '100000']],
        ] + $this->payload($this->unit), null, $this->mockProof(), true);
        $this->assertSame('RAMADAN', $this->row($overrideId)['service_code']);
        $audit = $this->db->table('audit_events')
            ->where(['action' => 'DEPOSIT_SUBMITTED', 'entity_id' => (string) $overrideId])
            ->get()
            ->getRowArray();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('manual_service_override', (string) ($audit['metadata_json'] ?? ''));

        // Akad Master rejects moving ZAKAT_FITRAH into ZISWAF.
        $fitrah = $this->db->table('akad_items')->where('code', 'ZAKAT_FITRAH')->get()->getRowArray();
        $this->assertNotNull($fitrah);
        $this->send($this->super, 'master/akad/' . (int) $fitrah['id'] . '/update', [
            'name'                => 'Zakat Fitrah',
            'group_code'          => 'ZAKAT',
            'service_code'        => 'ZISWAF',
            'default_laz_percent' => '0',
            'sort_order'          => '10',
        ])->assertRedirect();
        $this->assertSame('RAMADAN', $this->db->table('akad_items')->where('id', $fitrah['id'])->get()->getRowArray()['service_code']);

        // Master Akad ZISWAF tab hides Zakat Fitrah; Ramadan tab displays it.
        $ziswafTab = $this->withSession($this->admin)->get('master/akad?layanan=ziswaf');
        $ziswafTab->assertOK();
        $ziswafTab->assertDontSee('Zakat Fitrah', 'tbody');
        $ramTab = $this->withSession($this->admin)->get('master/akad?layanan=ramadan');
        $ramTab->assertOK();
        $ramTab->assertSee('Zakat Fitrah', 'tbody');
    }

    public function testImageProofIsCompressedToWebpAndResizedAndServed(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('Ekstensi GD WebP tidak tersedia.');
        }

        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mpz_webp_test_' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0775, true);
        $srcPng = $tmpDir . DIRECTORY_SEPARATOR . 'source.png';

        $img = imagecreatetruecolor(2400, 1800);
        for ($y = 0; $y < 1800; $y += 20) {
            $col = imagecolorallocate($img, ($y % 255), (($y * 2) % 255), 180);
            imagefilledrectangle($img, 0, $y, 2400, $y + 20, $col);
        }
        imagepng($img, $srcPng, 0);
        imagedestroy($img);
        $srcSize = filesize($srcPng);

        try {
            $webpName = ProofStorage::compressToWebp($srcPng, $tmpDir, 'image/png', 'source.png');
            $webpPath = $tmpDir . DIRECTORY_SEPARATOR . $webpName;
            $this->assertMatchesRegularExpression('/^[0-9a-f]{40}\.webp$/D', $webpName);
            $this->assertFileDoesNotExist($srcPng);
            $this->assertFileExists($webpPath);

            $info = getimagesize($webpPath);
            $this->assertSame(IMAGETYPE_WEBP, $info[2]);
            $this->assertSame(1600, $info[0]);
            $this->assertSame(1200, $info[1]);
            $this->assertLessThan($srcSize, filesize($webpPath));

            // Confirm DepositController::proof() serves .webp proofs cleanly.
            $id = $this->submit($this->unit, $this->pic);
            $this->db->table('deposits')->where('id', $id)->update(['proof_file' => $webpName]);
            if (! is_dir(DepositService::DIRECTORY)) {
                mkdir(DepositService::DIRECTORY, 0775, true);
            }
            $servedPath = DepositService::DIRECTORY . $webpName;
            copy($webpPath, $servedPath);
            $this->tempFiles[] = $servedPath;

            $res = $this->withSession($this->pic)->get("penghimpunan/$id/bukti");
            $res->assertStatus(200);
            $download = $res->response();
            $this->assertInstanceOf(\CodeIgniter\HTTP\DownloadResponse::class, $download);
            $download->buildHeaders();
            $this->assertStringContainsString("bukti-setoran-$id.webp", $download->getHeaderLine('Content-Disposition'));

            // Confirm inline preview serves WebP directly with nosniff + embedded preview on detail & queue pages.
            $inlineRes = $this->withSession($this->admin)->get("penghimpunan/$id/bukti?inline=1");
            $inlineRes->assertStatus(200);
            $this->assertSame('image/webp', $inlineRes->response()->getHeaderLine('Content-Type'));
            $this->assertStringContainsString('inline; filename="bukti-setoran-' . $id . '.webp"', $inlineRes->response()->getHeaderLine('Content-Disposition'));
            $this->assertSame('nosniff', $inlineRes->response()->getHeaderLine('X-Content-Type-Options'));
            $this->assertNotEmpty($inlineRes->response()->getBody());

            $detailPage = $this->withSession($this->admin)->get("penghimpunan/$id");
            $detailPage->assertOK();
            $detailPage->assertSee('Pratinjau Bukti Transfer');
            $detailPage->assertSee("penghimpunan/$id/bukti?inline=1");
            $detailPage->assertSee('proof-lightbox-dialog');

            $queuePage = $this->withSession($this->admin)->get('penghimpunan/verifikasi');
            $queuePage->assertOK();
            $queuePage->assertSee("penghimpunan/$id/bukti?inline=1");

            // Unauthorized user still blocked from inline preview.
            $this->db->table('deposits')->where('id', $id)->update(['unit_id' => $this->other]);
            $this->withSession($this->pic)->get("penghimpunan/$id/bukti?inline=1")->assertStatus(403);
            @unlink($webpPath);
        } finally {
            @unlink($srcPng);
            @rmdir($tmpDir);
        }
    }
}
