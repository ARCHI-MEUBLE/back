<?php

declare(strict_types=1);

namespace App\Domain\Invoice;

final class InvoiceAmounts
{
    public static function money(mixed $value): float
    {
        return is_numeric($value) ? round((float) $value, 2) : 0.0;
    }

    public static function split(float $ttc, float $rate): array
    {
        $ttc = round($ttc, 2);
        $ht = $rate > 0 ? round($ttc / (1 + $rate / 100), 2) : $ttc;
        return ['ht' => $ht, 'vat' => round($ttc - $ht, 2), 'ttc' => $ttc];
    }

    public static function line(string $designation, int $quantity, float $unitTtc, ?float $totalTtc, float $rate): array
    {
        $quantity = max(1, $quantity);
        $total = $totalTtc ?? round($unitTtc * $quantity, 2);
        $unitHt = $rate > 0 ? round($unitTtc / (1 + $rate / 100), 2) : round($unitTtc, 2);
        $split = self::split($total, $rate);
        return [
            'designation' => $designation,
            'quantity' => $quantity,
            'unit_ht' => $unitHt,
            'unit_ttc' => round($unitTtc, 2),
            'vat_rate' => $rate,
            'total_ht' => $split['ht'],
            'total_ttc' => $split['ttc'],
        ];
    }

    public static function format(float $amount): string
    {
        return number_format($amount, 2, ',', ' ') . ' €';
    }

    public static function rate(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2, ',', ''), '0'), ',') . ' %';
    }
}
