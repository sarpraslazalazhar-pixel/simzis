<?php

namespace App\Controllers;

use App\Libraries\AuditService;
use App\Libraries\AuthService;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

abstract class BaseController extends Controller
{
    protected $helpers = ['form', 'url', 'html', 'mpz'];

    protected AuthService $auth;
    protected AuditService $audit;

    /**
     * @param CLIRequest|IncomingRequest $request
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->audit = new AuditService();
        $this->auth  = new AuthService($this->audit);
    }

    /**
     * Render a page inside the authenticated layout with permission-filtered navigation.
     *
     * @param array<string, mixed> $data
     */
    protected function renderView(string $view, array $data = []): string
    {
        $user                 = $this->auth->currentUser();
        $reminders            = $this->buildNavReminders($user);
        $data['currentUser']  = $user;
        $data['navReminders'] = $reminders;
        $data['navGroups']    = $this->buildNavGroups($reminders);
        $data['activeMenu']   = $data['activeMenu'] ?? '';

        return view($view, $data);
    }

    /**
     * Live reminder counts shown as badges on sidebar items (`Data MPZ` & `Verifikasi Setoran`).
     *
     * @param array<string, mixed>|null $user
     *
     * @return array<string, array{count: int, text: string, tone: string, title: string}>
     */
    protected function buildNavReminders(?array $user): array
    {
        if ($user === null) {
            return [];
        }

        $db        = \Config\Database::connect();
        $reminders = [];

        if ($this->auth->hasPermission('mpz.read')) {
            $scope      = $this->auth->accessibleUnitIds('mpz.read');
            $missingCnt = 0;
            if ($scope === null || $scope !== []) {
                $bankTable = $db->prefixTable('mpz_bank_accounts');
                $unitTable = $db->prefixTable('mpz_units');
                $q         = $db->table('mpz_units')
                    ->where('deleted_at', null)
                    ->where('partnership_status !=', 'INACTIVE')
                    ->where("NOT EXISTS (SELECT 1 FROM {$bankTable} b WHERE b.unit_id = {$unitTable}.id AND b.is_active = 1)", null, false);
                if (is_array($scope)) {
                    $q->whereIn('id', $scope);
                }
                $missingCnt = $q->countAllResults();
            }
            if ($missingCnt > 0) {
                $isSinglePartner  = ($user['role_codes'] ?? []) === ['mpz'] && count($user['unit_ids'] ?? []) === 1;
                $reminders['mpz'] = [
                    'count' => $missingCnt,
                    'text'  => $isSinglePartner ? '!' : ($missingCnt > 99 ? '99+' : (string) $missingCnt),
                    'tone'  => 'amber',
                    'title' => $isSinglePartner
                        ? 'Nomor rekening pengembalian belum diisi'
                        : $missingCnt . ' unit MPZ belum mengisi nomor rekening',
                ];
            }
        }

        if ($this->auth->hasPermission('collections.verify')) {
            $vScope     = $this->auth->accessibleUnitIds('collections.verify');
            $pendingCnt = 0;
            if ($vScope === null || $vScope !== []) {
                $q = $db->table('deposits d')
                    ->join('mpz_units u', 'u.id = d.unit_id')
                    ->where('u.deleted_at', null)
                    ->whereIn('d.status', ['SUBMITTED', 'REVISION']);
                if (is_array($vScope)) {
                    $q->whereIn('d.unit_id', $vScope);
                }
                $pendingCnt = $q->countAllResults();
            }
            if ($pendingCnt > 0) {
                $reminders['review'] = [
                    'count' => $pendingCnt,
                    'text'  => $pendingCnt > 99 ? '99+' : (string) $pendingCnt,
                    'tone'  => 'rose',
                    'title' => $pendingCnt . ' setoran perlu diverifikasi',
                ];
            }
        }

        return $reminders;
    }

