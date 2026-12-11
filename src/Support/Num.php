<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Support;

/**
 * Utilità numeriche. Gli importi FatturaPA hanno al massimo 8 decimali e le
 * tolleranze SdI sono >= 0,01: la precisione dei float è più che sufficiente.
 */
final class Num
{
    private const EPSILON = 1e-9;

    public static function parse(?string $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return is_numeric($value) ? (float) $value : null;
    }

    public static function isZero(?float $value): bool
    {
        return $value !== null && abs($value) < self::EPSILON;
    }

    public static function within(float $actual, float $expected, float $tolerance): bool
    {
        return abs($actual - $expected) <= $tolerance + self::EPSILON;
    }

    /** Chiave stabile per raggruppare aliquote ("22", "22.0", "22.00" => "22.00"). */
    public static function rateKey(float $rate): string
    {
        return number_format($rate, 2, '.', '');
    }

    public static function format(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
