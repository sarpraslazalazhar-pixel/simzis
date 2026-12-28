<?php

namespace App\Controllers;

use App\Libraries\CollectionPolicy as Policy;
use App\Libraries\DepositService;
use App\Libraries\ProofStorage;
use App\Models\MpzUnitModel;
use InvalidArgumentException;

class DepositController extends BaseController
{
    private function deposit(int $id): ?array
    {
        $row = db_connect()->table('deposits d')
            ->select('d.*, u.name AS unit_name, u.code AS unit_code, u.partnership_status, u.affiliation_type')
            ->join('mpz_units u', 'u.id = d.unit_id')
            ->where('u.deleted_at', null)
            ->where('d.id', $id)
            ->get()
            ->getRowArray();

        return $row && $this->auth->canAccessUnit((int) $row['unit_id'], 'collections.read') ? $row : null;
    }

    private function lines(int $id): array
    {
        return db_connect()->table('deposit_lines')->where('deposit_id', $id)->orderBy('id')->get()->getResultArray();
    }

    private function canChange(?array $row): bool
    {
        if (! $row || in_array($row['status'], ['APPROVED', 'CANCELLED'], true)) {
            return false;
        }
        $unit = (int) $row['unit_id'];

        return $this->auth->canAccessUnit($unit, 'collections.submit')
            && ((int) $row['created_by'] === $this->auth->currentUser()['id'] || $this->auth->canAccessUnit($unit, 'collections.manage'));
    }

    private function canVerify(?array $row): bool
    {
        return $row && in_array($row['status'], ['SUBMITTED'], true)
            && $this->auth->canAccessUnit((int) $row['unit_id'], 'collections.verify');
    }

    private function denied(int $id)
    {
        return $this->forbiddenResponse('Anda tidak dapat mengakses atau mengubah setoran ini.', 'DEPOSIT', (string) $id);
    }

    /**
     * @return array{units: list<array<string, mixed>>, services: array<string, string>, catalog: list<array<string, mixed>>}
     */
    private function formOptions(?array $row = null): array
    {
        $scope = $this->auth->accessibleUnitIds('collections.submit');
        $units = (new MpzUnitModel())->select('id, name, city, province')->where('partnership_status', 'ACTIVE');
        if ($scope !== null || $row) {
            $units->whereIn('id', $row ? [(int) $row['unit_id']] : ($scope ?: [0]));
        }
        $catalog = db_connect()->table('qurban_catalog')
            ->select('id, animal, zone, variant, unit_label, price_rp')
            ->where('is_active', 1)
            ->orderBy('zone')
            ->orderBy('variant')
            ->get()
            ->getResultArray();

        return [
            'units'    => $units->orderBy('name')->findAll(),
            'services' => Policy::activeServices(),
            'catalog'  => $catalog,
        ];
    }

    public function form(int $id = 0)
    {
        $row = $id ? $this->deposit($id) : null;
        if ($id && ! $this->canChange($row)) {
            return $this->denied($id);
        }

        $initialRows = [];
        if ($row) {
            foreach ($this->lines($id) as $line) {
                $initialRows[] = [
                    'code'        => (string) $line['item_code'],
                    'catalog_id'  => $line['catalog_id'] !== null ? (string) $line['catalog_id'] : '',
                    'description' => (string) ($line['description'] ?? ''),
                    'amount'      => (string) $line['amount_rp'],
                    'price'       => (string) $line['price_rp'],
                    'qty'         => (string) $line['quantity'],
                ];
            }
        }

        return $this->renderView('collections/form', $this->formOptions($row) + [
            'pageTitle'   => $row ? 'Edit Setoran #' . $id : 'Input ZISWAF',
            'activeMenu'  => 'history',
            'row'         => $row,
            'initialRows' => $initialRows,
        ]);
    }

    /**
     * Kept as lightweight JSON endpoint for backward compatibility (no rate requirement in Stage 1).
     */
    public function terms()
    {
        $query = $this->request->getGet();
        if (! $this->validateData($query, [
            'unit_id' => 'required|is_natural_no_zero',
            'service' => 'required|in_list[ZISWAF,RAMADAN,QURBAN]',
            'date'    => 'required|valid_date[Y-m-d]',
        ])) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Lengkapi informasi setoran.']);
        }
        $unit = (int) $query['unit_id'];
        if (! $this->auth->canAccessUnit($unit, 'collections.submit')
            || ! (new MpzUnitModel())->where('partnership_status', 'ACTIVE')->find($unit)) {
            return $this->denied(0);
        }