    /**
     * @param array<string, array{count: int, text: string, tone: string, title: string}> $reminders
     *
     * @return list<array{label: string, items: list<array<string, mixed>>}>
     */
    protected function buildNavGroups(array $reminders = []): array
    {
        $user        = $this->auth->currentUser();
        $roleCodes   = $user['role_codes'] ?? [];
        $isPartner   = $roleCodes === ['mpz'];
        $isKoord     = $roleCodes === ['koordinator_regional'];
        $profilePath = $isPartner && count($user['unit_ids']) === 1 ? 'mpz/' . $user['unit_ids'][0] : 'mpz';
        $groups = [
            [
                'label' => 'Utama',
                'items' => [
                    ['key' => 'beranda', 'label' => 'Beranda', 'short' => 'Beranda', 'icon' => 'space_dashboard', 'url' => site_url('beranda'), 'perm' => 'dashboard.view'],
                ],
            ],
            [
                'label' => 'Operasional MPZ',
                'items' => [
                    ['key' => 'mpz', 'label' => $isPartner ? 'Profil MPZ' : ($isKoord ? 'MPZ Binaan' : 'Data MPZ'), 'short' => 'MPZ', 'icon' => 'account_balance', 'url' => site_url($profilePath), 'perm' => 'mpz.read'],
                    ['key' => 'maps', 'label' => 'Maps', 'short' => 'Maps', 'icon' => 'pin_drop', 'url' => site_url('maps'), 'perm' => 'maps.read'],
                    ['key' => 'history', 'label' => 'Data Transaksi', 'short' => 'Transaksi', 'icon' => 'volunteer_activism', 'url' => site_url('penghimpunan/riwayat'), 'perms' => ['collections.read', 'collections.submit']],
                    ['key' => 'review', 'label' => 'Verifikasi Setoran', 'short' => 'Verifikasi', 'icon' => 'fact_check', 'url' => site_url('penghimpunan/verifikasi'), 'perm' => 'collections.verify'],
                    ['key' => 'refunds', 'label' => 'Pengembalian Dana', 'short' => 'Pengembalian', 'icon' => 'payments', 'url' => site_url('pengembalian-dana'), 'perm' => 'refunds.read'],
                ],
            ],
            [
                'label' => 'Master Data',
                'items' => [
                    ['key' => 'regional', 'label' => 'Data Regional', 'short' => 'Regional', 'icon' => 'public', 'url' => site_url('master/regional'), 'perm' => 'regions.read'],
                    ['key' => 'kanal', 'label' => 'Data Kanal', 'short' => 'Kanal', 'icon' => 'hub', 'url' => site_url('master/kanal'), 'perm' => 'channels.read'],
                    ['key' => 'kategori', 'label' => 'Kategori MPZ', 'short' => 'Kategori', 'icon' => 'category', 'url' => site_url('master/kategori'), 'perm' => 'categories.read'],
                    ['key' => 'sekolah', 'label' => 'Data Sekolah', 'short' => 'Sekolah', 'icon' => 'school', 'url' => site_url('sekolah-al-azhar'), 'perm' => 'schools.read'],
                    ['key' => 'layanan', 'label' => 'Data Layanan', 'short' => 'Layanan', 'icon' => 'layers', 'url' => site_url('master/layanan'), 'perm' => 'services.read'],
                    ['key' => 'akad', 'label' => 'Data Akad', 'short' => 'Akad', 'icon' => 'account_tree', 'url' => site_url('master/akad'), 'perm' => 'akad.read'],
                    ['key' => 'campaign', 'label' => 'Data Campaign', 'short' => 'Campaign', 'icon' => 'campaign', 'url' => site_url('master/campaign'), 'perm' => 'campaigns.read'],
                ],
            ],
            [
                'label' => 'Tata Kelola Akses',
                'items' => [
                    ['key' => 'rules', 'label' => 'Data Rules', 'short' => 'Rules', 'icon' => 'policy', 'url' => site_url('akses/rules'), 'perm' => 'rules.manage'],
                    ['key' => 'pengguna', 'label' => 'Data Pengguna', 'short' => 'Pengguna', 'icon' => 'manage_accounts', 'url' => site_url('akses/pengguna'), 'perms' => ['users.manage', 'mpz_users.manage']],
                    ['key' => 'onboarding', 'label' => 'Antrean Onboarding', 'short' => 'Onboarding', 'icon' => 'how_to_reg', 'url' => site_url('akses/onboarding'), 'perm' => 'onboarding.review'],
                    ['key' => 'audit', 'label' => 'Jejak Audit', 'short' => 'Audit', 'icon' => 'history', 'url' => site_url('audit'), 'perm' => 'audit.read'],
                ],
            ],
        ];

        $visible = [];
        foreach ($groups as $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                $allowed = isset($item['perms'])
                    ? $this->auth->hasAnyPermission($item['perms'])
                    : $this->auth->hasPermission($item['perm']);
                if ($allowed) {
                    $items[] = [
                        'key'   => $item['key'],
                        'label' => $item['label'],
                        'short' => $item['short'],
                        'icon'  => $item['icon'],
                        'url'   => $item['url'],
                        'badge' => $reminders[$item['key']] ?? null,
                    ];
                }
            }
            if (! empty($items)) {
                $visible[] = [
                    'label' => $group['label'],
                    'items' => $items,
                ];
            }
        }

        return $visible;
    }

    /**
     * Render a clean 403 response for scope failures inside controllers.
     */
    protected function forbiddenResponse(string $message, string $entityType, ?string $entityId = null)
    {
        $this->audit->log('ACCESS_DENIED', $entityType, $entityId, 'DENIED', $message, [], $this->auth->currentUser());

        return $this->response
            ->setStatusCode(403)
            ->setBody(view('errors/html/error_403', ['message' => $message]));
    }
}
