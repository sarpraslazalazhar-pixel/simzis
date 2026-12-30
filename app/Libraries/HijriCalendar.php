<?php

namespace App\Libraries;

use Throwable;

/**
 * Indonesian MABIMS Hijri calendar engine (1300–1630 H / 1882–2203 M) with official
 * Kemenag RI / Sidang Isbat overrides and dynamic database corrections (`hijri_overrides`).
 *
 * Uses integer UTC day indices (`1970-01-01` = 0) so PHP and JS resolve identical dates
 * with zero timezone/DST drift and zero external API dependencies.
 */
final class HijriCalendar
{
    public const TIMEZONE    = 'Asia/Jakarta';
    public const MIN_YEAR    = 1300;
    public const MAX_YEAR    = 1630;
    public const MONTH_COUNT = 3972; // (1630 - 1300 + 1) * 12
    public const BASE_DATE   = '1882-11-13';
    public const BASE_DAY    = -31825; // gmmktime(0, 0, 0, 11, 13, 1882) / 86400

    /** @var list<int> Official Kemenag RI Sidang Isbat months: Ramadan (9), Syawal (10), Dzulhijjah (12). */
    public const ISBAT_MONTHS = [9, 10, 12];

    /**
     * Packed 3971-month hisab kriteria MABIMS length bitmask (bit 0 = 29 days, bit 1 = 30 days).
     */
    private const BITMASK_HEX = '52b6937497a4b6a5ad2b6656b2ad94db25d92bc95d4ada55b2ab6556c9764b72575276956cab5555aa5d52da95d4aea4ed26d555aaab54b6a5752ba93749b54d6aa6d4b5a55d49da2dd25e52ea96d4adaa5b52ba93b49ba4baa5b52d6956b2ad94dd26d92ec55d4aea56b2ad655b49ba4bb25b92ba95b4ab5556a9ad52ea96d4aea574a75555aa9d54daa5b92ba95d4ada4daaab5536a56d2aea2ed16e92ea96d4b5aa5b52ba95d49da4dd25d52d695754b5a56ca6e92ec56e2aea56b2ad955b45ba4dd25d52da95d4ad6556aab58b74575476a574ab6556aaad54da95b8aba95d4ada55aaab5556a9752b695751768b72a75535aa5d52da95d4ae94ed26d52daa6b52b6a5751b64b729752b695754b5a55d45da2dd15e52ea96d4ada55b4ab64bb457a2baa5b52b6556aaad94ea96d8adc55d2aea56d2ad555aa9b54ba9574aba4bb46b5536a9ad4aea8ed26e92f4a75535aaad52da95b52ba8bb25b94da95b4ab5a56d2aea2ed16e4aea96d4b5a55b4ada55b25da2bc95d4ad695b2ab5956ca6d4aec56d2ae956d2ad555aa6d92da95d4aba55d2ad5556a9b54b6a5752769374a75536a9ad52da95b4ada55d26d92daa6b5336a5ad2ae92f49764b725754b5a55d4ada55d25e92dc95d4aea56b4ab555ac9b64b725752b69572ab5956aa6d92dc95d4aea56d2ad555aaab54b6a5752a';

    /** @var array<int, string> */
    public const MONTH_NAMES = [
        1  => 'Muharram',
        2  => 'Safar',
        3  => 'Rabiul Awal',
        4  => 'Rabiul Akhir',
        5  => 'Jumadil Awal',
        6  => 'Jumadil Akhir',
        7  => 'Rajab',
        8  => 'Syaban',
        9  => 'Ramadan',
        10 => 'Syawal',
        11 => "Dzulqa'dah",
        12 => 'Dzulhijjah',
    ];

    /**
     * Historical Sidang Isbat Kemenag RI (1436–1446 H).
     *
     * @var array<string, string>
     */
    private const ISBAT_HISTORY = [
        '1436-9'  => '2015-06-18',
        '1436-10' => '2015-07-17',
        '1437-9'  => '2016-06-06',
        '1437-10' => '2016-07-06',
        '1438-9'  => '2017-05-27',
        '1438-10' => '2017-06-25',
        '1439-9'  => '2018-05-17',
        '1439-10' => '2018-06-15',
        '1440-9'  => '2019-05-06',
        '1440-10' => '2019-06-05',
        '1441-9'  => '2020-04-24',
        '1441-10' => '2020-05-24',
        '1442-9'  => '2021-04-13',
        '1442-10' => '2021-05-13',
        '1443-9'  => '2022-04-03',
        '1443-10' => '2022-05-02',
        '1444-9'  => '2023-03-23',
        '1444-10' => '2023-04-22',
        '1445-9'  => '2024-03-12',
        '1445-10' => '2024-04-10',
        '1446-9'  => '2025-03-01',
        '1446-10' => '2025-03-31',
    ];