        return $this->response->setHeader('Cache-Control', 'private, no-store')->setJSON([
            'agreement' => ['id' => null, 'effective_from' => null, 'allow_local' => true, 'rates' => []],
            'accounts'  => [],
        ]);
    }

    public function save(int $id = 0)
    {
        $row  = $id ? $this->deposit($id) : null;
        $post = $this->request->getPost();
        $unit = (int) ($post['unit_id'] ?? 0);
        if (($id && (! $this->canChange($row) || (int) $row['unit_id'] !== $unit))
            || ! $this->auth->canAccessUnit($unit, 'collections.submit')) {
            return $this->denied($id);
        }

        $fromPopup = ($post['form_origin'] ?? '') === 'history_popup';
        $errPath   = $id ? "/penghimpunan/$id/edit" : ($fromPopup ? '/penghimpunan/riwayat' : '/penghimpunan/input');

        if (! $this->validateData($post, [
            'unit_id'        => 'required|is_natural_no_zero',
            'service'        => 'required|in_list[ZISWAF,RAMADAN,QURBAN]',
            'deposit_date'   => 'required|valid_date[Y-m-d]',
            'notes'          => 'permit_empty|string|max_length[1000]',
            'submission_key' => 'required|alpha_numeric|exact_length[32]',
        ]) || ! (new MpzUnitModel())->where('partnership_status', 'ACTIVE')->find($unit)) {
            $redir = redirect()->to($errPath)->withInput()->with('error', 'Periksa MPZ aktif, tanggal setor, layanan, dan keterangan.');
            return $fromPopup ? $redir->with('reopen_deposit_dialog', '1') : $redir;
        }

        if (! $id) {
            $existing = db_connect()->table('deposits')->select('id')->where([
                'created_by'     => $this->auth->currentUser()['id'],
                'submission_key' => $post['submission_key'],
                'unit_id'        => $unit,
            ])->get()->getRowArray();
            if ($existing) {
                return redirect()->to('/penghimpunan/riwayat')->with('success', 'Setoran #' . $existing['id'] . ' sudah tercatat.');
            }
        }

        $file = $this->request->getFile('proof');
        if ($file && $file->getError() === UPLOAD_ERR_NO_FILE) {
            $file = null;
        }
        if ((! $row || $file) && ! $this->validateData([], [
            'proof' => ['uploaded[proof]', 'max_size[proof,5120]', 'mime_in[proof,image/jpeg,image/png,image/webp,application/pdf]', 'ext_in[proof,jpg,jpeg,png,webp,pdf]'],
        ])) {
            $redir = redirect()->to($errPath)->withInput()->with('error', 'Lampirkan bukti transfer setor JPG, PNG, WebP, atau PDF hingga 5 MB.');
            return $fromPopup ? $redir->with('reopen_deposit_dialog', '1') : $redir;
        }

        try {
            $service = new DepositService($this->audit, $this->auth->currentUser());
            $id      = $service->save($post, $row, $file);
        } catch (\Throwable $e) {
            $redir = redirect()->to($errPath)->withInput()->with('error', $this->failure($e, $id));
            return $fromPopup ? $redir->with('reopen_deposit_dialog', '1') : $redir;
        }

        $dest = $row ? '/penghimpunan/' . $id : '/penghimpunan/riwayat';
        return redirect()->to($dest)->with('success', 'Setoran #' . $id . ' tersimpan dan masuk antrean Verifikasi Setoran.');
    }

    private function failure(\Throwable $e, int $id): string
    {
        $this->audit->log('DEPOSIT_WRITE', 'DEPOSIT', (string) $id, 'FAILED', null, [], $this->auth->currentUser());
        if ($e instanceof InvalidArgumentException) {
            return $e->getMessage();
        }
        log_message('error', 'Gagal menyimpan setoran {id} ({type}).', ['id' => $id, 'type' => $e::class]);

        return 'Setoran gagal disimpan. Periksa riwayat dan coba lagi.';
    }

    public function history(): string
    {
        return $this->listing(false);
    }

    public function queue(): string
    {
        return $this->listing(true);
    }

    private function listing(bool $queue): string
    {
        $scope = $this->auth->accessibleUnitIds($queue ? 'collections.verify' : 'collections.read');
        $query = db_connect()->table('deposits d')
            ->join('mpz_units u', 'u.id = d.unit_id')
            ->where('u.deleted_at', null);
        if ($scope !== null) {
            $query->whereIn('d.unit_id', $scope ?: [0]);
        }

        $filters = [];
        foreach (['q', 'from', 'until', 'service', 'status', 'affiliation', 'refund_status'] as $key) {
            $value         = $this->request->getGet($key);
            $filters[$key] = is_string($value) ? trim($value) : '';
        }
        if ($filters['q'] !== '') {
            $query->groupStart()->like('u.name', $filters['q'])->orLike('d.notes', $filters['q'])->groupEnd();
        }
        foreach (['from' => '>=', 'until' => '<='] as $key => $op) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $filters[$key])) {
                $query->where('d.deposit_date ' . $op, $filters[$key]);
            }
        }
        if (isset(Policy::SERVICES[$filters['service']])) {
            $query->where('d.service_code', $filters['service']);
        }
        if (in_array($filters['affiliation'], ['INTERNAL', 'EXTERNAL'], true)) {
            $query->where('u.affiliation_type', $filters['affiliation']);
        }
        if ($queue) {
            $query->whereIn('d.status', ['SUBMITTED', 'REVISION']);
        }
        if (isset(Policy::STATUS[$filters['status']])) {
            $query->where('d.status', $filters['status']);
        }
        if (! $queue && isset(Policy::REFUND_STATUS[$filters['refund_status']])) {
            $query->where('d.refund_status', $filters['refund_status']);
        }

        $count = $query->countAllResults(false);
        $page  = min(max(1, (int) $this->request->getGet('page')), max(1, (int) ceil($count / 20)));
        $rows  = $query->select('d.id, d.deposit_date, d.service_code, d.channel, d.status, d.refund_status, d.refund_batch_id, d.amount_rp, d.return_rp, u.name, u.affiliation_type')
            ->orderBy('d.deposit_date', 'DESC')
            ->orderBy('d.id', 'DESC')
            ->get(20, ($page - 1) * 20)
            ->getResultArray();

        $canSubmit       = ! $queue && $this->auth->hasPermission('collections.submit');
        $formOpts        = $canSubmit ? $this->formOptions() : ['units' => [], 'services' => [], 'catalog' => []];
        $openCreateModal = $canSubmit && (
            $this->request->getGet('tambah') === '1'
            || session()->getFlashdata('reopen_deposit_dialog') === '1'
        );

        return $this->renderView('collections/history', compact('rows', 'filters', 'count', 'page', 'queue', 'canSubmit', 'openCreateModal') + $formOpts + [
            'pageTitle'  => $queue ? 'Verifikasi Setoran' : 'Penghimpunan',
            'activeMenu' => $queue ? 'review' : 'history',
            'canVerify'  => $queue && $this->auth->hasPermission('collections.verify'),
            'canRefund'  => $this->auth->hasPermission('refunds.read'),
        ]);
    }

    public function detail(int $id)
    {
        $row = $this->deposit($id);
        if (! $row) {
            return $this->denied($id);
        }
        $lines     = $this->lines($id);
        $canVerify = $this->canVerify($row);
        $canRefund = $this->auth->canAccessUnit((int) $row['unit_id'], 'refunds.manage');

        $isRefundFinal = in_array($row['refund_status'] ?? '', ['REFUNDED', 'NO_REFUND'], true) && $row['return_rp'] !== null;
        $estimate      = (! $isRefundFinal && ($row['channel'] ?? '') !== 'LAZ')
            ? Policy::estimate($lines, (string) $row['channel'])
            : null;

        $batch = null;
        if (! empty($row['refund_batch_id'])) {
            $batch = db_connect()->table('refund_batches b')
                ->select('b.*, a.bank_name, a.account_number_last4')
                ->join('mpz_bank_accounts a', 'a.id = b.account_id', 'left')
                ->where('b.id', (int) $row['refund_batch_id'])
                ->get()
                ->getRowArray();
        }

        $events = db_connect()->table('deposit_events e')
            ->select('e.status, e.note, e.created_at, u.full_name')
            ->join('users u', 'u.id = e.created_by AND u.deleted_at IS NULL', 'left')
            ->where('e.deposit_id', $id)
            ->orderBy('e.id', 'DESC')
            ->get()
            ->getResultArray();

        return $this->renderView('collections/detail', compact('row', 'lines', 'canVerify', 'canRefund', 'isRefundFinal', 'estimate', 'batch', 'events') + [
            'pageTitle'  => 'Detail Setoran #' . $id,
            'activeMenu' => $canVerify ? 'review' : 'history',
            'canChange'  => $this->canChange($row),
        ]);
    }

    public function proof(int $id)
    {
        $row = $this->deposit($id);
        if (! $row) {
            return $this->denied($id);
        }

        return ProofStorage::serve(
            $this->response,
            DepositService::DIRECTORY,
            (string) ($row['proof_file'] ?? ''),
            'bukti-setoran-' . $id,
            $this->request->getGet('inline') === '1'
        );
    }

    public function cancel(int $id)
    {
        return $this->decide($id, true);
    }

    public function verify(int $id)
    {
        return $this->decide($id, false);
    }

    public function verifyBulk()
    {
        $post   = $this->request->getPost();
        $status = strtoupper(trim((string) ($post['status'] ?? '')));
        $note   = trim((string) ($post['note'] ?? ''));
        $rawIds = $post['deposit_ids'] ?? [];

        if (! in_array($status, ['APPROVED', 'REJECTED'], true)) {
            return redirect()->to('/penghimpunan/verifikasi')->with('error', 'Pilih keputusan verifikasi yang valid.');
        }
        if ($status !== 'APPROVED' && $note === '') {
            return redirect()->to('/penghimpunan/verifikasi')->with('error', 'Catatan alasan wajib diisi untuk Penolakan.');
        }
        if (! is_array($rawIds) || $rawIds === []) {
            return redirect()->to('/penghimpunan/verifikasi')->with('error', 'Pilih minimal 1 setoran untuk diverifikasi.');
        }

        $service   = new DepositService($this->audit, $this->auth->currentUser());
        $processed = 0;
        $skipped   = 0;

        foreach ($rawIds as $rawId) {
            $id  = (int) $rawId;
            $row = $id > 0 ? $this->deposit($id) : null;
            if (! $this->canVerify($row)) {
                $skipped++;
                continue;
            }
            try {
                $service->decide($row, [
                    'status'   => $status,
                    'note'     => $note,
                    'revision' => (string) $row['revision'],
                ], $this->lines($id));
                $processed++;
            } catch (\Throwable $e) {
                $skipped++;
            }
        }

        $label = Policy::STATUS[$status] ?? $status;
        $msg   = "{$processed} setoran diperbarui menjadi {$label}.";
        if ($skipped > 0) {
            $msg .= " {$skipped} dilewati.";
        }

        return redirect()->to('/penghimpunan/verifikasi')->with($processed > 0 ? 'success' : 'error', $msg);
    }

    private function decide(int $id, bool $cancel)
    {
        $row = $this->deposit($id);
        if ($cancel ? ! $this->canChange($row) : ! $this->canVerify($row)) {
            return $this->denied($id);
        }
        $post = $this->request->getPost();
        if ($cancel) {
            $post['status'] = 'CANCELLED';
        }
        $path = '/penghimpunan/' . $id;
        if ((! $cancel && ! in_array($post['status'] ?? '', ['APPROVED', 'REJECTED'], true))
            || ! $this->validateData($post, ['note' => 'permit_empty|string|max_length[1000]'])) {
            return redirect()->to($path)->with('error', 'Periksa keputusan dan catatan.');
        }
        try {
            (new DepositService($this->audit, $this->auth->currentUser()))->decide($row, $post, $this->lines($id));
        } catch (\Throwable $e) {
            return redirect()->to($path)->with('error', $this->failure($e, $id));
        }

        $msg = match ($post['status']) {
            'APPROVED' => ($row['channel'] === 'LAZ')
                ? 'Setoran Qurban LAZ disetujui dan langsung selesai (tanpa antrean pengembalian).'
                : 'Setoran disetujui dan otomatis masuk ke antrean Modul Pengembalian Dana.',
            'REJECTED' => 'Setoran ditolak.',
            default    => 'Status pengajuan diperbarui.',
        };

        return redirect()->to($path)->with('success', $msg);
    }
}
