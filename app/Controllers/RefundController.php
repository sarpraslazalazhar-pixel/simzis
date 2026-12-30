<?php

namespace App\Controllers;

use App\Libraries\CollectionPolicy as Policy;
use App\Libraries\ProofStorage;
use App\Libraries\RefundService;
use App\Models\MpzUnitModel;
use InvalidArgumentException;

class RefundController extends BaseController
{
    public function index(): string
    {
        $db        = db_connect();
        $tab       = strtolower(trim((string) ($this->request->getGet('tab') ?? 'antrean')));
        $activeTab = in_array($tab, ['antrean', 'riwayat'], true) ? $tab : 'antrean';
        $q         = trim((string) ($this->request->getGet('q') ?? ''));
        $aff       = strtoupper(trim((string) ($this->request->getGet('affiliation') ?? '')));
        $scope     = $this->auth->accessibleUnitIds('refunds.read');
        $canManage = $this->auth->hasPermission('refunds.manage');

        // Build per-MPZ queue summary (APPROVED + PENDING_REFUND).
        $queueBuilder = $db->table('deposits d')
            ->select('d.id, d.unit_id, d.channel, d.amount_rp, u.name AS unit_name, u.city, u.province, u.affiliation_type, c.name AS category_name')
            ->join('mpz_units u', 'u.id = d.unit_id')
            ->join('mpz_categories c', 'c.id = u.category_id', 'left')
            ->where('u.deleted_at', null)
            ->where('d.status', 'APPROVED')
            ->where('d.refund_status', 'PENDING_REFUND');
        if ($scope !== null) {
            $queueBuilder->whereIn('d.unit_id', $scope ?: [0]);
        }
        if ($q !== '') {
            $queueBuilder->like('u.name', $q);
        }
        if (in_array($aff, ['INTERNAL', 'EXTERNAL'], true)) {
            $queueBuilder->where('u.affiliation_type', $aff);
        }
        $pendingDeposits = $queueBuilder->get()->getResultArray();

        $pendingIds     = array_column($pendingDeposits, 'id');
        $linesByDeposit = [];
        if ($pendingIds !== []) {
            $lineRows = $db->table('deposit_lines')
                ->whereIn('deposit_id', $pendingIds)
                ->get()
                ->getResultArray();
            foreach ($lineRows as $ln) {
                $linesByDeposit[(int) $ln['deposit_id']][] = $ln;
            }
        }

        $unitGroups = [];
        foreach ($pendingDeposits as $dep) {
            $uid = (int) $dep['unit_id'];
            if (! isset($unitGroups[$uid])) {
                $unitGroups[$uid] = [
                    'unit_id'          => $uid,
                    'unit_name'        => (string) $dep['unit_name'],
                    'unit_location'    => mpz_unit_location($dep),
                    'category_name'    => (string) ($dep['category_name'] ?? '-'),
                    'affiliation_type' => (string) ($dep['affiliation_type'] ?? 'INTERNAL'),
                    'pending_count'    => 0,
                    'amount_rp'        => 0,
                    'est_laz_rp'       => 0,
                    'est_return_rp'    => 0,
                ];
            }
            $est = Policy::estimate($linesByDeposit[(int) $dep['id']] ?? [], (string) $dep['channel']);
            $unitGroups[$uid]['pending_count']++;
            $unitGroups[$uid]['amount_rp']     += $est['totals']['amount_rp'];
            $unitGroups[$uid]['est_laz_rp']    += $est['totals']['laz_rp'];
            $unitGroups[$uid]['est_return_rp'] += $est['totals']['return_rp'];
        }
        usort($unitGroups, static fn (array $a, array $b): int => strcmp($a['unit_name'], $b['unit_name']));

        // Build completed batches history.
        $histBuilder = $db->table('refund_batches b')
            ->select('b.*, u.name AS unit_name, u.affiliation_type, a.bank_name, a.account_number_last4, us.full_name AS actor_name')
            ->join('mpz_units u', 'u.id = b.unit_id')
            ->join('mpz_bank_accounts a', 'a.id = b.account_id', 'left')
            ->join('users us', 'us.id = b.created_by AND us.deleted_at IS NULL', 'left')
            ->where('u.deleted_at', null);
        if ($scope !== null) {
            $histBuilder->whereIn('b.unit_id', $scope ?: [0]);
        }
        if ($q !== '') {
            $histBuilder->like('u.name', $q);
        }
        if (in_array($aff, ['INTERNAL', 'EXTERNAL'], true)) {
            $histBuilder->where('u.affiliation_type', $aff);
        }
        $batches = $histBuilder->orderBy('b.id', 'DESC')->get(50)->getResultArray();

        $batchIds     = array_column($batches, 'id');
        $depCountsMap = [];
        if ($batchIds !== []) {
            $cntRows = $db->table('deposits')
                ->select('refund_batch_id, COUNT(id) AS cnt')
                ->whereIn('refund_batch_id', $batchIds)
                ->groupBy('refund_batch_id')
                ->get()
                ->getResultArray();
            foreach ($cntRows as $cr) {
                $depCountsMap[(int) $cr['refund_batch_id']] = (int) $cr['cnt'];
            }
        }
        foreach ($batches as &$b) {
            $b['deposit_count'] = $depCountsMap[(int) $b['id']] ?? 0;
        }
        unset($b);

        return $this->renderView('refunds/index', [
            'pageTitle'    => 'Pengembalian Dana',
            'activeMenu'   => 'refunds',
            'activeTab'    => $activeTab,
            'canManage'    => $canManage,
            'unitGroups'   => $unitGroups,
            'batches'      => $batches,
            'pendingCount' => count($pendingDeposits),
            'batchCount'   => count($batches),
            'filters'      => ['q' => $q, 'affiliation' => $aff],
        ]);
    }