    /**
     * Official Kalender Hijriah Indonesia (Kemenag RI) month-starts (1447–1448 H).
     *
     * @var array<string, string>
     */
    private const KEMENAG_OFFICIAL = [
        '1447-1'  => '2025-06-27',
        '1447-2'  => '2025-07-26',
        '1447-3'  => '2025-08-25',
        '1447-4'  => '2025-09-23',
        '1447-5'  => '2025-10-23',
        '1447-6'  => '2025-11-22',
        '1447-7'  => '2025-12-21',
        '1447-8'  => '2026-01-20',
        '1447-9'  => '2026-02-19',
        '1447-10' => '2026-03-21',
        '1447-11' => '2026-04-19',
        '1447-12' => '2026-05-18',
        '1448-1'  => '2026-06-16',
        '1448-2'  => '2026-07-16',
        '1448-3'  => '2026-08-14',
        '1448-4'  => '2026-09-13',
        '1448-5'  => '2026-10-12',
        '1448-6'  => '2026-11-11',
        '1448-7'  => '2026-12-10',
        '1448-8'  => '2027-01-09',
        '1448-9'  => '2027-02-08',
        '1448-10' => '2027-03-10',
    ];

    /** @var list<int>|null */
    private static ?array $baseStarts = null;

    /** @var list<int>|null */
    private static ?array $resolvedStarts = null;

    /** @var list<int>|null */
    private static ?array $officialFlags = null;

    /** @var array<string, string>|null */
    private static ?array $dbOverrideMap = null;

    /** @var array<string, string>|null */
    private static ?array $manualOverrideMap = null;

    private static string $lastSignature = '';

    /**
     * Clear memoized calendar arrays (call after DB override write/delete or in tests).
     */
    public static function resetCache(): void
    {
        self::$resolvedStarts    = null;
        self::$officialFlags     = null;
        self::$dbOverrideMap     = null;
        self::$manualOverrideMap = null;
        self::$lastSignature     = '';
    }

    /**
     * Inject override map directly (e.g. unit tests without DB).
     *
     * @param array<string, string> $overrides 'YYYY-M' => 'YYYY-MM-DD'
     */
    public static function setOverrides(array $overrides): void
    {
        self::$manualOverrideMap = $overrides;
        self::$resolvedStarts    = null;
        self::$officialFlags     = null;
        self::$lastSignature     = '';
    }

    /**
     * Resolve Hijri date details for a YYYY-MM-DD Gregorian date.
     *
     * @return array{
     *     gregorian: string,
     *     hijri_day: int,
     *     hijri_month: int,
     *     hijri_year: int,
     *     hijri_month_name: string,
     *     hijri_label: string,
     *     is_kemenag_exact: bool,
     *     source_label: string,
     *     source_code: string
     * }
     */
    public static function forDate(string $isoDate): array
    {
        $dayNum = self::isoToDayNum($isoDate);
        if ($dayNum === null) {
            $isoDate = self::todayJakarta();
            $dayNum  = self::isoToDayNum($isoDate) ?? 0;
        }

        self::ensureResolved();
        $starts = self::$resolvedStarts ?? [];
        $flags  = self::$officialFlags ?? [];

        if ($starts !== [] && $dayNum >= $starts[0]) {
            $lo = 0;
            $hi = self::MONTH_COUNT - 1;
            while ($lo < $hi) {
                $mid = ($lo + $hi + 1) >> 1;
                if ($starts[$mid] <= $dayNum) {
                    $lo = $mid;
                } else {
                    $hi = $mid - 1;
                }
            }
            $hDay = $dayNum - $starts[$lo] + 1;
            if ($hDay <= 30 && ($lo < self::MONTH_COUNT - 1 || $hDay <= 29)) {
                $hMonth  = ($lo % 12) + 1;
                $hYear   = self::MIN_YEAR + intdiv($lo, 12);
                $isExact = ($flags[$lo] ?? 0) === 1 && ($hDay <= 29 || ($flags[$lo + 1] ?? 0) === 1);
                $name    = self::MONTH_NAMES[$hMonth] ?? '';
                $dbMap   = self::loadDbOverrideMap();
                $key     = "{$hYear}-{$hMonth}";
                $isDb    = isset($dbMap[$key]);

                return [
                    'gregorian'        => $isoDate,
                    'hijri_day'        => $hDay,
                    'hijri_month'      => $hMonth,
                    'hijri_year'       => $hYear,
                    'hijri_month_name' => $name,
                    'hijri_label'      => "{$hDay} {$name} {$hYear} H",
                    'is_kemenag_exact' => $isExact,
                    'source_code'      => $isDb ? 'db' : ($isExact ? 'kemenag' : 'mabims'),
                    'source_label'     => $isDb
                        ? 'Koreksi Sidang Isbat (DB)'
                        : ($isExact ? 'Kalender Pemerintah (Kemenag RI)' : 'Hisab kriteria MABIMS (Kemenag)'),
                ];
            }
        }

        // Fallback outside 1882–2203 M.
        [$hYear, $hMonth, $hDay] = self::tabularIslamicFromDayNum($dayNum);
        $name                    = self::MONTH_NAMES[$hMonth] ?? '';

        return [
            'gregorian'        => $isoDate,
            'hijri_day'        => $hDay,
            'hijri_month'      => $hMonth,
            'hijri_year'       => $hYear,
            'hijri_month_name' => $name,
            'hijri_label'      => "{$hDay} {$name} {$hYear} H",
            'is_kemenag_exact' => false,
            'source_code'      => 'tabular',
            'source_label'     => 'Perkiraan Kalender Hijriah',
        ];
    }

