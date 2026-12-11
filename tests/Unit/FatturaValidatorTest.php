<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Tests\Unit;

use Iigap\FatturaPaValidator\FatturaValidator;
use Iigap\FatturaPaValidator\InvoiceFormat;
use Iigap\FatturaPaValidator\Severity;
use Iigap\FatturaPaValidator\Support\SchemaValidator;
use Iigap\FatturaPaValidator\Tests\Dom;
use Iigap\FatturaPaValidator\Tests\FixtureTestCase;
use Iigap\FatturaPaValidator\ValidatorException;
use PHPUnit\Framework\Attributes\DataProvider;

final class FatturaValidatorTest extends FixtureTestCase
{
    public static function validFixtures(): array
    {
        return [
            'ordinaria FPR12' => [self::ORDINARIA, InvoiceFormat::FPR12],
            'ordinaria FPA12' => [self::PA, InvoiceFormat::FPA12],
            'semplificata FSM10' => [self::SEMPLIFICATA, InvoiceFormat::FSM10],
        ];
    }

    #[DataProvider('validFixtures')]
    public function test_fixture_valide_superano_la_validazione(string $fixture, InvoiceFormat $format): void
    {
        $result = $this->validator()->validateFile(self::fixturePath($fixture));

        $this->assertTrue($result->isValid(), implode("\n", $result->messages()));
        $this->assertSame($format, $result->format);
        $this->assertSame([], $result->issues);
    }

    public function test_xml_non_ben_formato(): void
    {
        $result = $this->validator()->validate('<p:FatturaElettronica><aperto>');

        $this->assertFalse($result->isValid());
        $this->assertNull($result->format);
        $this->assertSame(['00200'], $result->codes());
        $this->assertNotNull($result->errors()[0]->line);
    }

    public function test_contenuto_vuoto(): void
    {
        $this->assertSame(['00200'], $this->validator()->validate("  \n")->codes());
    }

    public function test_doctype_rifiutato_per_prevenire_xxe(): void
    {
        $xml = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>';
        $result = $this->validator()->validate($xml);

        $this->assertFalse($result->isValid());
        $this->assertStringContainsString('DOCTYPE', $result->errors()[0]->message);
    }

    public function test_doctype_in_utf16_rifiutato_senza_espandere_entita(): void
    {
        $entities = '<!ENTITY a "aaaaaaaaaa">';
        for ($i = 1; $i <= 9; $i++) {
            $prev = chr(ord('a') + $i - 1);
            $entities .= '<!ENTITY ' . chr(ord('a') + $i) . ' "' . str_repeat("&{$prev};", 10) . '">';
        }
        $xml = '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE x [' . $entities . ']><x>&j;</x>';
        $utf16 = "\xFF\xFE" . mb_convert_encoding($xml, 'UTF-16LE', 'UTF-8');

        $result = $this->validator()->validate($utf16);

        // Bloccato dai limiti di libxml (entity loop) o dal controllo DOCTYPE post-parsing:
        // in entrambi i casi senza espandere le entità in memoria.
        $this->assertFalse($result->isValid());
        $this->assertSame(['00200'], $result->codes());
    }

    public function test_file_oltre_5_mb_rifiutato(): void
    {
        $result = $this->validator()->validate(str_repeat(' ', 5 * 1024 * 1024 + 1));

        $this->assertStringContainsString('5 MB', $result->errors()[0]->message);
    }

    private static function xmlConAttributi(int $count): string
    {
        $attributes = implode(' ', array_map(static fn (int $i): string => "a{$i}=\"1\"", range(1, $count)));

        return '<?xml version="1.0"?><x ' . $attributes . '/>';
    }

    public function test_troppi_attributi_rifiutati_prima_del_parsing(): void
    {
        $start = microtime(true);
        $result = $this->validator()->validate(self::xmlConAttributi(20000));

        $this->assertSame(['00200'], $result->codes());
        $this->assertStringContainsString('attributi', $result->errors()[0]->message);
        $this->assertLessThan(0.5, microtime(true) - $start);
    }

