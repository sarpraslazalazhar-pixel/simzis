<?php

namespace App\Libraries;

use InvalidArgumentException;

/**
 * Deterministic basis-point calculator matching PRD section 6.4 (H = L + K).
 * Uses integer math with half-up rounding: 10000 bps = 100.00%, 1250 bps = 12.50%.
 */
class FinancialCalculator
{
    public const MAX_BPS = 10000;

    public static function roundHalfUp(int $amountRp, int $bps): int
    {
        if ($amountRp < 0) {
            throw new InvalidArgumentException('Nominal rupiah tidak boleh negatif.');
        }
        if ($bps < 0 || $bps > self::MAX_BPS) {
            throw new InvalidArgumentException('Tarif basis poin harus di antara 0 dan 10000.');
        }

        return intdiv(($amountRp * $bps) + 5000, self::MAX_BPS);
    }

    /**
     * @param list<array{amount_rp: int, bps: int}> $items
     * @return array{total_himpun: int, dikelola_laz: int, dikembalikan: int, lines: list<array{amount_rp: int, bps: int, laz_rp: int, return_rp: int}>}
     */
    public static function calculateBreakdown(array $items): array
    {
        $totalH = 0;
        $totalL = 0;
        $lines  = [];

        foreach ($items as $item) {
            $amount = (int) ($item['amount_rp'] ?? 0);
            $bps    = (int) ($item['bps'] ?? 0);
            $laz    = self::roundHalfUp($amount, $bps);
            $ret    = $amount - $laz;

            $totalH += $amount;
            $totalL += $laz;

            $lines[] = [
                'amount_rp' => $amount,
                'bps'       => $bps,
                'laz_rp'    => $laz,
                'return_rp' => $ret,
            ];
        }

        return [
            'total_himpun' => $totalH,
            'dikelola_laz' => $totalL,
            'dikembalikan' => $totalH - $totalL,
            'lines'        => $lines,
        ];
    }

    public static function formatBpsPercent(int $bps): string
    {
        $percent = $bps / 100;
        return rtrim(rtrim(number_format($percent, 2, ',', '.'), '0'), ',') . '%';
    }

    public static function formatBpsInput(int $bps): string
    {
        $percent = $bps / 100;
        return rtrim(rtrim(number_format($percent, 2, ',', ''), '0'), ',');
    }

    /**
     * Parse a percentage string ("12,5", "12.5", "100%") into integer basis points (0..10000).
     */
    public static function parsePercentToBps(string $raw): ?int
    {
        $normalized = trim(str_replace(['%', ' '], '', $raw));
        if ($normalized === '') {
            return null;
        }
        $normalized = str_replace(',', '.', $normalized);
        if (! preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $normalized)) {
            return null;
        }
        $parts = explode('.', $normalized);
        $whole = (int) $parts[0];
        $frac  = isset($parts[1]) ? (int) str_pad($parts[1], 2, '0', STR_PAD_RIGHT) : 0;
        $bps   = ($whole * 100) + $frac;

        if ($bps < 0 || $bps > self::MAX_BPS) {
            return null;
        }

        return $bps;
    }
}
