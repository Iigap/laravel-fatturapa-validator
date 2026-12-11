<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Tests\Unit\Rules;

use DOMDocument;
use Iigap\FatturaPaValidator\InvoiceFormat;
use Iigap\FatturaPaValidator\Rules\DettaglioLineeRule;
use Iigap\FatturaPaValidator\Support\InvoiceDocument;
use Iigap\FatturaPaValidator\Tests\Dom;
use Iigap\FatturaPaValidator\Tests\FixtureTestCase;

final class OrdinariaRulesTest extends FixtureTestCase
{
    private const TRASM = 'FatturaElettronicaHeader/DatiTrasmissione';
    private const CEDENTE = 'FatturaElettronicaHeader/CedentePrestatore/DatiAnagrafici';
    private const CESSIONARIO = 'FatturaElettronicaHeader/CessionarioCommittente/DatiAnagrafici';
    private const DOC = 'FatturaElettronicaBody/DatiGenerali/DatiGeneraliDocumento';
    private const LINEA = 'FatturaElettronicaBody/DatiBeniServizi/DettaglioLinee';
    private const RIEP = 'FatturaElettronicaBody/DatiBeniServizi/DatiRiepilogo';

    // --- Dati trasmissione ---------------------------------------------------

    public function test_00428_formato_diverso_da_versione(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::TRASM . '/FormatoTrasmissione', 'FPA12'));

        $this->assertOnlyCodes(['00427', '00428'], $result);
    }

    public function test_00427_codice_destinatario_6_caratteri_per_privati(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::TRASM . '/CodiceDestinatario', 'ABC123'));

        $this->assertOnlyCodes(['00427'], $result);
    }

    public function test_00427_codice_destinatario_7_caratteri_per_pa(): void
    {
        $result = $this->validateMutated(self::PA, fn (Dom $d) => $d->set(self::TRASM . '/CodiceDestinatario', 'ABC1234'));

        $this->assertOnlyCodes(['00427'], $result);
    }

    public function test_00313_xxxxxxx_verso_cessionario_italiano(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::TRASM . '/CodiceDestinatario', 'XXXXXXX'));

        $this->assertOnlyCodes(['00313'], $result);
    }

    public function test_xxxxxxx_verso_cessionario_estero_ammesso(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::TRASM . '/CodiceDestinatario', 'XXXXXXX');
            $d->set(self::CESSIONARIO . '/IdFiscaleIVA/IdPaese', 'FR');
            $d->set(self::CESSIONARIO . '/IdFiscaleIVA/IdCodice', '12345678901');
        });

        $this->assertOnlyCodes([], $result);
    }

    // --- Identificativi fiscali ----------------------------------------------

    public function test_00300_trasmittente_non_valido(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::TRASM . '/IdTrasmittente/IdCodice', 'ABCDEF'));

        $this->assertOnlyCodes(['00300'], $result);
    }

    public function test_trasmittente_con_codice_fiscale_persona_ammesso(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::TRASM . '/IdTrasmittente/IdCodice', 'RSSMRA80A01H501U'));

        $this->assertOnlyCodes([], $result);
    }

    public function test_00301_partita_iva_cedente_non_valida(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::CEDENTE . '/IdFiscaleIVA/IdCodice', '01234567890'));

        $this->assertOnlyCodes(['00301'], $result);
    }

    public function test_partita_iva_estera_non_controllata(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::CEDENTE . '/IdFiscaleIVA/IdPaese', 'DE');
            $d->set(self::CEDENTE . '/IdFiscaleIVA/IdCodice', 'XYZ');
        });

        $this->assertOnlyCodes([], $result);
    }

    public function test_00305_partita_iva_cessionario_non_valida(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::CESSIONARIO . '/IdFiscaleIVA/IdCodice', '12345678900'));

        $this->assertOnlyCodes(['00305'], $result);
    }

    public function test_00306_codice_fiscale_cessionario_non_valido(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->insertBefore(self::CESSIONARIO . '/Anagrafica', 'CodiceFiscale', 'RSSMRA80A01H501X'));

        $this->assertOnlyCodes(['00306'], $result);
    }

    public function test_00303_rappresentante_fiscale_non_valido(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->appendXml(
            'FatturaElettronicaHeader/CessionarioCommittente',
            '<RappresentanteFiscale><IdFiscaleIVA><IdPaese>IT</IdPaese><IdCodice>01234567890</IdCodice></IdFiscaleIVA><Denominazione>Rappresentante</Denominazione></RappresentanteFiscale>',
        ));

        $this->assertOnlyCodes(['00303'], $result);
    }

    public function test_00417_cessionario_senza_identificativi(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->remove(self::CESSIONARIO . '/IdFiscaleIVA'));

        $this->assertOnlyCodes(['00417'], $result);
    }

    public function test_cessionario_privato_con_solo_codice_fiscale(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->remove(self::CESSIONARIO . '/IdFiscaleIVA');
            $d->insertBefore(self::CESSIONARIO . '/Anagrafica', 'CodiceFiscale', 'RSSMRA80A01H501U');
        });

        $this->assertOnlyCodes([], $result);
    }

    public function test_00476_cedente_e_cessionario_entrambi_esteri(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::CEDENTE . '/IdFiscaleIVA/IdPaese', 'FR');
            $d->set(self::CESSIONARIO . '/IdFiscaleIVA/IdPaese', 'DE');
        });

        $this->assertOnlyCodes(['00476'], $result);
    }

    // --- TipoDocumento --------------------------------------------------------

    public function test_00471_cedente_uguale_a_cessionario(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::CESSIONARIO . '/IdFiscaleIVA/IdCodice', '01234567897'));

        $this->assertOnlyCodes(['00471'], $result);
    }

    public function test_00472_e_00474_td21_con_soggetti_diversi_e_aliquota_zero(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::DOC . '/TipoDocumento', 'TD21'));

        $this->assertOnlyCodes(['00472', '00474'], $result);
    }

    public function test_00473_autofattura_td17_con_cedente_italiano(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::DOC . '/TipoDocumento', 'TD17'));

        $this->assertOnlyCodes(['00473'], $result);
    }

    public function test_00473_td29_con_cedente_estero(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::DOC . '/TipoDocumento', 'TD29');
            $d->set(self::CEDENTE . '/IdFiscaleIVA/IdPaese', 'FR');
        });

        $this->assertOnlyCodes(['00473'], $result);
    }

    public function test_00475_td16_senza_idfiscaleiva_cessionario(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::DOC . '/TipoDocumento', 'TD16');
            $d->remove(self::CESSIONARIO . '/IdFiscaleIVA');
            $d->insertBefore(self::CESSIONARIO . '/Anagrafica', 'CodiceFiscale', 'RSSMRA80A01H501U');
        });

        $this->assertOnlyCodes(['00475'], $result);
    }

    // --- Dati generali --------------------------------------------------------

    public function test_00403_data_futura(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::DOC . '/Data', '2025-06-02'));

        $this->assertOnlyCodes(['00403'], $result);
    }

    public function test_data_odierna_ammessa(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::DOC . '/Data', '2025-06-01'));

        $this->assertOnlyCodes([], $result);
    }

    public function test_00425_numero_senza_cifre(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::DOC . '/Numero', 'FT-A'));

        $this->assertOnlyCodes(['00425'], $result);
    }

    public function test_00418_nota_credito_antecedente_alla_fattura_collegata(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::DOC . '/TipoDocumento', 'TD04');
            $d->appendXml('FatturaElettronicaBody/DatiGenerali', '<DatiFattureCollegate><IdDocumento>FT-9</IdDocumento><Data>2025-04-01</Data></DatiFattureCollegate>');
        });

        $this->assertOnlyCodes(['00418'], $result);
    }

    public function test_nota_credito_successiva_alla_fattura_collegata(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::DOC . '/TipoDocumento', 'TD04');
            $d->appendXml('FatturaElettronicaBody/DatiGenerali', '<DatiFattureCollegate><IdDocumento>FT-9</IdDocumento><Data>2025-01-01</Data></DatiFattureCollegate>');
        });

        $this->assertOnlyCodes([], $result);
    }

    public function test_00411_ritenuta_su_linea_senza_dati_ritenuta(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->append(self::LINEA, 'Ritenuta', 'SI'));

        $this->assertOnlyCodes(['00411'], $result);
    }

    public function test_ritenuta_su_linea_con_dati_ritenuta(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->append(self::LINEA, 'Ritenuta', 'SI');
            $d->insertXmlBefore(self::DOC . '/ImportoTotaleDocumento', '<DatiRitenuta><TipoRitenuta>RT01</TipoRitenuta><ImportoRitenuta>36.00</ImportoRitenuta><AliquotaRitenuta>20.00</AliquotaRitenuta><CausalePagamento>A</CausalePagamento></DatiRitenuta>');
        });

        $this->assertOnlyCodes([], $result);
    }

    public function test_00415_ritenuta_su_cassa_senza_dati_ritenuta(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $this->aggiungiCassa($d, '7.20', '22.00', '<Ritenuta>SI</Ritenuta>');
            $d->set(self::RIEP . '/ImponibileImporto', '187.20');
            $d->set(self::RIEP . '/Imposta', '41.18');
        });

        $this->assertOnlyCodes(['00415'], $result);
    }

    public function test_00437_sconto_documento_senza_importo_ne_percentuale(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->insertXmlBefore(self::DOC . '/ImportoTotaleDocumento', '<ScontoMaggiorazione><Tipo>SC</Tipo></ScontoMaggiorazione>'));

        $this->assertOnlyCodes(['00437'], $result);
    }

    // --- Cassa previdenziale --------------------------------------------------

    public function test_00413_cassa_aliquota_zero_senza_natura(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $this->aggiungiCassa($d, '0.50', '0.00'));

        $this->assertOnlyCodes(['00413'], $result);
    }

    public function test_00414_cassa_con_natura_e_aliquota(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $this->aggiungiCassa($d, '0.50', '22.00', '<Natura>N4</Natura>'));

        $this->assertOnlyCodes(['00414'], $result);
    }

    // --- Linee di dettaglio ---------------------------------------------------

    public function test_00423_prezzo_totale_errato(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::LINEA . '/PrezzoTotale', '170.00'));

        $this->assertOnlyCodes(['00422', '00423'], $result);
    }

    public function test_prezzo_totale_entro_tolleranza(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::LINEA . '/PrezzoTotale', '180.01'));

        $this->assertOnlyCodes([], $result);
    }

    public function test_prezzo_totale_sconti_in_cascata(): void
    {
        $xml = $this->mutate(self::ORDINARIA, fn (Dom $d) => $d->insertXmlBefore(self::LINEA . '/PrezzoTotale', '<ScontoMaggiorazione><Tipo>MG</Tipo><Importo>5.00</Importo></ScontoMaggiorazione>'));
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $doc = new InvoiceDocument($dom, InvoiceFormat::FPR12);

        // (100 - 10% = 90) + 5 = 95, × 2
        $this->assertEqualsWithDelta(190.0, DettaglioLineeRule::prezzoTotaleAtteso($doc, $doc->elements('FatturaElettronicaBody/DatiBeniServizi/DettaglioLinee')[0]), 1e-9);
    }

    public function test_00438_sconto_linea_senza_importo_ne_percentuale(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->remove(self::LINEA . '/ScontoMaggiorazione/Percentuale'));

        $this->assertOnlyCodes(['00423', '00438'], $result);
    }

    public function test_00400_linea_aliquota_zero_senza_natura(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->remove(self::LINEA . '/Natura'));

        $this->assertOnlyCodes(['00400', '00444'], $result);
    }

    public function test_00401_linea_con_natura_e_aliquota(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->append(self::LINEA, 'Natura', 'N4'));

        $this->assertOnlyCodes(['00401'], $result);
    }

    public function test_td16_ammette_natura_con_aliquota(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::DOC . '/TipoDocumento', 'TD16');
            $d->append(self::LINEA, 'Natura', 'N6.3');
            $d->insertBefore(self::RIEP . '/ImponibileImporto', 'Natura', 'N6.3');
        });

        $this->assertOnlyCodes([], $result);
    }

    public function test_00424_aliquota_non_percentuale(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::LINEA . '/AliquotaIVA', '0.22');
            $d->set(self::RIEP . '/AliquotaIVA', '0.22');
        });

        $this->assertOnlyCodes(['00421', '00424'], $result);
    }

    public function test_00445_natura_generica(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::LINEA . '/Natura', 'N2');
            $d->set(self::RIEP . '/Natura', 'N2');
        });

        $this->assertOnlyCodes(['00445'], $result);
    }

    public function test_data_con_fuso_orario_xsd(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::DOC . '/Data', '2020-12-31+01:00');
            $d->set(self::LINEA . '/Natura', 'N2');
            $d->set(self::RIEP . '/Natura', 'N2');
        });

        $this->assertOnlyCodes([], $result);
    }

    public function test_td21_cessionario_con_codice_fiscale_uguale_alla_partita_iva(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::DOC . '/TipoDocumento', 'TD21');
            $d->set(self::LINEA . '/AliquotaIVA', '22.00', 1);
            $d->remove(self::LINEA . '/Natura');
            $d->remove(self::RIEP, 1);
            $d->set(self::RIEP . '/ImponibileImporto', '230.00');
            $d->set(self::RIEP . '/Imposta', '50.60');
            $d->remove(self::CESSIONARIO . '/IdFiscaleIVA');
            $d->insertBefore(self::CESSIONARIO . '/Anagrafica', 'CodiceFiscale', '01234567897');
        });

        $this->assertOnlyCodes([], $result);
    }

    public function test_natura_generica_ammessa_prima_del_2021(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::DOC . '/Data', '2020-12-31');
            $d->set(self::LINEA . '/Natura', 'N2');
            $d->set(self::RIEP . '/Natura', 'N2');
        });

        $this->assertOnlyCodes([], $result);
    }

    // --- Riepiloghi -----------------------------------------------------------

    public function test_00420_inversione_contabile_con_scissione_pagamenti(): void
    {
        $result = $this->validateMutated(self::PA, function (Dom $d): void {
            $d->set(self::LINEA . '/Natura', 'N6.1');
            $d->set(self::RIEP . '/Natura', 'N6.1');
            $d->insertBefore(self::RIEP . '/RiferimentoNormativo', 'EsigibilitaIVA', 'S');
        });

        $this->assertOnlyCodes(['00420'], $result);
    }

    public function test_00429_riepilogo_aliquota_zero_senza_natura(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->remove(self::RIEP . '/Natura'));

        $this->assertOnlyCodes(['00429', '00444'], $result);
    }

    public function test_00430_riepilogo_natura_con_aliquota(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->insertBefore(self::RIEP . '/ImponibileImporto', 'Natura', 'N4'));

        $this->assertOnlyCodes(['00430'], $result);
    }

    public function test_00421_imposta_errata(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->set(self::RIEP . '/Imposta', '39.00'));

        $this->assertOnlyCodes(['00421'], $result);
    }

    public function test_00422_imponibile_errato(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::RIEP . '/ImponibileImporto', '185.00');
            $d->set(self::RIEP . '/Imposta', '40.70');
        });

        $this->assertOnlyCodes(['00422'], $result);
    }

    public function test_arrotondamento_considerato_nell_imponibile(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::RIEP . '/ImponibileImporto', '185.00');
            $d->set(self::RIEP . '/Imposta', '40.70');
            $d->insertBefore(self::RIEP . '/ImponibileImporto', 'Arrotondamento', '5.00');
        });

        $this->assertOnlyCodes([], $result);
    }

    public function test_imponibile_entro_tolleranza_di_un_euro(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::RIEP . '/ImponibileImporto', '181.00');
            $d->set(self::RIEP . '/Imposta', '39.82');
        });

        $this->assertOnlyCodes([], $result);
    }

    public function test_00443_aliquota_riepilogo_senza_corrispondenza(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, function (Dom $d): void {
            $d->set(self::RIEP . '/AliquotaIVA', '10.00');
            $d->set(self::RIEP . '/Imposta', '18.00');
        });

        $this->assertOnlyCodes(['00422', '00443'], $result);
    }

    public function test_00419_riepilogo_mancante_per_un_aliquota(): void
    {
        $result = $this->validateMutated(self::ORDINARIA, fn (Dom $d) => $d->remove(self::RIEP, 1));

        $this->assertOnlyCodes(['00419', '00443', '00444'], $result);
    }

    private function aggiungiCassa(Dom $d, string $importo, string $aliquota, string $extra = ''): void
    {
        $d->insertXmlBefore(
            self::DOC . '/ImportoTotaleDocumento',
            "<DatiCassaPrevidenziale><TipoCassa>TC22</TipoCassa><AlCassa>4.00</AlCassa><ImportoContributoCassa>{$importo}</ImportoContributoCassa><AliquotaIVA>{$aliquota}</AliquotaIVA>{$extra}</DatiCassaPrevidenziale>",
        );
    }
}