    /**
     * Resolve seasonal service policy for a Gregorian deposit date.
     * - Ramadan (9): default RAMADAN, allowed [RAMADAN, ZISWAF]
     * - Dzulqa'dah (11) & Dzulhijjah (12): default QURBAN, allowed [QURBAN, ZISWAF]
     * - Other months: default ZISWAF, allowed [ZISWAF]
     *
     * @return array{
     *     gregorian: string,
     *     hijri_day: int,
     *     hijri_month: int,
     *     hijri_year: int,
     *     hijri_month_name: string,
     *     hijri_label: string,
     *     is_kemenag_exact: bool,
     *     source_code: string,
     *     source_label: string,
     *     season: string,
     *     default_service: string,
     *     allowed_services: list<string>,
     *     season_note: string
     * }
     */
    public static function seasonForDate(string $isoDate): array
    {
        $info  = self::forDate($isoDate);
        $month = $info['hijri_month'];

        if ($month === 9) {
            return $info + [
                'season'           => 'RAMADAN',
                'default_service'  => 'RAMADAN',
                'allowed_services' => ['RAMADAN', 'ZISWAF'],
                'season_note'      => 'Musim Amaliyah Ramadan: Zakat Fitrah & Fidyah tersedia.',
            ];
        }

        if ($month === 11 || $month === 12) {
            return $info + [
                'season'           => 'QURBAN',
                'default_service'  => 'QURBAN',
                'allowed_services' => ['QURBAN', 'ZISWAF'],
                'season_note'      => "Musim Amaliyah Qurban (Dzulqa'dah & Dzulhijjah): layanan Qurban & ZISWAF tersedia.",
            ];
        }

        return $info + [
            'season'           => 'ZISWAF',
            'default_service'  => 'ZISWAF',
            'allowed_services' => ['ZISWAF'],
            'season_note'      => 'Bulan reguler: hanya layanan ZISWAF (tanpa Zakat Fitrah & Fidyah).',
        ];
    }

    public static function isServiceAllowed(string $service, string $isoDate): bool
    {
        $service = strtoupper(trim($service));
        if (! in_array($service, ['ZISWAF', 'RAMADAN', 'QURBAN'], true)) {
            return $service !== '';
        }
        $season = self::seasonForDate($isoDate);

        return in_array($service, $season['allowed_services'], true);
    }

    public static function baseStartDate(int $hijriYear, int $hijriMonth): ?string
    {
        if ($hijriYear < self::MIN_YEAR || $hijriYear > self::MAX_YEAR || $hijriMonth < 1 || $hijriMonth > 12) {
            return null;
        }
        $base = self::ensureBase();
        $idx  = self::monthIndex($hijriYear, $hijriMonth);

        return isset($base[$idx]) ? self::dayNumToIso($base[$idx]) : null;
    }

