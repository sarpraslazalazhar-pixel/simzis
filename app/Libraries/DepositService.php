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
     * Enforces Indonesian Government (Kemenag RI) Hijri seasonal service rules unless overridden by Admin.
     */
    public function save(array $post, ?array $old, ?UploadedFile $file, bool $canOverrideService = false): int
    {
        $unit        = (int) $post['unit_id'];
        $service     = strtoupper(trim((string) ($post['service'] ?? '')));
        $depositDate = (string) ($post['deposit_date'] ?? date('Y-m-d'));
        $channel     = $service === 'QURBAN' ? (string) ($post['channel'] ?? '') : 'REGULAR';
        $activeSvcs  = Policy::activeServices();
        $keepOldSvc  = $old !== null && strtoupper((string) ($old['service_code'] ?? '')) === $service;
        if ((! isset($activeSvcs[$service]) && ! $keepOldSvc) || ! is_string($channel) || ! is_array($post['items'] ?? null)) {
            throw new InvalidArgumentException('Pilih layanan aktif dan isi rincian setoran.');
        }

        $hijriSeason     = HijriCalendar::seasonForDate($depositDate);
        $isAllowedSeason = HijriCalendar::isServiceAllowed($service, $depositDate);
        $unchangedOnEdit = $old !== null
            && strtoupper((string) ($old['service_code'] ?? '')) === $service
            && (string) ($old['deposit_date'] ?? '') === $depositDate;
        $manualOverride  = $canOverrideService && ! empty($post['manual_service_override']);

        if (! $isAllowedSeason && ! $unchangedOnEdit && ! $manualOverride) {
            $svcLabel   = Policy::serviceLabel($service);
            $dateLabel  = $hijriSeason['hijri_label'];
            $targetNote = match ($service) {
                'RAMADAN' => 'Amaliyah Ramadan (termasuk Zakat Fitrah & Fidyah) hanya tersedia pada bulan Ramadan.',
                'QURBAN'  => "Amaliyah Qurban hanya tersedia pada bulan Dzulqa'dah dan Dzulhijjah.",
                default   => 'Layanan tidak sesuai dengan bulan Hijriah tanggal setor.',
            };
            throw new InvalidArgumentException("Tanggal setor {$depositDate} ({$dateLabel}) bukan musim {$svcLabel} menurut Kalender Pemerintah (Kemenag RI). {$targetNote}");
        }

        $lines  = Policy::lines($service, $channel, $post['items']);
        $amount = array_sum(array_column($lines, 'amount_rp'));

        $data = [
            'unit_id'       => $unit,
            'service_code'  => $service,
            'deposit_date'  => $depositDate,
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
        $db              = db_connect();
        $hasCampTbl      = $db->tableExists('campaigns');
        $hasDepCampCol   = $db->fieldExists('campaign_id', 'deposits');
        $hasLineCampCol  = $db->fieldExists('campaign_id', 'deposit_lines');
        $oldLineCampIds  = [];
        if ($old && $hasLineCampCol) {
            $oldRows = $db->table('deposit_lines')
                ->select('campaign_id')
                ->where('deposit_id', (int) $old['id'])
                ->where('campaign_id IS NOT NULL', null, false)
                ->get()
                ->getResultArray();
            foreach ($oldRows as $or) {
                $oldLineCampIds[(int) $or['campaign_id']] = true;
            }
        }
        if ($old && ! empty($old['campaign_id'])) {
            $oldLineCampIds[(int) $old['campaign_id']] = true;
        }

        // Legacy fallback: if top-level campaign_id is posted and lines have none, apply it to lines.
        $legacyHeaderCampId = (int) ($post['campaign_id'] ?? 0);
        $hasAnyLineCamp     = false;
        foreach ($lines as $ln) {
            if (! empty($ln['campaign_id'])) {
                $hasAnyLineCamp = true;
                break;
            }
        }
        if (! $hasAnyLineCamp && $legacyHeaderCampId > 0) {
            foreach ($lines as &$ln) {
                $ln['campaign_id'] = $legacyHeaderCampId;
            }
            unset($ln);
        }

        // Validate every referenced campaign_id per akad line
        $referencedCampIds = [];
        foreach ($lines as $ln) {
            $cid = (int) ($ln['campaign_id'] ?? 0);
            if ($cid > 0) {
                $referencedCampIds[$cid] = true;
            }
        }
        if ($referencedCampIds !== [] && $hasCampTbl) {
            $campRows = $db->table('campaigns')
                ->select('id, name, status, service_code')
                ->whereIn('id', array_keys($referencedCampIds))
                ->get()
                ->getResultArray();
            $campById = [];
            foreach ($campRows as $cr) {
                $campById[(int) $cr['id']] = $cr;
            }
            foreach (array_keys($referencedCampIds) as $cid) {
                if (! isset($campById[$cid])) {
                    throw new InvalidArgumentException('Campaign yang dipilih tidak ditemukan.');
                }
                $camp      = $campById[$cid];
                $wasOnOld  = isset($oldLineCampIds[$cid]);
                if (($camp['status'] ?? '') !== 'ACTIVE' && ! $wasOnOld) {
                    throw new InvalidArgumentException('Campaign "' . $camp['name'] . '" sedang tidak aktif.');
                }
                $campSvc = strtoupper(trim((string) ($camp['service_code'] ?? '')));
                if ($campSvc !== '' && $campSvc !== 'ALL' && $campSvc !== $service && ! $wasOnOld) {
                    throw new InvalidArgumentException('Campaign "' . $camp['name'] . '" hanya berlaku untuk layanan ' . Policy::serviceLabel($campSvc) . '.');
                }
            }
        }

        if ($hasDepCampCol) {
            // Campaign is now stored per akad line; keep header deposits.campaign_id NULL unless legacy single header was used
            $data['campaign_id'] = (! $hasAnyLineCamp && $legacyHeaderCampId > 0) ? $legacyHeaderCampId : null;
        }
        if (! $old) {
            $data['submission_key'] = (string) $post['submission_key'];
        }
        if (! $file && ! $old) {
            throw new InvalidArgumentException('Lampirkan bukti transfer setoran.');
        }

        // Keep bps/laz_rp/return_rp NULL during Stage 1; link akad_item_id & campaign_id when schema exists.
        $hasAkadCol = $db->fieldExists('akad_item_id', 'deposit_lines');
        foreach ($lines as &$line) {
            $line['bps']       = null;
            $line['laz_rp']    = null;
            $line['return_rp'] = null;
            if ($hasAkadCol) {
                $line['akad_item_id'] = Policy::itemIdByCode((string) $line['item_code']);
            }
            if (! $hasLineCampCol) {
                unset($line['campaign_id']);
            }
        }
        unset($line);

        $auditExtra = [];
        $eventNote  = '';
        if (! $isAllowedSeason && $manualOverride) {
            $auditExtra = [
                'manual_service_override' => true,
                'hijri_label'             => $hijriSeason['hijri_label'],
                'hijri_season'            => $hijriSeason['season'],
            ];
            $eventNote = 'Override layanan manual oleh Admin (' . $hijriSeason['hijri_label'] . ')';
        }

        return $this->write($old, $data, $post['revision'] ?? '', $eventNote, $lines, $file, $auditExtra);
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

    private function write(?array $old, array $data, mixed $revision, string $note, ?array $lines, ?UploadedFile $file = null, array $auditExtra = []): int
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
            ] + $auditExtra, $this->actor);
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