    public function test_troppi_attributi_in_utf16_rifiutati_prima_del_parsing(): void
    {
        $xml = str_replace('version="1.0"', 'version="1.0" encoding="UTF-16"', self::xmlConAttributi(20000));
        $utf16 = "\xFF\xFE" . mb_convert_encoding($xml, 'UTF-16LE', 'UTF-8');

        $start = microtime(true);
        $result = $this->validator()->validate($utf16);

        $this->assertSame(['00200'], $result->codes());
        $this->assertStringContainsString('attributi', $result->errors()[0]->message);
        $this->assertLessThan(0.5, microtime(true) - $start);
    }

    public function test_fattura_in_utf16_accettata(): void
    {
        $xml = preg_replace('/encoding="[^"]+"/', 'encoding="UTF-16"', self::fixture(self::ORDINARIA));
        $utf16 = "\xFF\xFE" . mb_convert_encoding((string) $xml, 'UTF-16LE', 'UTF-8');

        $this->assertTrue($this->validator()->validate($utf16)->isValid());
    }

    public function test_attributi_finti_nel_testo_non_contano_se_pochi(): void
    {
        $xml = str_replace('<Descrizione>', '<Descrizione>misura a="1" b="2" ', self::fixture(self::ORDINARIA));

        $this->assertTrue($this->validator()->validate($xml)->isValid());
    }

    public function test_file_oltre_5_mb_rifiutato_senza_leggerlo(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'fpa');
        file_put_contents($path, str_repeat(' ', 5 * 1024 * 1024 + 1));

        try {
            $result = $this->validator()->validateFile($path);
        } finally {
            unlink($path);
        }

