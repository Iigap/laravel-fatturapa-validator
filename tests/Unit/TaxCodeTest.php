<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Tests\Unit;

use Iigap\FatturaPaValidator\Support\TaxCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TaxCodeTest extends TestCase
{
    public static function partiteIva(): array
    {
        return [
            'valida' => ['01234567897', true],
            'valida 2' => ['12345678903', true],
            'checksum errato' => ['01234567890', false],
            'tutti zeri' => ['00000000000', false],
            'troppo corta' => ['1234567890', false],
            'con lettere' => ['0123456789A', false],
            'a capo finale' => ["01234567897\n", false],
        ];
    }

    #[DataProvider('partiteIva')]
    public function test_partita_iva(string $value, bool $expected): void
    {
        $this->assertSame($expected, TaxCode::isValidPartitaIva($value));
    }

    public static function codiciFiscali(): array
    {
        return [
            'persona fisica' => ['RSSMRA80A01H501U', true],
            'minuscolo' => ['rssmra80a01h501u', true],
            'carattere di controllo errato' => ['RSSMRA80A01H501X', false],
            'numerico (società)' => ['01234567897', true],
            'numerico errato' => ['01234567890', false],
            'formato errato' => ['RSSMRA80Z01H501U', false],
            'a capo finale' => ["RSSMRA80A01H501U\n", false],
        ];
    }

    #[DataProvider('codiciFiscali')]
    public function test_codice_fiscale(string $value, bool $expected): void
    {
        $this->assertSame($expected, TaxCode::isValidCodiceFiscale($value));
    }

    public function test_codice_fiscale_omocodico_valido(): void
    {
        // RSSMRA80A01H501U con l'ultima cifra del comune sostituita (1 -> M)
        $base = 'RSSMRA80A01H50M';
        $valid = array_filter(range('A', 'Z'), static fn (string $c): bool => TaxCode::isValidCodiceFiscale($base . $c));

        $this->assertCount(1, $valid);
    }
}