    public function unit(int $unitId)
    {
        if (! $this->auth->canAccessUnit($unitId, 'refunds.read')) {
            return $this->forbiddenResponse('Anda tidak memiliki akses pengembalian dana untuk unit MPZ ini.', 'REFUND', (string) $unitId);
        }

        $unit = (new MpzUnitModel())->find($unitId);
        if ($unit === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $db       = db_connect();
        $deposits = $db->table('deposits')
            ->where('unit_id', $unitId)
            ->where('status', 'APPROVED')
            ->where('refund_status', 'PENDING_REFUND')
            ->orderBy('deposit_date', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $depIds         = array_column($deposits, 'id');
        $linesByDeposit = [];
        if ($depIds !== []) {
            $q = $db->table('deposit_lines dl')
                ->whereIn('dl.deposit_id', $depIds)
                ->orderBy('dl.id', 'ASC');
            if ($db->tableExists('campaigns') && $db->fieldExists('campaign_id', 'deposit_lines')) {
                $q->select('dl.*, cp.name AS campaign_name')
                    ->join('campaigns cp', 'cp.id = dl.campaign_id', 'left');
            } else {
                $q->select('dl.*');
            }
            foreach ($q->get()->getResultArray() as $ln) {
                $linesByDeposit[(int) $ln['deposit_id']][] = $ln;
            }
        }

        foreach ($deposits as &$dep) {
            $est          = Policy::estimate($linesByDeposit[(int) $dep['id']] ?? [], (string) $dep['channel']);
            $dep['lines'] = $est['lines'];
            $dep['est']   = $est['totals'];
        }
        unset($dep);

        return $this->renderView('refunds/unit', [
            'pageTitle'        => 'Pengembalian Dana · ' . $unit['name'],
            'activeMenu'       => 'refunds',
            'unit'             => $unit,
            'deposits'         => $deposits,
            'verifiedAccounts' => Policy::accounts($unitId, false),
            'canManage'        => $this->auth->canAccessUnit($unitId, 'refunds.manage'),
        ]);
    }

    public function process(int $unitId)
    {
        if (! $this->auth->canAccessUnit($unitId, 'refunds.manage')) {
            return $this->forbiddenResponse('Anda tidak memiliki izin memproses pengembalian dana untuk unit ini.', 'REFUND', (string) $unitId);
        }

        $post       = $this->request->getPost();
        $depositIds = is_array($post['deposit_ids'] ?? null) ? $post['deposit_ids'] : [];
        $customBps  = is_array($post['custom_bps'] ?? null) ? $post['custom_bps'] : [];
        $accountId  = (int) ($post['account_id'] ?? 0);
        $date       = trim((string) ($post['transfer_date'] ?? ''));
        $notes      = trim((string) ($post['notes'] ?? ''));

        $file = $this->request->getFile('proof');
        if ($file && $file->getError() === UPLOAD_ERR_NO_FILE) {
            $file = null;
        }
        if ($file && ! $this->validateData([], [
            'proof' => ['uploaded[proof]', 'max_size[proof,5120]', 'mime_in[proof,image/jpeg,image/png,image/webp,application/pdf]', 'ext_in[proof,jpg,jpeg,png,webp,pdf]'],
        ])) {
            return redirect()->to('/pengembalian-dana/mpz/' . $unitId)
                ->with('error', 'Bukti transfer pengembalian harus berupa JPG, PNG, WebP, atau PDF hingga 5 MB.');
        }

        try {
            $batchId = (new RefundService($this->audit, $this->auth->currentUser()))
                ->processBatch($unitId, $depositIds, $customBps, $accountId, $date, $notes, $file);
        } catch (InvalidArgumentException $e) {
            return redirect()->to('/pengembalian-dana/mpz/' . $unitId)->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            log_message('error', 'Gagal memproses batch pengembalian unit {unit}: {msg}', ['unit' => $unitId, 'msg' => $e->getMessage()]);
            return redirect()->to('/pengembalian-dana/mpz/' . $unitId)->with('error', 'Pengembalian dana gagal disimpan. Silakan coba lagi.');
        }

        return redirect()->to('/pengembalian-dana/batch/' . $batchId)
            ->with('success', 'Batch pengembalian dana #' . $batchId . ' berhasil disimpan dan dikunci.');
    }

    public function batchDetail(int $batchId)
    {
        $db    = db_connect();
        $batch = $db->table('refund_batches b')
            ->select('b.*, u.name AS unit_name, u.code AS unit_code, a.bank_name, a.account_number_last4, a.account_holder, us.full_name AS actor_name')
            ->join('mpz_units u', 'u.id = b.unit_id')
            ->join('mpz_bank_accounts a', 'a.id = b.account_id', 'left')
            ->join('users us', 'us.id = b.created_by AND us.deleted_at IS NULL', 'left')
            ->where('b.id', $batchId)
            ->get()
            ->getRowArray();

        if (! $batch) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $uid = (int) $batch['unit_id'];
        if (! $this->auth->canAccessUnit($uid, 'refunds.read') && ! $this->auth->canAccessUnit($uid, 'collections.read')) {
            return $this->forbiddenResponse('Anda tidak memiliki akses melihat batch pengembalian ini.', 'REFUND_BATCH', (string) $batchId);
        }

        $deposits = $db->table('deposits')
            ->where('refund_batch_id', $batchId)
            ->orderBy('deposit_date', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $depIds         = array_column($deposits, 'id');
        $linesByDeposit = [];
        if ($depIds !== []) {
            $q = $db->table('deposit_lines dl')
                ->whereIn('dl.deposit_id', $depIds)
                ->orderBy('dl.id', 'ASC');
            if ($db->tableExists('campaigns') && $db->fieldExists('campaign_id', 'deposit_lines')) {
                $q->select('dl.*, cp.name AS campaign_name')
                    ->join('campaigns cp', 'cp.id = dl.campaign_id', 'left');
            } else {
                $q->select('dl.*');
            }
            $rows = $q->get()->getResultArray();
            foreach ($rows as $ln) {
                $linesByDeposit[(int) $ln['deposit_id']][] = $ln;
            }
        }
        foreach ($deposits as &$dep) {
            $dep['lines'] = $linesByDeposit[(int) $dep['id']] ?? [];
        }
        unset($dep);

        return $this->renderView('refunds/batch_detail', [
            'pageTitle'  => 'Batch Pengembalian #' . $batchId,
            'activeMenu' => 'refunds',
            'batch'      => $batch,
            'deposits'   => $deposits,
        ]);
    }

    public function proof(int $batchId)
    {
        $batch = db_connect()->table('refund_batches')->where('id', $batchId)->get()->getRowArray();
        if (! $batch) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $uid = (int) $batch['unit_id'];
        if (! $this->auth->canAccessUnit($uid, 'refunds.read') && ! $this->auth->canAccessUnit($uid, 'collections.read')) {
            return $this->forbiddenResponse('Anda tidak memiliki akses mengunduh bukti pengembalian ini.', 'REFUND_BATCH', (string) $batchId);
        }

        return ProofStorage::serve(
            $this->response,
            RefundService::DIRECTORY,
            (string) ($batch['proof_file'] ?? ''),
            'bukti-pengembalian-' . $batchId,
            $this->request->getGet('inline') === '1'
        );
    }
}
