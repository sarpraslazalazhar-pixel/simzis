<?php

namespace App\Controllers;

use App\Libraries\CollectionPolicy as Policy;
use App\Libraries\HijriCalendar;
use Config\Database;

class DashboardController extends BaseController
{
    public function index(): string
    {
        $user = $this->auth->currentUser();
        if (! $this->auth->hasPermission('dashboard.view')) {
            return $this->renderView('dashboard/index', [
                'pageTitle'              => 'Beranda',
                'activeMenu'             => 'beranda',
                'dashboardDisabled'      => true,
                'stats'                  => ['units_total' => 0, 'units_active' => 0, 'regions_active' => 0, 'groups_active' => 0, 'categories_active' => 0, 'active_services' => 0, 'onboarding_pending' => null, 'units_without_account' => null],
                'groupBreakdown'         => [],
                'recentAudits'           => [],
                'isUnitPicDashboard'     => false,
                'isCoordinatorDashboard' => false,
                'assignedUnits'          => [],
                'coordinatorGroups'      => [],
                'coordinatorRegions'     => [],
                'coordinatorProvinceCount' => 0,
                'analytics'              => null,
                'dashFilters'            => ['year' => '', 'service' => '', 'category_id' => '', 'region_id' => '', 'channel_id' => '', 'from' => '', 'until' => ''],
                'filterYears'            => [],
                'filterCategories'       => [],
                'filterRegions'          => [],
                'filterChannels'         => [],
            ]);
        }

        $db      = Database::connect();
        $allowed = $this->auth->accessibleUnitIds();

        $unitCountQuery = $db->table('mpz_units')->where('deleted_at', null);
        if (is_array($allowed)) {
            if (empty($allowed)) {
                $unitCount       = 0;
                $activeUnitCount = 0;
                $groupBreakdown  = [];
            } else {
                $unitCount       = (clone $unitCountQuery)->whereIn('id', $allowed)->countAllResults();
                $activeUnitCount = (clone $unitCountQuery)->whereIn('id', $allowed)->where('partnership_status', 'ACTIVE')->countAllResults();
                $groupBreakdown  = $db->table('mpz_categories c')
                    ->select('c.entity_group, COUNT(u.id) AS unit_count')
                    ->join('mpz_units u', 'u.category_id = c.id AND u.deleted_at IS NULL AND u.id IN (' . implode(',', array_map('intval', $allowed)) . ')', 'left')
                    ->where('c.is_active', 1)
                    ->groupBy('c.entity_group')
                    ->orderBy('unit_count', 'DESC')
                    ->get()
                    ->getResultArray();
            }
        } else {
            $unitCount       = $unitCountQuery->countAllResults();
            $activeUnitCount = $db->table('mpz_units')->where('deleted_at', null)->where('partnership_status', 'ACTIVE')->countAllResults();
            $groupBreakdown  = $db->table('mpz_categories c')
                ->select('c.entity_group, COUNT(u.id) AS unit_count')
                ->join('mpz_units u', 'u.category_id = c.id AND u.deleted_at IS NULL', 'left')
                ->where('c.is_active', 1)
                ->groupBy('c.entity_group')
                ->orderBy('unit_count', 'DESC')
                ->get()
                ->getResultArray();
        }

        $isCoordinatorDashboard = $user !== null
            && ! ($user['has_global'] ?? false)
            && in_array('koordinator_regional', $user['role_codes'] ?? [], true);

        $isUnitPicDashboard = $user !== null
            && ! ($user['has_global'] ?? false)
            && ! $isCoordinatorDashboard
            && ! $this->auth->hasAnyPermission([
                'mpz.manage',
                'master.read',
                'akad.read',
                'regions.read',
                'channels.read',
                'categories.read',
                'users.manage',
                'mpz_users.manage',
                'onboarding.review',
                'audit.read',
            ]);

        $allowedGroups  = $isCoordinatorDashboard ? $this->auth->accessibleGroupIds('groups.read') : null;
        $allowedRegions = $isCoordinatorDashboard ? $this->auth->accessibleRegionIds('mpz.read') : null;

        $unitsWithoutAccount = null;
        if ($this->auth->hasAnyPermission(['users.manage', 'mpz_users.manage'])) {
            $uraTable   = $db->prefixTable('user_role_assignments');
            $usersTable = $db->prefixTable('users');
            $rolesTable = $db->prefixTable('roles');
            $unitsTable = $db->prefixTable('mpz_units');
            $unitsWithoutAccount = $db->table('mpz_units')
                ->where('deleted_at', null)
                ->where('partnership_status !=', 'INACTIVE')
                ->where("NOT EXISTS (SELECT 1 FROM {$uraTable} ura INNER JOIN {$usersTable} u ON u.id = ura.user_id INNER JOIN {$rolesTable} r ON r.id = ura.role_id WHERE ura.scope_type = 'UNIT' AND ura.scope_unit_id = {$unitsTable}.id AND r.code = 'mpz' AND ura.revoked_at IS NULL AND u.status = 'ACTIVE' AND u.deleted_at IS NULL)", null, false)
                ->countAllResults();
        }

        $stats = [
            'units_total'           => $unitCount,
            'units_active'          => $activeUnitCount,
            'regions_active'        => $isCoordinatorDashboard
                ? count($allowedRegions ?? [])
                : $db->table('regions')->where('status', 'ACTIVE')->countAllResults(),
            'groups_active'         => $isCoordinatorDashboard
                ? count($allowedGroups ?? [])
                : $db->table('mpz_groups')->where('status', 'ACTIVE')->countAllResults(),
            'categories_active'     => $db->table('mpz_categories')->where('is_active', 1)->countAllResults(),
            'active_services'       => count(Policy::activeServices()),
            'onboarding_pending'    => $this->auth->hasPermission('onboarding.review')
                ? $db->table('onboarding_requests')->whereIn('status', ['SUBMITTED', 'REVISION_REQUESTED'])->countAllResults()
                : null,
            'units_without_account' => $unitsWithoutAccount,
        ];

        $assignedUnits      = [];
        $coordinatorGroups  = [];
        $coordinatorRegions = [];

        if (($isUnitPicDashboard || $isCoordinatorDashboard) && is_array($allowed) && ! empty($allowed)) {
            $bankTable     = $db->prefixTable('mpz_bank_accounts');
            $assignedUnits = $db->table('mpz_units u')
                ->select('u.id, u.name, u.foundation_name, u.pic_name, u.pic_title, u.phone, u.email, u.city, u.province, u.affiliation_type, u.internal_type, u.partnership_status, u.is_kpw, c.name AS category_name, c.entity_group, r.name AS region_name')
                ->select("(SELECT COUNT(*) FROM {$bankTable} b WHERE b.unit_id = u.id AND b.is_active = 1 AND b.verification_status = 'VERIFIED') AS verified_bank_count", false)
                ->select("(SELECT COUNT(*) FROM {$bankTable} b WHERE b.unit_id = u.id AND b.is_active = 1 AND b.verification_status = 'PENDING') AS pending_bank_count", false)
                ->join('mpz_categories c', 'c.id = u.category_id')
                ->join('regions r', 'r.id = u.region_id', 'left')
                ->whereIn('u.id', $allowed)
                ->where('u.deleted_at', null)
                ->orderBy('u.name', 'ASC')
                ->get()
                ->getResultArray();
        }

        $coordinatorProvinceCount = 0;
        if ($isCoordinatorDashboard) {
            $provs = [];
            foreach ($assignedUnits as $au) {
                $p = trim((string) ($au['province'] ?? ''));
                if ($p !== '') {
                    $provs[mb_strtolower($p)] = true;
                }
            }
            $coordinatorProvinceCount = count($provs);

            if (! empty($allowedGroups)) {
                $coordinatorGroups = $db->table('mpz_groups')
                    ->select('id, code, name, group_type')
                    ->whereIn('id', $allowedGroups)
                    ->where('status', 'ACTIVE')
                    ->orderBy('name', 'ASC')
                    ->get()
                    ->getResultArray();
            }
            if (! empty($allowedRegions)) {
                $coordinatorRegions = $db->table('regions')
                    ->select('id, code, name, relationship_type')
                    ->whereIn('id', $allowedRegions)
                    ->where('status', 'ACTIVE')
                    ->orderBy('name', 'ASC')
                    ->get()
                    ->getResultArray();
            }
        }

        $recentAudits = [];
        if ($this->auth->hasPermission('audit.read')) {
            $recentAudits = $db->table('audit_events')
                ->orderBy('occurred_at', 'DESC')
                ->limit(6)
                ->get()
                ->getResultArray();
        }

        // Real-time penghimpunan analytics filters (strictly scoped to $allowed).
        $rawYear   = trim((string) ($this->request->getGet('year') ?? ''));
        $rawSvc    = strtoupper(trim((string) ($this->request->getGet('service') ?? '')));
        $rawCat    = (int) ($this->request->getGet('category_id') ?? 0);
        $rawRegion = (int) ($this->request->getGet('region_id') ?? 0);
        $rawChan   = (int) ($this->request->getGet('channel_id') ?? 0);
        $rawFrom   = trim((string) ($this->request->getGet('from') ?? ''));
        $rawUntil  = trim((string) ($this->request->getGet('until') ?? ''));

        $allServiceLabels = Policy::serviceLabels(false);
        $currentYear      = (int) date('Y');
        $yearFilter       = preg_match('/^\d{4}$/D', $rawYear) ? (int) $rawYear : 0;
        $svcFilter        = isset($allServiceLabels[$rawSvc]) ? $rawSvc : '';
        $fromFilter   = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $rawFrom) ? $rawFrom : '';
        $untilFilter  = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $rawUntil) ? $rawUntil : '';
        $catFilter    = $isUnitPicDashboard ? 0 : max(0, $rawCat);
        $regionFilter = ($isUnitPicDashboard || $isCoordinatorDashboard) ? 0 : max(0, $rawRegion);
        $chanFilter   = $isUnitPicDashboard ? 0 : max(0, $rawChan);

        $dashFilters = [
            'year'        => $yearFilter > 0 ? (string) $yearFilter : '',
            'service'     => $svcFilter,
            'category_id' => $catFilter > 0 ? (string) $catFilter : '',
            'region_id'   => $regionFilter > 0 ? (string) $regionFilter : '',
            'channel_id'  => $chanFilter > 0 ? (string) $chanFilter : '',
            'from'        => $fromFilter,
            'until'       => $untilFilter,
        ];

        $filterYears = $this->availableYears($db, $allowed, $currentYear);
        $filterCategories = $db->table('mpz_categories')
            ->select('id, name')
            ->where('is_active', 1)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
        $filterRegions = $db->table('regions')
            ->select('id, name')
            ->where('status', 'ACTIVE')
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
        $filterChannels = $db->tableExists('channels')
            ? $db->table('channels')->select('id, name')->where('is_active', 1)->orderBy('parent_type', 'DESC')->orderBy('sort_order', 'ASC')->get()->getResultArray()
            : [];

        $analytics = $this->buildAnalytics($db, $allowed, $dashFilters, $isUnitPicDashboard);

        $mpzSegments = $isUnitPicDashboard ? null : $this->buildMpzSegments($db, $allowed, $dashFilters);

        $pageTitle = match (true) {
            $isUnitPicDashboard     => 'Beranda Mitra MPZ',
            $isCoordinatorDashboard => 'Beranda Koordinator Regional',
            default                 => 'Dashboard Overview',
        };

        $isbatReminder = $this->auth->hasPermission('akad.manage')
            ? HijriCalendar::upcomingIsbatReminder()
            : null;

        return $this->renderView('dashboard/index', [
            'pageTitle'                => $pageTitle,
            'activeMenu'               => 'beranda',
            'dashboardDisabled'        => false,
            'stats'                    => $stats,
            'groupBreakdown'           => $groupBreakdown,
            'recentAudits'             => $recentAudits,
            'isUnitPicDashboard'       => $isUnitPicDashboard,
            'isCoordinatorDashboard'   => $isCoordinatorDashboard,
            'assignedUnits'            => $assignedUnits,
            'coordinatorGroups'        => $coordinatorGroups,
            'coordinatorRegions'       => $coordinatorRegions,
            'coordinatorProvinceCount' => $coordinatorProvinceCount,
            'analytics'                => $analytics,
            'mpzSegments'              => $mpzSegments,
            'isbatReminder'            => $isbatReminder,
            'dashFilters'              => $dashFilters,
            'filterYears'              => $filterYears,
            'filterServices'           => $allServiceLabels,
            'filterCategories'         => $filterCategories,
            'filterRegions'            => $filterRegions,
            'filterChannels'           => $filterChannels,
        ]);
    }

    /**
     * @param list<int>|null $allowed
     *
     * @return list<int>
     */
    private function availableYears($db, ?array $allowed, int $currentYear): array
    {
        $years = [$currentYear];
        if (is_array($allowed) && $allowed === []) {
            return $years;
        }

        $q = $db->table('deposits d')
            ->select('d.deposit_date')
            ->join('mpz_units u', 'u.id = d.unit_id')
            ->where('u.deleted_at', null);
        if (is_array($allowed)) {
            $q->whereIn('d.unit_id', $allowed);
        }
        $rows = $q->get()->getResultArray();
        foreach ($rows as $r) {
            $y = (int) substr((string) ($r['deposit_date'] ?? ''), 0, 4);
            if ($y >= 2020 && $y <= 2100) {
                $years[] = $y;
            }
        }
        $years = array_values(array_unique($years));
        rsort($years);

        return $years;
    }

    /**
     * Build real penghimpunan/LAZ/refund KPIs & chart series scoped to $allowed units.
     *
     * @param list<int>|null        $allowed
     * @param array<string, string> $filters
     *
     * @return array<string, mixed>
     */
    private function buildAnalytics($db, ?array $allowed, array $filters, bool $isUnitPicDashboard): array
    {
        $serviceLabels      = Policy::serviceLabels(false);
        $emptyServiceLaz    = [];
        $emptyServiceTotals = [];
        foreach ($serviceLabels as $sCode => $sLabel) {
            $row                  = ['code' => $sCode, 'label' => $sLabel, 'amount' => 0, 'pct' => 0.0];
            $emptyServiceLaz[]    = $row;
            $emptyServiceTotals[] = $row;
        }

        $empty = [
            'total_himpun'        => 0,
            'total_laz'           => 0,
            'total_return'        => 0,
            'refund_done'         => 0,
            'refund_pending'      => 0,
            'refund_pct'          => 0,
            'has_est_pending'     => false,
            'pending_est_laz'     => 0,
            'approved_count'      => 0,
            'pending_verify'      => 0,
            'participants_count'  => 0,
            'participants_detail' => [],
            'top_unit'            => null,
            'qurban_kambing'      => 0,
            'qurban_sapi'         => 0,
            'service_laz'         => $emptyServiceLaz,
            'service_totals'      => $emptyServiceTotals,
            'daily_trend'         => [],
            'monthly_trend'       => [],
            'top_units'           => [],
            'category_totals'     => [],
            'akad_breakdown'      => [],
            'recent_deposits'     => [],
        ];

        if (is_array($allowed) && $allowed === []) {
            return $empty;
        }

        // Count pending verification within the same scope & filters.
        $pvQ = $db->table('deposits d')
            ->join('mpz_units u', 'u.id = d.unit_id')
            ->where('u.deleted_at', null)
            ->whereIn('d.status', ['SUBMITTED', 'REVISION']);
        $this->applyAnalyticsFilters($pvQ, $allowed, $filters);
        $pendingVerify = $pvQ->countAllResults();

        $depQ = $db->table('deposits d')
            ->select('d.id, d.unit_id, d.service_code, d.channel, d.deposit_date, d.amount_rp, d.laz_rp, d.return_rp, d.refund_status, u.name AS unit_name, c.name AS category_name')
            ->join('mpz_units u', 'u.id = d.unit_id')
            ->join('mpz_categories c', 'c.id = u.category_id', 'left')
            ->where('u.deleted_at', null)
            ->where('d.status', 'APPROVED');
        $this->applyAnalyticsFilters($depQ, $allowed, $filters);
        $deposits = $depQ->orderBy('d.deposit_date', 'ASC')->get()->getResultArray();

        $empty['pending_verify'] = $pendingVerify;
        if ($deposits === []) {
            return $empty;
        }

        $depIds         = array_column($deposits, 'id');
        $linesByDeposit = [];
        $lineRows       = $db->table('deposit_lines')
            ->whereIn('deposit_id', $depIds)
            ->get()
            ->getResultArray();
        foreach ($lineRows as $ln) {
            $linesByDeposit[(int) $ln['deposit_id']][] = $ln;
        }

        $totalHimpun    = 0;
        $totalLaz       = 0;
        $refundDone     = 0;
        $refundPending  = 0;
        $pendingEstLaz  = 0;
        $hasEstPending  = false;
        $qurbanKambing  = 0;
        $qurbanSapi     = 0;

        $serviceLazMap  = array_fill_keys(array_keys($serviceLabels), 0);
        $serviceHMap    = array_fill_keys(array_keys($serviceLabels), 0);
        $unitTotals     = [];
        $unitNames      = [];
        $unitCats       = [];
        $catAmountMap   = [];
        $dailyMap       = [];
        $monthlyMap     = [];
        $akadMap        = [];

        foreach ($deposits as $dep) {
            $did   = (int) $dep['id'];
            $uid   = (int) $dep['unit_id'];
            $svc   = strtoupper((string) $dep['service_code']);
            $ch    = (string) $dep['channel'];
            $date  = (string) $dep['deposit_date'];
            $month = substr($date, 0, 7);
            $amt   = (int) $dep['amount_rp'];
            $catNm = (string) ($dep['category_name'] ?? 'Lainnya');
            $refSt = (string) ($dep['refund_status'] ?? 'NOT_READY');
            $lines = $linesByDeposit[$did] ?? [];

            $totalHimpun += $amt;
            $unitTotals[$uid]    = ($unitTotals[$uid] ?? 0) + $amt;
            $unitNames[$uid]     = (string) $dep['unit_name'];
            $unitCats[$uid]      = $catNm;
            $catAmountMap[$catNm] = ($catAmountMap[$catNm] ?? 0) + $amt;
            $dailyMap[$date]     = ($dailyMap[$date] ?? 0) + $amt;
            $monthlyMap[$month]  = ($monthlyMap[$month] ?? 0) + $amt;
            if (! isset($serviceLabels[$svc])) {
                $serviceLabels[$svc] = Policy::serviceLabel($svc);
            }
            $serviceHMap[$svc] = ($serviceHMap[$svc] ?? 0) + $amt;

            if (in_array($refSt, ['REFUNDED', 'NO_REFUND'], true) && $dep['laz_rp'] !== null && $dep['return_rp'] !== null) {
                $lazRp = (int) $dep['laz_rp'];
                $retRp = (int) $dep['return_rp'];
                $refundDone += $retRp;
            } else {
                $est   = Policy::estimate($lines, $ch);
                $lazRp = (int) $est['totals']['laz_rp'];
                $retRp = (int) $est['totals']['return_rp'];
                $refundPending += $retRp;
                if ($lazRp > 0 || $retRp > 0) {
                    $hasEstPending = true;
                    $pendingEstLaz += $lazRp;
                }
            }

            $totalLaz += $lazRp;
            $serviceLazMap[$svc] = ($serviceLazMap[$svc] ?? 0) + $lazRp;

            foreach ($lines as $ln) {
                $code = strtoupper((string) ($ln['item_code'] ?? ''));
                if ($svc === 'QURBAN' && $ch === 'LAZ') {
                    if ($code === 'KAMBING') {
                        $qurbanKambing += (int) ($ln['quantity'] ?? 0);
                    } elseif ($code === 'SAPI') {
                        $qurbanSapi += (int) ($ln['quantity'] ?? 0);
                    }
                }
                if ($isUnitPicDashboard) {
                    $svcItems = isset($serviceLabels[$svc]) ? Policy::items($svc) : [];
                    $label    = $svc === 'QURBAN'
                        ? ('Qurban ' . ($code === 'SAPI' ? 'Sapi' : 'Kambing/Domba'))
                        : ($svcItems[$code] ?? (string) ($ln['item_name'] ?? $code));
                    $akadMap[$label] = ($akadMap[$label] ?? 0) + (int) ($ln['amount_rp'] ?? 0);
                }
            }
        }

        // Category breakdown of participating units.
        $catCounts = [];
        foreach ($unitCats as $catName) {
            $catCounts[$catName] = ($catCounts[$catName] ?? 0) + 1;
        }
        arsort($catCounts);
        $participantsDetail = [];
        foreach ($catCounts as $catName => $cnt) {
            $participantsDetail[] = $cnt . ' ' . $catName;
        }

        arsort($unitTotals);
        $topUnits = [];
        foreach (array_slice($unitTotals, 0, 3, true) as $uid => $sum) {
            $topUnits[] = [
                'unit_id' => (int) $uid,
                'name'    => $unitNames[$uid] ?? 'Unit MPZ',
                'amount'  => (int) $sum,
            ];
        }

        $serviceLaz = [];
        foreach ($serviceLabels as $code => $label) {
            $amt = $serviceLazMap[$code] ?? 0;
            $serviceLaz[] = [
                'code'   => $code,
                'label'  => $label,
                'amount' => $amt,
                'pct'    => $totalLaz > 0 ? round(($amt / $totalLaz) * 100, 1) : 0.0,
            ];
        }
        usort($serviceLaz, static fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);

        $serviceTotals = [];
        foreach ($serviceLabels as $code => $label) {
            $amt = $serviceHMap[$code] ?? 0;
            $serviceTotals[] = [
                'code'   => $code,
                'label'  => $label,
                'amount' => $amt,
                'pct'    => $totalHimpun > 0 ? round(($amt / $totalHimpun) * 100, 1) : 0.0,
            ];
        }

        ksort($dailyMap);
        $dailyTrend = [];
        foreach ($dailyMap as $date => $sum) {
            $dailyTrend[] = ['date' => $date, 'amount' => (int) $sum];
        }

        ksort($monthlyMap);
        $monthlyTrend = [];
        foreach ($monthlyMap as $month => $sum) {
            $monthlyTrend[] = ['date' => $month, 'amount' => (int) $sum];
        }

        arsort($catAmountMap);
        $categoryTotals = [];
        foreach ($catAmountMap as $catName => $sum) {
            $categoryTotals[] = ['label' => (string) $catName, 'amount' => (int) $sum];
        }

        $recentDeposits = [];
        if ($isUnitPicDashboard) {
            $rdQ = $db->table('deposits d')
                ->select('d.id, d.deposit_date, d.service_code, d.channel, d.amount_rp, d.status, d.refund_status')
                ->join('mpz_units u', 'u.id = d.unit_id')
                ->where('u.deleted_at', null);
            $this->applyAnalyticsFilters($rdQ, $allowed, $filters);
            $recentDeposits = $rdQ->orderBy('d.deposit_date', 'DESC')->orderBy('d.id', 'DESC')->limit(5)->get()->getResultArray();
        }

        arsort($akadMap);
        $akadBreakdown = [];
        foreach (array_slice($akadMap, 0, 6, true) as $label => $sum) {
            $akadBreakdown[] = ['label' => $label, 'amount' => (int) $sum];
        }

        $totalReturn = $refundDone + $refundPending;
        $refundPct   = $totalReturn > 0 ? (int) round(($refundDone / $totalReturn) * 100) : 0;

        return [
            'total_himpun'        => $totalHimpun,
            'total_laz'           => $totalLaz,
            'total_return'        => $totalReturn,
            'refund_done'         => $refundDone,
            'refund_pending'      => $refundPending,
            'refund_pct'          => $refundPct,
            'has_est_pending'     => $hasEstPending,
            'pending_est_laz'     => $pendingEstLaz,
            'approved_count'      => count($deposits),
            'pending_verify'      => $pendingVerify,
            'participants_count'  => count($unitTotals),
            'participants_detail' => $participantsDetail,
            'top_unit'            => $topUnits[0] ?? null,
            'qurban_kambing'      => $qurbanKambing,
            'qurban_sapi'         => $qurbanSapi,
            'service_laz'         => $serviceLaz,
            'service_totals'      => $serviceTotals,
            'daily_trend'         => $dailyTrend,
            'monthly_trend'       => $monthlyTrend,
            'top_units'           => $topUnits,
            'category_totals'     => $categoryTotals,
            'akad_breakdown'      => $akadBreakdown,
            'recent_deposits'     => $recentDeposits,
        ];
    }

    /**
     * Classify ALL active MPZ units (internal & external) into Loyal (has approved ZISWAF),
     * Momentum (approved Ramadan/Qurban only), or Prospek (no approved deposit yet).
     *
     * @param list<int>|null        $allowed
     * @param array<string, string> $filters
     *
     * @return array{total: int, items: list<array{key: string, label: string, count: int, pct: float, desc: string, color: string}>}
     */
    private function buildMpzSegments($db, ?array $allowed, array $filters): array
    {
        $units = [];
        if ($allowed === null || $allowed !== []) {
            $unitQ = $db->table('mpz_units u')
                ->select('u.id')
                ->where('u.deleted_at', null)
                ->where('u.partnership_status', 'ACTIVE');
            if (is_array($allowed)) {
                $unitQ->whereIn('u.id', $allowed);
            }
            if ($filters['category_id'] !== '') {
                $unitQ->where('u.category_id', (int) $filters['category_id']);
            }
            $units = $unitQ->get()->getResultArray();
        }

        $unitIds = array_map(static fn (array $r): int => (int) $r['id'], $units);
        $total   = count($unitIds);
        $loyal   = 0;
        $moment  = 0;

        if ($unitIds !== []) {
            $dQ = $db->table('deposits d')
                ->select('d.unit_id, d.service_code')
                ->whereIn('d.unit_id', $unitIds)
                ->where('d.status', 'APPROVED');
            if ($filters['from'] !== '') {
                $dQ->where('d.deposit_date >=', $filters['from']);
            }
            if ($filters['until'] !== '') {
                $dQ->where('d.deposit_date <=', $filters['until']);
            }
            if ($filters['year'] !== '' && $filters['from'] === '' && $filters['until'] === '') {
                $dQ->where('d.deposit_date >=', $filters['year'] . '-01-01');
                $dQ->where('d.deposit_date <=', $filters['year'] . '-12-31');
            }
            $segmentMap = Policy::serviceSegmentMap();
            $svcsByUnit = [];
            foreach ($dQ->get()->getResultArray() as $row) {
                $svcsByUnit[(int) $row['unit_id']][strtoupper((string) $row['service_code'])] = true;
            }
            foreach ($unitIds as $uid) {
                $svcs = $svcsByUnit[$uid] ?? [];
                if ($svcs === []) {
                    continue;
                }
                $hasRegular = false;
                foreach (array_keys($svcs) as $sc) {
                    $seg = $segmentMap[$sc] ?? ($sc === 'ZISWAF' ? 'REGULAR' : 'MOMENTUM');
                    if ($seg === 'REGULAR') {
                        $hasRegular = true;
                        break;
                    }
                }
                if ($hasRegular) {
                    $loyal++;
                } else {
                    $moment++;
                }
            }
        }

        $prospek = max(0, $total - $loyal - $moment);
        $pct     = static fn (int $cnt): float => $total > 0 ? round(($cnt / $total) * 100, 1) : 0.0;

        return [
            'total' => $total,
            'items' => [
                [
                    'key'   => 'loyal',
                    'label' => 'Loyal',
                    'count' => $loyal,
                    'pct'   => $pct($loyal),
                    'desc'  => 'MPZ yang rutin berdonasi pada layanan Reguler (seperti ZISWAF).',
                    'color' => '#22c55e',
                ],
                [
                    'key'   => 'momentum',
                    'label' => 'Momentum',
                    'count' => $moment,
                    'pct'   => $pct($moment),
                    'desc'  => 'MPZ yang berdonasi pada layanan Momentum/Musiman (seperti Ramadan / Qurban).',
                    'color' => '#f59e0b',
                ],
                [
                    'key'   => 'prospek',
                    'label' => 'Prospek',
                    'count' => $prospek,
                    'pct'   => $pct($prospek),
                    'desc'  => 'MPZ aktif yang belum memiliki setoran disetujui pada periode ini.',
                    'color' => '#ef4444',
                ],
            ],
        ];
    }

    /**
     * @param list<int>|null        $allowed
     * @param array<string, string> $filters
     */
    private function applyAnalyticsFilters($builder, ?array $allowed, array $filters): void
    {
        if (is_array($allowed)) {
            $builder->whereIn('d.unit_id', $allowed ?: [0]);
        }
        if ($filters['service'] !== '') {
            $builder->where('d.service_code', $filters['service']);
        }
        if ($filters['category_id'] !== '') {
            $builder->where('u.category_id', (int) $filters['category_id']);
        }
        if (($filters['region_id'] ?? '') !== '') {
            $builder->where('u.region_id', (int) $filters['region_id']);
        }
        if (($filters['channel_id'] ?? '') !== '') {
            $builder->where('u.channel_id', (int) $filters['channel_id']);
        }
        if ($filters['from'] !== '') {
            $builder->where('d.deposit_date >=', $filters['from']);
        }
        if ($filters['until'] !== '') {
            $builder->where('d.deposit_date <=', $filters['until']);
        }
        if ($filters['year'] !== '' && $filters['from'] === '' && $filters['until'] === '') {
            $builder->where('d.deposit_date >=', $filters['year'] . '-01-01');
            $builder->where('d.deposit_date <=', $filters['year'] . '-12-31');
        }
    }
}
