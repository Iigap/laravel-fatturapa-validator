<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Tests\Unit\Rules;

use Iigap\FatturaPaValidator\Tests\Dom;
use Iigap\FatturaPaValidator\Tests\FixtureTestCase;

final class SemplificataRulesTest extends FixtureTestCase
{
    private const CEDENTE = 'FatturaElettronicaHeader/CedentePrestatore';
    private const CESSIONARIO = 'FatturaElettronicaHeader/CessionarioCommittente/IdentificativiFiscali';
    private const DOC = 'FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento';
    private const BENI = 'FatturaElettronicaBody/DatiBeniServizi';

    public function test_00460_importo_oltre_400_euro(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, fn (Dom $d) => $d->set(self::BENI . '/Importo', '400.01'));

        $this->assertOnlyCodes(['00460'], $result);
    }

    public function test_importo_totale_esattamente_400_euro(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, fn (Dom $d) => $d->set(self::BENI . '/Importo', '390.00'));

        $this->assertOnlyCodes([], $result);
    }

    public function test_limite_non_applicato_al_regime_forfettario(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, function (Dom $d): void {
            $d->set(self::BENI . '/Importo', '1000.00');
            $d->set(self::CEDENTE . '/RegimeFiscale', 'RF19');
        });

        $this->assertOnlyCodes([], $result);
    }

    public function test_limite_non_applicato_alla_nota_di_rettifica(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, function (Dom $d): void {
            $d->set(self::DOC . '/TipoDocumento', 'TD08');
            $d->set(self::BENI . '/Importo', '1000.00');
            $d->appendXml('FatturaElettronicaBody/DatiGenerali', '<DatiFatturaRettificata><NumeroFR>S-0/2025</NumeroFR><DataFR>2025-01-10</DataFR><ElementiRettificati>Importo</ElementiRettificati></DatiFatturaRettificata>');
        });

        $this->assertOnlyCodes([], $result);
    }

    public function test_00418_data_antecedente_alla_fattura_rettificata(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, function (Dom $d): void {
            $d->set(self::DOC . '/TipoDocumento', 'TD08');
            $d->appendXml('FatturaElettronicaBody/DatiGenerali', '<DatiFatturaRettificata><NumeroFR>S-0/2025</NumeroFR><DataFR>2025-04-10</DataFR><ElementiRettificati>Importo</ElementiRettificati></DatiFatturaRettificata>');
        });

        $this->assertOnlyCodes(['00418'], $result);
    }

    public function test_00400_aliquota_zero_senza_natura(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, fn (Dom $d) => $d->remove(self::BENI . '/Natura'));

        $this->assertOnlyCodes(['00400'], $result);
    }

    public function test_00400_imposta_zero_senza_aliquota_ne_natura(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, fn (Dom $d) => $d->set(self::BENI . '/DatiIVA/Imposta', '0.00'));

        $this->assertOnlyCodes(['00400'], $result);
    }

    public function test_00401_natura_con_aliquota(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, function (Dom $d): void {
            $d->append(self::BENI . '/DatiIVA', 'Aliquota', '22.00');
            $d->append(self::BENI, 'Natura', 'N4');
        });

        $this->assertOnlyCodes(['00401'], $result);
    }

    public function test_00424_aliquota_non_percentuale(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, fn (Dom $d) => $d->append(self::BENI . '/DatiIVA', 'Aliquota', '0.22'));

        $this->assertOnlyCodes(['00424'], $result);
    }

    public function test_00445_natura_generica(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, fn (Dom $d) => $d->set(self::BENI . '/Natura', 'N2'));

        $this->assertOnlyCodes(['00445'], $result);
    }

    public function test_00471_td07_cedente_uguale_a_cessionario(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, fn (Dom $d) => $d->insertXmlBefore(
            self::CESSIONARIO . '/CodiceFiscale',
            '<IdFiscaleIVA><IdPaese>IT</IdPaese><IdCodice>01234567897</IdCodice></IdFiscaleIVA>',
        ));

        $this->assertOnlyCodes(['00471'], $result);
    }

    public function test_00306_codice_fiscale_cessionario_non_valido(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, fn (Dom $d) => $d->set(self::CESSIONARIO . '/CodiceFiscale', 'RSSMRA80A01H501X'));

        $this->assertOnlyCodes(['00306'], $result);
    }

    public function test_00301_partita_iva_cedente_non_valida(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, fn (Dom $d) => $d->set(self::CEDENTE . '/IdFiscaleIVA/IdCodice', '01234567890'));

        $this->assertOnlyCodes(['00301'], $result);
    }

    public function test_00417_cessionario_senza_identificativi(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, fn (Dom $d) => $d->remove(self::CESSIONARIO . '/CodiceFiscale'));

        $this->assertOnlyCodes(['00417'], $result);
    }

    public function test_00403_data_futura(): void
    {
        $result = $this->validateMutated(self::SEMPLIFICATA, fn (Dom $d) => $d->set(self::DOC . '/Data', '2030-01-01'));

        $this->assertOnlyCodes(['00403'], $result);
    }
}
