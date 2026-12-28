<?php

namespace App\Libraries;

use App\Libraries\CollectionPolicy as Policy;
use CodeIgniter\HTTP\Files\UploadedFile;
use InvalidArgumentException;
use RuntimeException;

final class DepositService
{
    public const DIRECTORY = WRITEPATH . 'uploads/deposits/';

    public function __construct(private AuditService $audit, private array $actor)
    {
    }

    public static function account(int $unit, int $accountId, bool $required, bool $verified): ?int
    {
        if (! $accountId && ! $required) {
            return null;
        }
        foreach (Policy::accounts($unit, $verified) as $row) {
            if ((int) $row['id'] === $accountId) {
                return $accountId;
            }
        }
        throw new InvalidArgumentException($verified ? 'Pilih rekening MPZ yang sudah terverifikasi.' : 'Pilih rekening aktif milik MPZ ini.');
    }

    /**
     * Stage 1 — Input Setoran WITHOUT LAZ percentages, agreement rates, or return account.
     */
    public function save(array $post, ?array $old, ?UploadedFile $file): int
    {
        $unit    = (int) $post['unit_id'];
        $service = (string) ($post['service'] ?? '');
        $channel = $service === 'QURBAN' ? (string) ($post['channel'] ?? '') : 'REGULAR';
        if (! isset(Policy::activeServices()[$service]) || ! is_string($channel) || ! is_array($post['items'] ?? null)) {
            throw new InvalidArgumentException('Pilih layanan aktif dan isi rincian setoran.');
        }

        $lines  = Policy::lines($service, $channel, $post['items']);
        $amount = array_sum(array_column($lines, 'amount_rp'));

        $data = [
            'unit_id'       => $unit,
            'service_code'  => $service,
            'deposit_date'  => (string) $post['deposit_date'],
            'channel'       => $channel,
            'account_id'    => null,
            'agreement_id'  => null,
            'amount_rp'     => $amount,
            'laz_rp'        => null,
            'return_rp'     => null,
            'refund_status' => 'NOT_READY',
            'notes'         => trim((string) ($post['notes'] ?? '')),
            'status'        => 'SUBMITTED',
        ];
        if (! $old) {
            $data['submission_key'] = (string) $post['submission_key'];
        }
        if (! $file && ! $old) {
            throw new InvalidArgumentException('Lampirkan bukti transfer setoran.');
        }

        // Keep bps/laz_rp/return_rp NULL during Stage 1.
        foreach ($lines as &$line) {
            $line['bps']       = null;
            $line['laz_rp']    = null;
            $line['return_rp'] = null;
        }
        unset($line);

        return $this->write($old, $data, $post['revision'] ?? '', '', $lines, $file);
    }

    /**
     * Stage 2 — Verification WITHOUT requiring LAZ rates, agreement, or return account.
     * Approved Qurban-LAZ completes immediately (NO_REFUND); everything else enters PENDING_REFUND queue.
     */
    public function decide(array $row, array $post, array $lines): int
    {
        $status = (string) ($post['status'] ?? '');
        $note   = trim((string) ($post['note'] ?? ''));
        $data   = ['status' => $status];
        $updatedLines = null;

        if ($status === 'APPROVED') {
            if (($row['channel'] ?? '') === 'LAZ') {
                $est          = Policy::estimate($lines, 'LAZ');
                $data        += [
                    'amount_rp'     => $est['totals']['amount_rp'],
                    'laz_rp'        => $est['totals']['laz_rp'],
                    'return_rp'     => 0,
                    'refund_status' => 'NO_REFUND',
                ];
                $updatedLines = $est['lines'];
            } else {
                $data['refund_status'] = 'PENDING_REFUND';
            }
        } elseif (! in_array($status, ['REVISION', 'REJECTED', 'CANCELLED'], true) || $note === '') {
            throw new InvalidArgumentException('Pilih keputusan dan isi alasan.');
        }

        return $this->write($row, $data, $post['revision'] ?? '', $note, $updatedLines);
    }

    private function write(?array $old, array $data, mixed $revision, string $note, ?array $lines, ?UploadedFile $file = null): int
    {
        if ($old && ((string) $old['revision'] !== (string) $revision || in_array($old['status'], ['CANCELLED', 'APPROVED'], true))) {
            throw new InvalidArgumentException('Setoran berubah. Buka kembali detail terbaru.');
        }
        $db    = db_connect();
        $stamp = ['created_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $this->actor['id']];
        $data['updated_at'] = $stamp['created_at'];
        $data['revision']   = (int) ($old['revision'] ?? 0) + 1;
        $data['proof_file'] = $old['proof_file'] ?? '';
        $stored = null;

        $db->transBegin();
        try {
            if ($file) {
                $name               = ProofStorage::store($file, self::DIRECTORY);
                $stored             = self::DIRECTORY . $name;
                $data['proof_file'] = $name;
            }
            if ($old) {
                $id = (int) $old['id'];
                $db->table('deposits')->where(['id' => $id, 'revision' => $revision, 'status' => $old['status']])->update($data);
                if ($db->affectedRows() !== 1) {
                    throw new InvalidArgumentException('Setoran berubah. Muat ulang halaman.');
                }
            } else {
                if (! $db->table('deposits')->insert($stamp + $data)) {
                    throw new RuntimeException('Gagal menyimpan setoran.');
                }
                $id = (int) $db->insertID();
            }
            if ($lines !== null) {
                if ($old) {
                    $db->table('deposit_lines')->where('deposit_id', $id)->delete();
                }
                foreach ($lines as $line) {
                    unset($line['id']);
                    $db->table('deposit_lines')->insert(['deposit_id' => $id] + $line);
                }
            }
            $db->table('deposit_events')->insert($stamp + [
                'deposit_id' => $id,
                'status'     => $data['status'],
                'note'       => $note,
                'proof_file' => $data['proof_file'],
            ]);
            $this->audit->log('DEPOSIT_' . $data['status'], 'DEPOSIT', (string) $id, 'SUCCESS', null, [
                'revision'      => $data['revision'],
                'unit_id'       => $data['unit_id'] ?? $old['unit_id'],
                'previous'      => $old['status'] ?? null,
                'refund_status' => $data['refund_status'] ?? null,
            ], $this->actor);
            if (! $db->transStatus() || ! $db->transCommit()) {
                throw new RuntimeException('Transaksi database gagal disimpan.');
            }

            return $id;
        } catch (\Throwable $e) {
            $db->transRollback();
            if ($stored && is_file($stored)) {
                unlink($stored);
            }
            throw $e;
        }
    }
}
