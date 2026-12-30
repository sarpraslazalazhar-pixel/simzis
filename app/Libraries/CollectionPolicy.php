<?php

namespace App\Libraries;

use InvalidArgumentException;

final class CollectionPolicy
{
    public const SERVICES = ['ZISWAF' => 'ZISWAF', 'RAMADAN' => 'Amaliyah Ramadan', 'QURBAN' => 'Amaliyah Qurban'];
    public const ANIMALS  = ['KAMBING' => 'Kambing/Domba', 'SAPI' => 'Sapi'];
    public const STATUS   = [
        'SUBMITTED' => 'Menunggu Verifikasi',
        'REVISION'  => 'Revisi',
        'REJECTED'  => 'Ditolak',
        'APPROVED'  => 'Disetujui',
        'CANCELLED' => 'Dibatalkan',
    ];
    public const REFUND_STATUS = [
        'NOT_READY'      => 'Belum Masuk Antrean',
        'PENDING_REFUND' => 'Menunggu Pengembalian',
        'REFUNDED'       => 'Sudah Dikembalikan',
        'NO_REFUND'      => 'Tidak Ada Pengembalian',
    ];
    public const MAX_RP = 99999999999999;

    /**
     * Default % Dikelola LAZ in integer basis points (10000 bps = 100%) per PRD §6.10.4.
     */
    public const DEFAULT_BPS = [
        'ZAKAT_FITRAH'    => 0,
        'ZAKAT_MAAL'      => 1250,
        'INFAQ'           => 2000,
        'INFAQ_KHUSUS'    => 0,
        'FIDYAH'          => 10000,
        'WAKAF_UMUM'      => 10000,
        'WAKAF_KHUSUS'    => 10000,
        'KEBENCANAAN_NAS' => 10000,
        'KEBENCANAAN_INT' => 10000,
        'KAMBING'         => 1000,
        'SAPI'            => 1000,
    ];

    public static function defaultBps(string $itemCode, string $channel = 'REGULAR'): int
    {
        if ($channel === 'LAZ') {
            return 10000;
        }

        $code = strtoupper($itemCode);
        $db   = db_connect();
        if ($db->tableExists('akad_items')) {
            $row = $db->table('akad_items')
                ->select('default_laz_bps')
                ->where('code', $code)
                ->get(1)
                ->getRowArray();
            if ($row !== null) {
                return (int) $row['default_laz_bps'];
            }
        }

        return self::DEFAULT_BPS[$code] ?? 0;
    }

    public static function itemIdByCode(string $itemCode): ?int
    {
        $db = db_connect();
        if (! $db->tableExists('akad_items')) {
            return null;
        }
        $row = $db->table('akad_items')
            ->select('id')
            ->where('code', strtoupper($itemCode))
            ->get(1)
            ->getRowArray();

        return $row !== null ? (int) $row['id'] : null;
    }

    /**
     * All registered services from DB (ordered by sort_order, id), with static fallback.
     *
     * @return list<array<string, mixed>>
     */
    public static function allServices(bool $activeOnly = false): array
    {
        $db = db_connect();
        if ($db->tableExists('services')) {
            $q = $db->table('services')->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC');
            if ($activeOnly) {
                $q->where('is_active', 1);
            }
            $rows = $q->get()->getResultArray();
            if ($rows !== [] || $activeOnly) {
                return $rows;
            }
        }

        $out = [];
        $ord = 10;
        foreach (self::SERVICES as $code => $name) {
            $out[] = [
                'id'           => 0,
                'code'         => $code,
                'name'         => $name,
                'description'  => null,
                'segment_type' => $code === 'ZISWAF' ? 'REGULAR' : 'MOMENTUM',
                'is_system'    => 1,
                'is_active'    => 1,
                'sort_order'   => $ord,
            ];
            $ord += 10;
        }

        return $out;
    }

