<?php

namespace App\Libraries;

use App\Libraries\CollectionPolicy as Policy;
use CodeIgniter\HTTP\Files\UploadedFile;
use InvalidArgumentException;
use RuntimeException;

/**
 * Stage 3 — Refund Batch processing per 1 MPZ unit with PRD default rates,
 * flexible custom percentage overrides (integer basis points 0..10000),
 * and atomic locking preventing double refunds.
 */
final class RefundService
{
    public const DIRECTORY = WRITEPATH . 'uploads/refunds/';

    public function __construct(private AuditService $audit, private array $actor)
    {
    }

    /**
     * @param list<int>         $depositIds
     * @param array<int, mixed> $customBpsInput line_id => percent string (e.g. "12,5")
     */
    public function processBatch(
        int $unitId,
        array $depositIds,
        array $customBpsInput,
        int $accountId,
        string $transferDate,
        string $notes,
        ?UploadedFile $file
    ): int {
        $depositIds = array_values(array_unique(array_filter(array_map('intval', $depositIds), static fn (int $v): bool => $v > 0)));
        if ($depositIds === []) {
            throw new InvalidArgumentException('Pilih minimal 1 transaksi terverifikasi untuk diproses.');
        }

        $db   = db_connect();
        $rows = $db->table('deposits')
            ->whereIn('id', $depositIds)
            ->get()
            ->getResultArray();

        if (count($rows) !== count($depositIds)) {
            throw new InvalidArgumentException('Sebagian transaksi tidak ditemukan.');
        }

        foreach ($rows as $r) {
            if ((int) $r['unit_id'] !== $unitId) {
                throw new InvalidArgumentException('Semua transaksi dalam satu batch pengembalian harus berasal dari 1 Unit MPZ yang sama.');
            }
            if ($r['status'] !== 'APPROVED' || $r['refund_status'] !== 'PENDING_REFUND') {
                throw new InvalidArgumentException('Transaksi #' . $r['id'] . ' tidak sedang menunggu pengembalian.');
            }
        }

        $allLines = $db->table('deposit_lines')
            ->whereIn('deposit_id', $depositIds)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $linesByDeposit = [];
        foreach ($allLines as $ln) {
            $linesByDeposit[(int) $ln['deposit_id']][] = $ln;
        }

        $bpsOverrides = [];
        foreach ($allLines as $ln) {
            $lid = (int) $ln['id'];
            if (array_key_exists($lid, $customBpsInput) && trim((string) $customBpsInput[$lid]) !== '') {
                $bpsOverrides[$lid] = Policy::parsePercentToBps($customBpsInput[$lid]);
            }
        }

        $batchAmount = 0;
        $batchLaz    = 0;
        $batchReturn = 0;
        $customCount = 0;
        $perDeposit  = [];

        foreach ($rows as $r) {
            $depId = (int) $r['id'];
            $calc  = Policy::estimate($linesByDeposit[$depId] ?? [], (string) $r['channel'], $bpsOverrides);
            foreach ($calc['lines'] as $cl) {
                if ((int) $cl['bps'] !== (int) $cl['default_bps']) {
                    $customCount++;
                }
            }
            $perDeposit[$depId] = $calc;
            $batchAmount += $calc['totals']['amount_rp'];
            $batchLaz    += $calc['totals']['laz_rp'];
            $batchReturn += $calc['totals']['return_rp'];
        }

        $needsTransfer = $batchReturn > 0;
        $finalAccount  = null;
        $finalDate     = null;

        if ($needsTransfer) {
            $finalAccount = DepositService::account($unitId, $accountId, true, false);
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $transferDate)) {
                throw new InvalidArgumentException('Isi tanggal transfer pengembalian yang valid.');
            }
            $finalDate = $transferDate;
            if (! $file) {
                throw new InvalidArgumentException('Lampirkan bukti transfer pengembalian dana.');
            }
        }

        $stored    = null;
        $proofName = null;
        $nowUtc    = gmdate('Y-m-d H:i:s');
        $status    = $needsTransfer ? 'REFUNDED' : 'NO_REFUND';

        $db->transBegin();
        try {
            if ($file && $needsTransfer) {
                $proofName = ProofStorage::store($file, self::DIRECTORY);
                $stored    = self::DIRECTORY . $proofName;
            }

            $noteFinal = trim($notes);
            if ($customCount > 0) {
                $tag       = "[Penyesuaian tarif: {$customCount} rincian diubah dari default PRD]";
                $noteFinal = $noteFinal === '' ? $tag : ($tag . "\n" . $noteFinal);
            }

            $db->table('refund_batches')->insert([
                'unit_id'       => $unitId,
                'account_id'    => $finalAccount,
                'transfer_date' => $finalDate,
                'proof_file'    => $proofName,
                'amount_rp'     => $batchAmount,
                'laz_rp'        => $batchLaz,
                'return_rp'     => $batchReturn,
                'notes'         => $noteFinal !== '' ? $noteFinal : null,
                'status'        => $status,
                'created_by'    => $this->actor['id'],
                'created_at'    => $nowUtc,
            ]);
            $batchId = (int) $db->insertID();
            if ($batchId <= 0) {
                throw new RuntimeException('Gagal membuat rekaman batch pengembalian.');
            }

            foreach ($rows as $r) {
                $depId  = (int) $r['id'];
                $calc   = $perDeposit[$depId];
                $depRet = (int) $calc['totals']['return_rp'];
                $depSt  = $depRet > 0 ? 'REFUNDED' : 'NO_REFUND';

                $db->table('deposits')
                    ->where(['id' => $depId, 'status' => 'APPROVED', 'refund_status' => 'PENDING_REFUND'])
                    ->update([
                        'account_id'      => $finalAccount,
                        'laz_rp'          => $calc['totals']['laz_rp'],
                        'return_rp'       => $depRet,
                        'refund_status'   => $depSt,
                        'refund_batch_id' => $batchId,
                        'updated_at'      => $nowUtc,
                    ]);
                if ($db->affectedRows() !== 1) {
                    throw new InvalidArgumentException('Transaksi #' . $depId . ' sudah diproses oleh pengguna lain. Muat ulang halaman.');
                }

                foreach ($calc['lines'] as $ln) {
                    $db->table('deposit_lines')
                        ->where('id', (int) $ln['id'])
                        ->update([
                            'default_bps' => (int) $ln['default_bps'],
                            'bps'         => (int) $ln['bps'],
                            'laz_rp'      => (int) $ln['laz_rp'],
                            'return_rp'   => (int) $ln['return_rp'],
                        ]);
                }

                $db->table('deposit_events')->insert([
                    'deposit_id' => $depId,
                    'status'     => $depSt,
                    'note'       => $depRet > 0
                        ? ('Pengembalian dana selesai (Batch #' . $batchId . ', tgl transfer ' . $finalDate . ')' . ($noteFinal !== '' ? ' — ' . $noteFinal : ''))
                        : ('Tidak ada pengembalian dana / 100% dikelola LAZ (Batch #' . $batchId . ')'),
                    'proof_file' => $proofName ?? '',
                    'created_by' => $this->actor['id'],
                    'created_at' => $nowUtc,
                ]);
            }

            $this->audit->log(
                'REFUND_BATCH_CREATE',
                'REFUND_BATCH',
                (string) $batchId,
                'SUCCESS',
                null,
                [
                    'unit_id'      => $unitId,
                    'deposit_ids'  => $depositIds,
                    'amount_rp'    => $batchAmount,
                    'laz_rp'       => $batchLaz,
                    'return_rp'    => $batchReturn,
                    'custom_lines' => $customCount,
                    'status'       => $status,
                ],
                $this->actor
            );

            if (! $db->transStatus() || ! $db->transCommit()) {
                throw new RuntimeException('Transaksi database gagal disimpan.');
            }

            return $batchId;
        } catch (\Throwable $e) {
            $db->transRollback();
            if ($stored && is_file($stored)) {
                unlink($stored);
            }
            throw $e;
        }
    }
}