    public static function monthStartDate(int $hijriYear, int $hijriMonth): ?string
    {
        if ($hijriYear < self::MIN_YEAR || $hijriYear > self::MAX_YEAR || $hijriMonth < 1 || $hijriMonth > 12) {
            return null;
        }
        self::ensureResolved();
        $idx = self::monthIndex($hijriYear, $hijriMonth);

        return isset(self::$resolvedStarts[$idx]) ? self::dayNumToIso(self::$resolvedStarts[$idx]) : null;
    }

    public static function monthLength(int $hijriYear, int $hijriMonth): ?int
    {
        if ($hijriYear < self::MIN_YEAR || $hijriYear > self::MAX_YEAR || $hijriMonth < 1 || $hijriMonth > 12) {
            return null;
        }
        self::ensureResolved();
        $idx = self::monthIndex($hijriYear, $hijriMonth);
        if ($idx < 0 || $idx >= self::MONTH_COUNT - 1) {
            return null;
        }

        return self::$resolvedStarts[$idx + 1] - self::$resolvedStarts[$idx];
    }

    /**
     * Summary row for a Hijri year covering Ramadan, Syawal, Dzulqa'dah, and Dzulhijjah.
     *
     * @return array{
     *     year: int,
     *     ramadan_start: string,
     *     ramadan_end: string,
     *     ramadan_days: int,
     *     syawal_start: string,
     *     dzulqadah_start: string,
     *     dzulhijjah_start: string,
     *     idul_adha: string,
     *     source_code: string,
     *     source_label: string
     * }
     */
    public static function yearSeasonSummary(int $hijriYear): array
    {
        $ramStart  = self::monthStartDate($hijriYear, 9) ?? '';
        $ramDays   = self::monthLength($hijriYear, 9) ?? 30;
        $ramEnd    = self::addDaysIso($ramStart, $ramDays - 1);
        $syawal    = self::monthStartDate($hijriYear, 10) ?? '';
        $dzulq     = self::monthStartDate($hijriYear, 11) ?? '';
        $dzulh     = self::monthStartDate($hijriYear, 12) ?? '';
        $idulAdha  = self::addDaysIso($dzulh, 9);
        $dbMap     = self::loadDbOverrideMap();
        $hasDb     = isset($dbMap["{$hijriYear}-9"]) || isset($dbMap["{$hijriYear}-10"]) || isset($dbMap["{$hijriYear}-11"]) || isset($dbMap["{$hijriYear}-12"]);
        $hasBuilt  = isset(self::KEMENAG_OFFICIAL["{$hijriYear}-9"]) || isset(self::ISBAT_HISTORY["{$hijriYear}-9"]);
        $code      = $hasDb ? 'db' : ($hasBuilt ? 'kemenag' : 'mabims');

        return [
            'year'             => $hijriYear,
            'ramadan_start'    => $ramStart,
            'ramadan_end'      => $ramEnd,
            'ramadan_days'     => $ramDays,
            'syawal_start'     => $syawal,
            'dzulqadah_start'  => $dzulq,
            'dzulhijjah_start' => $dzulh,
            'idul_adha'        => $idulAdha,
            'source_code'      => $code,
            'source_label'     => $code === 'db' ? 'Koreksi DB' : ($code === 'kemenag' ? 'Resmi Kemenag' : 'Hisab MABIMS'),
        ];
    }

