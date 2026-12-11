<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Support;

/**
 * Controlli formali (offline) su partita IVA e codice fiscale italiani.
 * Lo SdI verifica anche l'esistenza in Anagrafe Tributaria: questo non è
 * possibile offline, ma un codice formalmente errato verrebbe sicuramente scartato.
 */
final class TaxCode
{
    private const CF_ODD = [
        '0' => 1, '1' => 0, '2' => 5, '3' => 7, '4' => 9, '5' => 13, '6' => 15, '7' => 17, '8' => 19, '9' => 21,
        'A' => 1, 'B' => 0, 'C' => 5, 'D' => 7, 'E' => 9, 'F' => 13, 'G' => 15, 'H' => 17, 'I' => 19, 'J' => 21,
        'K' => 2, 'L' => 4, 'M' => 18, 'N' => 20, 'O' => 11, 'P' => 3, 'Q' => 6, 'R' => 8, 'S' => 12, 'T' => 14,
        'U' => 16, 'V' => 10, 'W' => 22, 'X' => 25, 'Y' => 24, 'Z' => 23,
    ];

    private const CF_PATTERN = '/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/D';

    public static function isValidPartitaIva(string $value): bool
    {
        if (preg_match('/^\d{11}$/D', $value) !== 1 || $value === '00000000000') {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $digit = (int) $value[$i];
            if ($i % 2 === 1) {
                $digit *= 2;
                $digit = $digit > 9 ? $digit - 9 : $digit;
            }
            $sum += $digit;
        }

        return (10 - $sum % 10) % 10 === (int) $value[10];
    }

    /** Codice fiscale di persona fisica (16 caratteri, anche omocodico) o numerico (11 cifre). */
    public static function isValidCodiceFiscale(string $value): bool
    {
        $value = strtoupper($value);

        if (strlen($value) === 11) {
            return self::isValidPartitaIva($value);
        }

        if (preg_match(self::CF_PATTERN, $value) !== 1) {
            return false;
        }

        return self::cfCheckChar(substr($value, 0, 15)) === $value[15];
    }

    private static function cfCheckChar(string $first15): string
    {
        $sum = 0;
        for ($i = 0; $i < 15; $i++) {
            $char = $first15[$i];
            $sum += $i % 2 === 0
                ? self::CF_ODD[$char]
                : (ctype_digit($char) ? (int) $char : ord($char) - ord('A'));
        }

        return chr(ord('A') + $sum % 26);
    }
}