    /**
     * Dynamic code => name map of services from DB.
     *
     * @return array<string, string>
     */
    public static function serviceLabels(bool $activeOnly = false): array
    {
        $out = [];
        foreach (self::allServices($activeOnly) as $svc) {
            $code = strtoupper(trim((string) ($svc['code'] ?? '')));
            if ($code !== '') {
                $name = trim((string) ($svc['name'] ?? ''));
                $out[$code] = $name !== '' ? $name : (self::SERVICES[$code] ?? $code);
            }
        }

        return $out !== [] || $activeOnly ? $out : self::SERVICES;
    }

    public static function serviceLabel(string $code): string
    {
        $norm   = strtoupper(trim($code));
        $labels = self::serviceLabels(false);

        return $labels[$norm] ?? self::SERVICES[$norm] ?? $code;
    }

    /**
     * Map service code => segment_type ('REGULAR' | 'MOMENTUM') for Dashboard Loyal/Momentum classification.
     *
     * @return array<string, string>
     */
    public static function serviceSegmentMap(): array
    {
        $out = [];
        foreach (self::allServices(false) as $svc) {
            $code = strtoupper(trim((string) ($svc['code'] ?? '')));
            if ($code === '') {
                continue;
            }
            $seg = strtoupper(trim((string) ($svc['segment_type'] ?? '')));
            if (! in_array($seg, ['REGULAR', 'MOMENTUM'], true)) {
                $seg = $code === 'ZISWAF' ? 'REGULAR' : 'MOMENTUM';
            }
            $out[$code] = $seg;
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    public static function items(string $service): array
    {
        $service   = strtoupper(trim($service));
        $allLabels = self::serviceLabels(false);
        if (! isset($allLabels[$service])) {
            throw new InvalidArgumentException('Layanan tidak tersedia.');
        }

        $db = db_connect();
        if ($db->tableExists('akad_items') && $db->tableExists('service_akad_items') && $db->tableExists('services')) {
            $svcRow = $db->table('services')->select('id')->where('code', $service)->get(1)->getRowArray();
            if ($svcRow !== null) {
                $rows = $db->table('service_akad_items sai')
                    ->select('ai.code, ai.name')
                    ->join('akad_items ai', 'ai.id = sai.akad_item_id')
                    ->where('sai.service_id', (int) $svcRow['id'])
                    ->where('ai.is_active', 1)
                    ->orderBy('ai.sort_order', 'ASC')
                    ->orderBy('ai.name', 'ASC')
                    ->get()
                    ->getResultArray();
                $out = [];
                foreach ($rows as $r) {
                    $out[(string) $r['code']] = (string) $r['name'];
                }
                if ($out !== [] || ! isset(self::SERVICES[$service])) {
                    return $out;
                }
            }
        }

        if ($db->tableExists('akad_items')) {
            $scopes = match ($service) {
                'QURBAN'  => ['QURBAN'],
                'RAMADAN' => ['ALL', 'RAMADAN'],
                'ZISWAF'  => ['ALL', 'ZISWAF'],
                default   => [$service],
            };
            $rows = $db->table('akad_items')
                ->select('code, name')
                ->where('is_active', 1)
                ->whereIn('service_code', $scopes)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('name', 'ASC')
                ->get()
                ->getResultArray();
            if ($rows !== []) {
                $out = [];
                foreach ($rows as $r) {
                    $out[(string) $r['code']] = (string) $r['name'];
                }

                return $out;
            }
        }

        $regular = [
            'ZAKAT_MAAL'      => 'Zakat Maal',
            'INFAQ'           => 'Infaq',
            'INFAQ_KHUSUS'    => 'Infaq Khusus',
            'WAKAF_UMUM'      => 'Wakaf Umum',
            'WAKAF_KHUSUS'    => 'Wakaf Khusus',
            'KEBENCANAAN_NAS' => 'Kebencanaan (Nasional)',
            'KEBENCANAAN_INT' => 'Kebencanaan (Internasional)',
        ];

        return match ($service) {
            'ZISWAF'  => $regular,
            'RAMADAN' => ['ZAKAT_FITRAH' => 'Zakat Fitrah'] + $regular + ['FIDYAH' => 'Fidyah'],
            'QURBAN'  => self::ANIMALS,
            default   => [],
        };
    }

    /**
     * @return list<array{group_code: string, group_label: string, items: list<array{code: string, name: string, default_laz_bps: int}>}>
     */
    public static function itemsGrouped(string $service): array
    {
        $service   = strtoupper(trim($service));
        $allLabels = self::serviceLabels(false);
        if (! isset($allLabels[$service])) {
            throw new InvalidArgumentException('Layanan tidak tersedia.');
        }

        $groupLabels = [
            'ZAKAT'       => 'Zakat',
            'INFAK'       => 'Infak',
            'WAKAF'       => 'Wakaf',
            'KEMANUSIAAN' => 'Kemanusiaan',
            'QURBAN'      => 'Qurban',
        ];

        $db   = db_connect();
        $rows = [];
        if ($db->tableExists('akad_items') && $db->tableExists('service_akad_items') && $db->tableExists('services')) {
            $svcRow = $db->table('services')->select('id')->where('code', $service)->get(1)->getRowArray();
            if ($svcRow !== null) {
                $rows = $db->table('service_akad_items sai')
                    ->select('ai.code, ai.name, ai.group_code, ai.default_laz_bps')
                    ->join('akad_items ai', 'ai.id = sai.akad_item_id')
                    ->where('sai.service_id', (int) $svcRow['id'])
                    ->where('ai.is_active', 1)
                    ->orderBy('ai.sort_order', 'ASC')
                    ->orderBy('ai.name', 'ASC')
                    ->get()
                    ->getResultArray();
                if ($rows === [] && ! isset(self::SERVICES[$service])) {
                    return [];
                }
            }
        }

        if ($rows === [] && $db->tableExists('akad_items')) {
            $scopes = match ($service) {
                'QURBAN'  => ['QURBAN'],
                'RAMADAN' => ['ALL', 'RAMADAN'],
                'ZISWAF'  => ['ALL', 'ZISWAF'],
                default   => [$service],
            };
            $rows = $db->table('akad_items')
                ->select('code, name, group_code, default_laz_bps')
                ->where('is_active', 1)
                ->whereIn('service_code', $scopes)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('name', 'ASC')
                ->get()
                ->getResultArray();
        }

        if ($rows !== []) {
            $buckets = [];
            foreach ($rows as $r) {
                $gc = strtoupper((string) ($r['group_code'] ?? 'INFAK'));
                if (! isset($buckets[$gc])) {
                    $buckets[$gc] = [
                        'group_code'  => $gc,
                        'group_label' => $groupLabels[$gc] ?? ucfirst(strtolower($gc)),
                        'items'       => [],
                    ];
                }
                $buckets[$gc]['items'][] = [
                    'code'            => (string) $r['code'],
                    'name'            => (string) $r['name'],
                    'default_laz_bps' => (int) ($r['default_laz_bps'] ?? 0),
                ];
            }

            return array_values($buckets);
        }

        $items = self::items($service);
        if ($items === []) {
            return [];
        }
        $list = [];
        foreach ($items as $code => $name) {
            $list[] = [
                'code'            => $code,
                'name'            => $name,
                'default_laz_bps' => self::DEFAULT_BPS[$code] ?? 0,
            ];
        }

        return [[
            'group_code'  => $service === 'QURBAN' ? 'QURBAN' : 'LAINNYA',
            'group_label' => self::serviceLabel($service),
            'items'       => $list,
        ]];
    }

    /**
     * @return array<string, string>
     */
    public static function activeServices(): array
    {
        return self::serviceLabels(true);
    }

    /**
     * Kept for legacy Program / Perjanjian pages.
     *
     * @return array{id: ?int, effective_from: ?string, allow_local: bool, rates: array<string, int>}
     */
    public static function agreement(int $unit, string $service, string $date): array
    {
        $db      = db_connect();
        $version = $db->table('mpz_agreements')
            ->where(['unit_id' => $unit, 'service_code' => $service])
            ->where('effective_from <=', $date)
            ->orderBy('effective_from', 'DESC')
            ->orderBy('id', 'DESC')
            ->get(1)
            ->getRowArray();
        if (! $version) {
            return ['id' => null, 'effective_from' => null, 'allow_local' => false, 'rates' => []];
        }
        $rates = $db->table('agreement_rates')->where('agreement_id', $version['id'])->get()->getResultArray();

        return [
            'id'             => (int) $version['id'],
            'effective_from' => $version['effective_from'],
            'allow_local'    => (bool) $version['allow_local'],
            'rates'          => array_map('intval', array_column($rates, 'bps', 'item_code')),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function accounts(int $unit, bool $verifiedOnly = false): array
    {
        $q = db_connect()->table('mpz_bank_accounts')
            ->select('id, bank_name, account_number_last4, account_holder, verification_status')
            ->where(['unit_id' => $unit, 'is_active' => 1]);
        if ($verifiedOnly) {
            $q->where('verification_status', 'VERIFIED');
        } else {
            $q->whereIn('verification_status', ['VERIFIED', 'PENDING']);
        }

        return $q->orderBy('is_primary', 'DESC')->get()->getResultArray();
    }

    public static function amount(mixed $input, int $limit = self::MAX_RP): int
    {
        if (is_string($input)) {
            $input = str_replace(['.', ' '], '', trim($input));
        }
        if ($input === '' || $input === null) {
            return 0;
        }
        if ((! is_string($input) && ! is_int($input)) || ! ctype_digit((string) $input) || (int) $input > $limit) {
            throw new InvalidArgumentException('Periksa nominal dan jumlah. Gunakan bilangan bulat dalam batas yang tersedia.');
        }

        return (int) $input;
    }

    /**
     * Parse human percentage input (e.g. "12,5", "12.5", "20", "0", "100") to integer basis points 0..10000.
     */
    public static function parsePercentToBps(mixed $raw): int
    {
        if (! is_string($raw) && ! is_int($raw) && ! is_float($raw)) {
            throw new InvalidArgumentException('Persentase tidak valid.');
        }
        $clean = str_replace(['%', ' '], '', trim((string) $raw));
        $clean = str_replace(',', '.', $clean);
        if ($clean === '' || ! preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $clean)) {
            throw new InvalidArgumentException('Format persentase tidak valid (0–100, maks. 2 desimal).');
        }
        $parts = explode('.', $clean, 2);
        $bps   = ((int) $parts[0] * 100) + (int) str_pad($parts[1] ?? '', 2, '0');
        if ($bps < 0 || $bps > 10000) {
            throw new InvalidArgumentException('Persentase harus di antara 0% sampai 100%.');
        }

        return $bps;
    }

    /**
     * Parse Stage 1 repeatable line items (supports new dynamic row list AND legacy keyed map).
     * Never assigns or enforces LAZ percentages during Stage 1 input.
     *
     * @param array<int|string, mixed> $input
     *
     * @return list<array<string, mixed>>
     */
    public static function lines(string $service, string $channel, array $input): array
    {
        if (! $input || count($input) > 100 || ! in_array($channel, $service === 'QURBAN' ? ['LAZ', 'MPZ'] : ['REGULAR'], true)) {
            throw new InvalidArgumentException('Pilih jalur yang sesuai dan lengkapi rincian setoran.');
        }

        $items = self::items($service);
        $lines = [];

        // Detect repeatable row array format: items[0][code|catalog_id]
        $first = reset($input);
        $isRowList = is_array($first) && (
            array_key_exists('code', $first)
            || array_key_exists('catalog_id', $first)
            || array_key_exists('amount', $first)
            || array_key_exists('description', $first)
            || array_key_exists('campaign_id', $first)
        );

        if ($isRowList) {
            foreach ($input as $raw) {
                if (! is_array($raw)) {
                    throw new InvalidArgumentException('Baris rincian tidak valid.');
                }
                $desc = trim((string) ($raw['description'] ?? ''));
                if (mb_strlen($desc) > 255) {
                    $desc = mb_substr($desc, 0, 255);
                }
                $lineCampaignId = self::amount($raw['campaign_id'] ?? '', 999999999);
                $lineCampaignId = $lineCampaignId > 0 ? $lineCampaignId : null;

                $catalogId = null;
                if ($channel === 'LAZ') {
                    $catId = self::amount($raw['catalog_id'] ?? '', 999999999);
                    if ($catId <= 0) {
                        continue;
                    }
                    $item = db_connect()->table('qurban_catalog')->where(['id' => $catId, 'is_active' => 1])->get()->getRowArray();
                    if (! $item) {
                        throw new InvalidArgumentException('Pilihan katalog Qurban tidak ditemukan atau sudah nonaktif.');
                    }
                    $code      = (string) $item['animal'];
                    $name      = implode(' · ', [$items[$code] ?? $code, $item['zone'], $item['variant'], $item['unit_label']]);
                    $catalogId = $catId;
                    $price     = (int) $item['price_rp'];
                    $qty       = self::amount($raw['qty'] ?? '', 99999);
                    if ($qty <= 0) {
                        throw new InvalidArgumentException('Jumlah item katalog minimal satu.');
                    }
                } elseif ($channel === 'MPZ') {
                    $code = strtoupper(trim((string) ($raw['code'] ?? '')));
                    if ($code === '') {
                        continue;
                    }
                    if (! isset($items[$code])) {
                        throw new InvalidArgumentException('Jenis hewan Qurban tidak valid.');
                    }
                    $name  = $items[$code];
                    $qty   = self::amount($raw['qty'] ?? '', 99999);
                    $price = self::amount($raw['price'] ?? '');
                    if (($qty > 0) !== ($price > 0)) {
                        throw new InvalidArgumentException('Lengkapi harga per ekor dan jumlah ekor.');
                    }
                    if ($price === 0) {
                        continue;
                    }
                } else {
                    $code = strtoupper(trim((string) ($raw['code'] ?? '')));
                    if ($code === '') {
                        continue;
                    }
                    if (! isset($items[$code])) {
                        throw new InvalidArgumentException('Jenis akad tidak sesuai dengan layanan yang dipilih.');
                    }
                    $name  = $items[$code];
                    $price = self::amount($raw['amount'] ?? '');
                    $qty   = 1;
                    if ($price === 0) {
                        continue;
                    }
                }

                if ($price > intdiv(self::MAX_RP, $qty)) {
                    throw new InvalidArgumentException('Subtotal melebihi batas nominal.');
                }

                $lines[] = [
                    'item_code'   => $code,
                    'item_name'   => $name,
                    'description' => $desc !== '' ? $desc : null,
                    'campaign_id' => $lineCampaignId,
                    'catalog_id'  => $catalogId,
                    'price_rp'    => $price,
                    'quantity'    => $qty,
                    'amount_rp'   => $price * $qty,
                    'default_bps' => self::defaultBps($code, $channel),
                ];
            }
        } else {
            // Backward-compatible keyed format (e.g. ['INFAQ' => '1000000']).
            foreach ($input as $key => $raw) {
                $catalogId = null;
                if ($channel === 'LAZ') {
                    if (! is_int($key) || ! is_array($raw)) {
                        throw new InvalidArgumentException('Pilihan katalog tidak valid.');
                    }
                    $item = db_connect()->table('qurban_catalog')->where(['id' => $key, 'is_active' => 1])->get()->getRowArray();
                    if (! $item || (isset($raw['price']) && (string) $item['price_rp'] !== (string) $raw['price'])) {
                        throw new InvalidArgumentException('Katalog berubah. Periksa kembali harga dan pilihan Qurban.');
                    }
                    $code      = (string) $item['animal'];
                    $name      = implode(' · ', [$items[$code], $item['zone'], $item['variant'], $item['unit_label']]);
                    $catalogId = $key;
                    $price     = (int) $item['price_rp'];
                    $qty       = self::amount($raw['qty'] ?? '', 99999);
                    if (! $qty) {
                        throw new InvalidArgumentException('Jumlah item katalog minimal satu.');
                    }
                } else {
                    if (! isset($items[$key])) {
                        throw new InvalidArgumentException('Rincian tidak sesuai layanan.');
                    }
                    $code = $key;
                    $name = $items[$key];
                    if ($channel === 'MPZ') {
                        if (! is_array($raw)) {
                            throw new InvalidArgumentException('Rincian hewan tidak valid.');
                        }
                        $qty   = self::amount($raw['qty'] ?? '', 99999);
                        $price = self::amount($raw['price'] ?? '');
                        if (($qty > 0) !== ($price > 0)) {
                            throw new InvalidArgumentException('Lengkapi harga dan jumlah hewan.');
                        }
                    } else {
                        $price = self::amount($raw);
                        $qty   = 1;
                    }
                }
                if (! $price) {
                    continue;
                }
                if ($price > intdiv(self::MAX_RP, $qty)) {
                    throw new InvalidArgumentException('Subtotal melebihi batas nominal.');
                }
                $lines[] = [
                    'item_code'   => $code,
                    'item_name'   => $name,
                    'description' => null,
                    'catalog_id'  => $catalogId,
                    'price_rp'    => $price,
                    'quantity'    => $qty,
                    'amount_rp'   => $price * $qty,
                    'default_bps' => self::defaultBps($code, $channel),
                ];
            }
        }

        if (! $lines || array_sum(array_column($lines, 'amount_rp')) > self::MAX_RP) {
            throw new InvalidArgumentException('Total setoran harus antara Rp1 dan Rp99.999.999.999.999.');
        }

        return $lines;
    }

    /**
     * Estimate LAZ / return split using PRD default bps (or custom override map by line ID).
     *
     * @param list<array<string, mixed>> $lines
     * @param array<int, int>            $bpsOverrides line_id => bps
     *
     * @return array{lines: list<array<string, mixed>>, totals: array{amount_rp: int, laz_rp: int, return_rp: int}}
     */
    public static function estimate(array $lines, string $channel, array $bpsOverrides = []): array
    {
        $amount = 0;
        $laz    = 0;

        foreach ($lines as &$line) {
            $rp     = (int) $line['amount_rp'];
            $lineId = (int) ($line['id'] ?? 0);
            $defBps = isset($line['default_bps']) && $line['default_bps'] !== null
                ? (int) $line['default_bps']
                : self::defaultBps((string) $line['item_code'], $channel);
            $bps    = $channel === 'LAZ' ? 10000 : ($bpsOverrides[$lineId] ?? $defBps);
            $lazRp  = FinancialCalculator::roundHalfUp($rp, $bps);
            $retRp  = $rp - $lazRp;

            $line['default_bps'] = $defBps;
            $line['bps']         = $bps;
            $line['laz_rp']      = $lazRp;
            $line['return_rp']   = $retRp;
            $amount += $rp;
            $laz += $lazRp;
        }
        unset($line);

        return [
            'lines'  => $lines,
            'totals' => [
                'amount_rp' => $amount,
                'laz_rp'    => $laz,
                'return_rp' => $amount - $laz,
            ],
        ];
    }

    /**
     * Kept for legacy agreement calculation compatibility.
     */
    public static function calculate(array $lines, string $channel, array $agreement): array
    {
        if ($channel === 'MPZ' && ! ($agreement['allow_local'] ?? false)) {
            throw new InvalidArgumentException('Perjanjian belum mengizinkan Qurban melalui MPZ.');
        }
        $amount   = 0;
        $laz      = 0;
        $complete = true;
        foreach ($lines as &$line) {
            $rp  = (int) $line['amount_rp'];
            $bps = $channel === 'LAZ' ? 10000 : ($agreement['rates'][$line['item_code']] ?? null);
            $line['bps']       = $bps;
            $line['laz_rp']    = $bps === null ? null : FinancialCalculator::roundHalfUp($rp, $bps);
            $line['return_rp'] = $bps === null ? null : $rp - $line['laz_rp'];
            $complete          = $complete && $bps !== null;
            $amount += $rp;
            $laz += $line['laz_rp'] ?? 0;
        }
        unset($line);

        return [
            'lines'  => $lines,
            'totals' => [
                'agreement_id' => $channel === 'LAZ' ? null : ($agreement['id'] ?? null),
                'amount_rp'    => $amount,
                'laz_rp'       => $complete ? $laz : null,
                'return_rp'    => $complete ? $amount - $laz : null,
            ],
        ];
    }
}