        $this->assertSame(['00200'], $result->codes());
        $this->assertStringContainsString('5 MB', $result->errors()[0]->message);
    }

    public function test_errori_di_formato_non_ignorabili(): void
    {
        $result = $this->validator()->withIgnoredCodes(['00200'])->validate('<non-chiuso>');

        $this->assertFalse($result->isValid());
    }

    public function test_data_odierna_calcolata_sul_fuso_italiano(): void
    {
        $default = date_default_timezone_get();
        // A Kiritimati (UTC+14) è già "domani" rispetto all'Italia per buona parte della giornata:
        // il fuso dell'applicazione non deve influire sul controllo 00403.
        date_default_timezone_set('Pacific/Kiritimati');

        try {
            $oggi = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Rome')))->format('Y-m-d');
            $xml = $this->mutate(self::ORDINARIA, fn (Dom $d) => $d->set('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/Data', $oggi));
            $domani = (new \DateTimeImmutable('tomorrow', new \DateTimeZone('Europe/Rome')))->format('Y-m-d');
            $xmlDomani = $this->mutate(self::ORDINARIA, fn (Dom $d) => $d->set('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/Data', $domani));

            $this->assertTrue(FatturaValidator::create()->validate($xml)->isValid());
            $this->assertSame(['00403'], FatturaValidator::create()->validate($xmlDomani)->codes());
        } finally {
            date_default_timezone_set($default);
        }
    }

    public function test_libxml_errori_del_chiamante_preservati(): void
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        (new \DOMDocument())->loadXML('<rotto>');
        $callerErrors = libxml_get_errors();

        try {
            $this->validator()->validate('<altro-rotto>');
            $after = libxml_get_errors();
            $this->assertGreaterThanOrEqual(count($callerErrors), count($after));
            $this->assertSame($callerErrors[0]->message, $after[0]->message);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function test_bom_utf8_accettato(): void
    {
        $result = $this->validator()->validate("\xEF\xBB\xBF" . self::fixture(self::ORDINARIA));

        $this->assertTrue($result->isValid(), implode("\n", $result->messages()));
    }

    public function test_radice_non_riconosciuta(): void
    {
        $result = $this->validator()->validate('<?xml version="1.0"?><Fattura xmlns="urn:altro"/>');

        $this->assertNull($result->format);
        $this->assertStringContainsString('radice non riconosciuto', $result->errors()[0]->message);
    }

    public function test_errore_xsd_elemento_obbligatorio_mancante(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->remove('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/Numero'));

        $this->assertFalse($result->isValid());
        $this->assertSame(['00200'], $result->codes());
        $this->assertStringContainsString('Numero', $result->errors()[0]->message);
    }

    public function test_errore_xsd_valore_non_ammesso(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/TipoDocumento', 'TD99'));

        $this->assertSame(['00200'], $result->codes());
    }

    public function test_errori_xsd_bloccano_i_controlli_semantici(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->remove('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/Divisa');
            $d->set('FatturaElettronicaBody/DatiBeniServizi/DettaglioLinee/PrezzoTotale', '999.00');
        });

        $this->assertSame(['00200'], $result->codes());
    }

    public function test_firma_xades_incorporata_accettata(): void
    {
        $xml = $this->mutate(self::ORDINARIA, fn (Dom $d) => $d->appendXml('.', '<ds:Signature xmlns:ds="http://www.w3.org/2000/09/xmldsig#" Id="firma"><ds:SignedInfo/></ds:Signature>'));

        $result = $this->validator()->validate($xml);
        $this->assertTrue($result->isValid(), implode("\n", $result->messages()));
    }

    public function test_lotto_di_fatture_valida_ogni_body(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $body = $d->el('FatturaElettronicaBody');
            $copia = $body->cloneNode(true);
            $body->parentNode?->appendChild($copia);
            $d->set('FatturaElettronicaBody/DatiBeniServizi/DettaglioLinee/PrezzoTotale', '170.00', 2);
        });

        $this->assertContains('00423', $result->codes());
        $this->assertStringContainsString('FatturaElettronicaBody[2]', (string) $result->errors()[0]->path);
    }

    public function test_codici_ignorati(): void
    {
        $xml = $this->mutate(self::ORDINARIA, fn (Dom $d) => $d->set('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/Data', '2099-01-01'));

        $this->assertSame(['00403'], $this->validator()->validate($xml)->codes());
        $this->assertTrue($this->validator()->withIgnoredCodes(['00403'])->validate($xml)->isValid());
    }

    public function test_solo_schema_senza_controlli_semantici(): void
    {
        $xml = $this->mutate(self::ORDINARIA, fn (Dom $d) => $d->set('FatturaElettronicaBody/DatiBeniServizi/DettaglioLinee/PrezzoTotale', '999.00'));

        $this->assertFalse($this->validator()->validate($xml)->isValid());
        $this->assertTrue($this->validator()->withoutSemanticRules()->validate($xml)->isValid());
    }

    public function test_file_inesistente_solleva_eccezione(): void
    {
        $this->expectException(ValidatorException::class);
        FatturaValidator::create()->validateFile('/percorso/inesistente.xml');
    }

    public function test_schema_mancante_solleva_eccezione(): void
    {
        $validator = FatturaValidator::create()->withSchemaValidator(new SchemaValidator([]));

        $this->expectException(ValidatorException::class);
        $validator->validate(self::fixture(self::ORDINARIA));
    }

    public function test_risultato_serializzabile(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/Numero', 'ABC'));
        $array = $result->toArray();

        $this->assertFalse($array['valid']);
        $this->assertSame('FPR12', $array['format']);
        $this->assertSame('00425', $array['errors'][0]['code']);
        $this->assertSame(Severity::Error->value, $array['errors'][0]['severity']);
        $this->assertIsInt($array['errors'][0]['line']);
        $this->assertSame([], $result->warnings());
        $this->assertTrue($result->hasCode('00425'));
    }

    public function test_validatore_immutabile(): void
    {
        $base = FatturaValidator::create();
        $base->withIgnoredCodes(['00425']);

        $xml = $this->mutate(self::ORDINARIA, fn (Dom $d) => $d->set('FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento/Numero', 'ABC'));
        $this->assertTrue($base->validate($xml)->hasCode('00425'));
    }
}
