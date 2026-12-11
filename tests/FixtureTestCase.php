<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Tests;

use DateTimeImmutable;
use DOMDocument;
use Iigap\FatturaPaValidator\FatturaValidator;
use Iigap\FatturaPaValidator\ValidationResult;
use PHPUnit\Framework\TestCase;

abstract class FixtureTestCase extends TestCase
{
    public const ORDINARIA = 'ordinaria_fpr12.xml';
    public const PA = 'ordinaria_fpa12.xml';
    public const SEMPLIFICATA = 'semplificata_fsm10.xml';

    protected static function fixturePath(string $name): string
    {
        return __DIR__ . '/Fixtures/' . $name;
    }

    protected static function fixture(string $name): string
    {
        return (string) file_get_contents(self::fixturePath($name));
    }

    protected function validator(): FatturaValidator
    {
        return FatturaValidator::create()->withToday(new DateTimeImmutable('2025-06-01'));
    }

    /**
     * Applica una modifica al DOM della fixture e restituisce l'XML risultante.
     *
     * @param callable(Dom): void $mutation
     */
    protected function mutate(string $fixture, callable $mutation): string
    {
        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;
        $dom->loadXML(self::fixture($fixture));
        $mutation(new Dom($dom));

        return (string) $dom->saveXML();
    }

    /** @param callable(Dom): void $mutation */
    protected function validateMutated(string $fixture, callable $mutation): ValidationResult
    {
        return $this->validator()->validate($this->mutate($fixture, $mutation));
    }

    protected function assertOnlyCodes(array $expected, ValidationResult $result): void
    {
        $codes = $result->codes();
        sort($codes);
        sort($expected);
        $this->assertSame($expected, $codes, implode("\n", $result->messages()));
    }
}