    /**
     * Return the nearest unconfirmed Sidang Isbat month (Ramadan, Syawal, Dzulhijjah)
     * whose expected start is within H-$daysAhead .. H+1 from $isoDate (default: today Jakarta).
     *
     * @return array{
     *     hijri_year: int,
     *     hijri_month: int,
     *     hijri_month_name: string,
     *     expected_start: string,
     *     days_until: int,
     *     label: string,
     *     timing_label: string
     * }|null
     */
    public static function upcomingIsbatReminder(?string $isoDate = null, int $daysAhead = 7): ?array
    {
        $todayIso = ($isoDate !== null && self::isoToDayNum($isoDate) !== null)
            ? $isoDate
            : self::todayJakarta();
        $todayNum = self::isoToDayNum($todayIso);
        if ($todayNum === null) {
            return null;
        }

        $todayHijri = self::forDate($todayIso);
        $dbMap      = self::loadDbOverrideMap();
        $candidates = [];

        for ($hy = max(self::MIN_YEAR, $todayHijri['hijri_year']); $hy <= min(self::MAX_YEAR, $todayHijri['hijri_year'] + 1); $hy++) {
            foreach (self::ISBAT_MONTHS as $hm) {
                $key = "{$hy}-{$hm}";
                if (isset($dbMap[$key])) {
                    continue;
                }
                $startIso = self::monthStartDate($hy, $hm);
                $startNum = $startIso !== null ? self::isoToDayNum($startIso) : null;
                if ($startIso === null || $startNum === null) {
                    continue;
                }
                $diff = $startNum - $todayNum;
                if ($diff >= -1 && $diff <= $daysAhead) {
                    $mName        = self::MONTH_NAMES[$hm] ?? (string) $hm;
                    $timingLabel  = match (true) {
                        $diff > 0   => "H-{$diff}",
                        $diff === 0 => 'hari ini',
                        default     => 'kemarin',
                    };
                    $candidates[] = [
                        'hijri_year'       => $hy,
                        'hijri_month'      => $hm,
                        'hijri_month_name' => $mName,
                        'expected_start'   => $startIso,
                        'days_until'       => $diff,
                        'label'            => "1 {$mName} {$hy} H",
                        'timing_label'     => $timingLabel,
                    ];
                }
            }
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, static fn (array $a, array $b): int => abs($a['days_until']) <=> abs($b['days_until']));

        return $candidates[0];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function dbOverrides(): array
    {
        if (! function_exists('db_connect')) {
            return [];
        }
        try {
            $db = db_connect();
            if (! $db->tableExists('hijri_overrides')) {
                return [];
            }

            return $db->table('hijri_overrides')
                ->orderBy('hijri_year', 'DESC')
                ->orderBy('hijri_month', 'DESC')
                ->get()
                ->getResultArray();
        } catch (Throwable) {
            return [];
        }
    }

    public static function isoToDayNum(string $isoDate): ?int
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $isoDate, $m) !== 1) {
            return null;
        }
        $y = (int) $m[1];
        $mo = (int) $m[2];
        $d = (int) $m[3];
        if (! checkdate($mo, $d, $y)) {
            return null;
        }

        return intdiv(gmmktime(0, 0, 0, $mo, $d, $y), 86400);
    }

    public static function dayNumToIso(int $dayNum): string
    {
        return gmdate('Y-m-d', $dayNum * 86400);
    }

    /**
     * Compact JSON-safe configuration for instant offline client-side MABIMS resolution.
     *
     * @return array{
     *     baseDay: int,
     *     minYear: int,
     *     monthCount: int,
     *     bitmask: string,
     *     overrides: array<string, string>,
     *     dbOverrides: array<string, string>,
     *     monthNames: array<int, string>,
     *     serviceLabels: array<string, string>
     * }
     */
    public static function clientConfig(): array
    {
        $dbMap = self::loadDbOverrideMap();

        return [
            'baseDay'       => self::BASE_DAY,
            'minYear'       => self::MIN_YEAR,
            'monthCount'    => self::MONTH_COUNT,
            'bitmask'       => self::BITMASK_HEX,
            'overrides'     => self::mergedOverrides(),
            'dbOverrides'   => $dbMap,
            'monthNames'    => self::MONTH_NAMES,
            'serviceLabels' => CollectionPolicy::serviceLabels(false),
            'seasonalCodes' => ['RAMADAN', 'QURBAN'],
        ];
    }

    private static function addDaysIso(string $isoDate, int $days): string
    {
        $num = self::isoToDayNum($isoDate);

        return $num === null ? '' : self::dayNumToIso($num + $days);
    }

    private static function monthIndex(int $hijriYear, int $hijriMonth): int
    {
        return ($hijriYear - self::MIN_YEAR) * 12 + ($hijriMonth - 1);
    }

    private static function todayJakarta(): string
    {
        return (new \DateTimeImmutable('today', new \DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
    }

    /**
     * @return list<int>
     */
    private static function ensureBase(): array
    {
        if (self::$baseStarts !== null) {
            return self::$baseStarts;
        }
        $starts    = array_fill(0, self::MONTH_COUNT, 0);
        $starts[0] = self::BASE_DAY;
        $hex       = self::BITMASK_HEX;
        for ($i = 0; $i < self::MONTH_COUNT - 1; $i++) {
            $nibble = hexdec($hex[$i >> 2] ?? '0');
            $bit    = ($nibble >> (3 - ($i & 3))) & 1;
            $starts[$i + 1] = $starts[$i] + 29 + $bit;
        }
        self::$baseStarts = $starts;

        return $starts;
    }

    /**
     * @return array<string, string>
     */
    private static function loadDbOverrideMap(): array
    {
        if (self::$manualOverrideMap !== null) {
            return self::$manualOverrideMap;
        }
        if (self::$dbOverrideMap !== null) {
            return self::$dbOverrideMap;
        }
        $map = [];
        foreach (self::dbOverrides() as $row) {
            $y  = (int) ($row['hijri_year'] ?? 0);
            $m  = (int) ($row['hijri_month'] ?? 0);
            $sd = trim((string) ($row['start_date'] ?? ''));
            if ($y >= self::MIN_YEAR && $y <= self::MAX_YEAR && $m >= 1 && $m <= 12 && self::isoToDayNum($sd) !== null) {
                $map["{$y}-{$m}"] = $sd;
            }
        }
        self::$dbOverrideMap = $map;

        return $map;
    }

    /**
     * @return array<string, string>
     */
    private static function mergedOverrides(): array
    {
        $merged = self::ISBAT_HISTORY;
        foreach (self::KEMENAG_OFFICIAL as $k => $v) {
            $merged[$k] = $v;
        }
        foreach (self::loadDbOverrideMap() as $k => $v) {
            $merged[$k] = $v;
        }
        ksort($merged);

        return $merged;
    }

    private static function ensureResolved(): void
    {
        $merged = self::ISBAT_HISTORY;
        foreach (self::KEMENAG_OFFICIAL as $k => $v) {
            $merged[$k] = $v;
        }
        foreach (self::loadDbOverrideMap() as $k => $v) {
            $merged[$k] = $v;
        }
        ksort($merged);
        $sig = json_encode($merged) ?: '';
        if (self::$resolvedStarts !== null && self::$lastSignature === $sig) {
            return;
        }
        self::$lastSignature = $sig;

        $base   = self::ensureBase();
        $starts = $base;
        $flags  = array_fill(0, self::MONTH_COUNT, 0);

        foreach ($merged as $key => $iso) {
            if (preg_match('/^(\d{3,4})-(\d{1,2})$/D', $key, $km) !== 1) {
                continue;
            }
            $hy     = (int) $km[1];
            $hm     = (int) $km[2];
            $dayNum = self::isoToDayNum($iso);
            if ($hm < 1 || $hm > 12 || $dayNum === null) {
                continue;
            }
            $idx = self::monthIndex($hy, $hm);
            if ($idx < 0 || $idx >= self::MONTH_COUNT) {
                continue;
            }
            // Match SIHAT Kemenag guardrail: ignore overrides more than ±2 days from hisab MABIMS.
            if (abs($dayNum - $base[$idx]) > 2) {
                continue;
            }
            $starts[$idx] = $dayNum;
            $flags[$idx]  = 1;
        }

        // Propagate forward & backward so every Hijri month strictly stays 29 or 30 days.
        for ($i = 1; $i < self::MONTH_COUNT; $i++) {
            if ($flags[$i] === 1) {
                continue;
            }
            $diff = $starts[$i] - $starts[$i - 1];
            if ($diff < 29) {
                $starts[$i] = $starts[$i - 1] + 29;
            } elseif ($diff > 30) {
                $starts[$i] = $starts[$i - 1] + 30;
            }
        }
        for ($i = self::MONTH_COUNT - 2; $i >= 0; $i--) {
            if ($flags[$i] === 1) {
                continue;
            }
            $diff = $starts[$i + 1] - $starts[$i];
            if ($diff < 29) {
                $starts[$i] = $starts[$i + 1] - 29;
            } elseif ($diff > 30) {
                $starts[$i] = $starts[$i + 1] - 30;
            }
        }

        self::$resolvedStarts = $starts;
        self::$officialFlags  = $flags;
    }

    /**
     * Pure-PHP fallback outside 1882–2203 M.
     *
     * @return array{0: int, 1: int, 2: int} [year, month, day]
     */
    private static function tabularIslamicFromDayNum(int $dayNum): array
    {
        $jd = $dayNum + 2440588;
        $l  = $jd - 1948440 + 10632;
        $n  = intdiv($l - 1, 10631);
        $l  = $l - 10631 * $n + 354;
        $j  = (intdiv(10985 - $l, 5316)) * (intdiv(50 * $l, 17719))
            + (intdiv($l, 5670)) * (intdiv(43 * $l, 15238));
        $l  = $l - (intdiv(30 - $j, 15)) * (intdiv(17719 * $j, 50))
            - (intdiv($j, 16)) * (intdiv(15238 * $j, 43)) + 29;
        $hm = intdiv(24 * $l, 709);
        $hd = $l - intdiv(709 * $hm, 24);
        $hy = 30 * $n + $j - 30;

        return [$hy, $hm, $hd];
    }
}
