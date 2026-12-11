<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Rules;

use DOMElement;
use Iigap\FatturaPaValidator\Support\InvoiceDocument;
use Iigap\FatturaPaValidator\Support\ValidationContext;
use Iigap\FatturaPaValidator\ValidationIssue;

/**
 * Dati generali del documento: 00403, 00418, 00425, 00411, 00415, 00437.
 */
final class DatiGeneraliRule extends BodyRule
{
    private const PATH = 'DatiGenerali/DatiGeneraliDocumento';

    protected function checkBody(InvoiceDocument $doc, DOMElement $body, ValidationContext $context): iterable
    {
        $dati = $doc->element(self::PATH, $body);
        if ($dati === null) {
            return;
        }

        yield from $this->checkData($doc, $body, $dati, $context);
        yield from $this->checkNumero($doc, $dati);

        if ($doc->format->isSemplificata()) {
            yield from $this->checkDataRettificata($doc, $body);

            return;
        }

        yield from $this->checkDataCollegate($doc, $body);
        yield from $this->checkRitenute($doc, $body, $dati);
        yield from $this->checkScontiDocumento($doc, $dati);
    }

    /** @return iterable<ValidationIssue> */
    private function checkData(InvoiceDocument $doc, DOMElement $body, DOMElement $dati, ValidationContext $context): iterable
    {
        $data = $this->dataDocumento($doc, $body);
        if ($data !== null && $data > $context->today) {
            yield InvoiceDocument::issue('00403', "2.1.1.3 <Data> ({$data->format('Y-m-d')}) successiva alla data odierna ({$context->today->format('Y-m-d')}).", $doc->element('Data', $dati));
        }
    }

    /** @return iterable<ValidationIssue> */
    private function checkNumero(InvoiceDocument $doc, DOMElement $dati): iterable
    {
        $numero = $doc->value('Numero', $dati);
        if ($numero !== null && preg_match('/\d/', $numero) !== 1) {
            yield InvoiceDocument::issue('00425', "2.1.1.4 <Numero> ({$numero}) non contiene caratteri numerici.", $doc->element('Numero', $dati));
        }
    }

    /** @return iterable<ValidationIssue> */
    private function checkDataCollegate(InvoiceDocument $doc, DOMElement $body): iterable
    {
        $data = $this->dataDocumento($doc, $body);
        if ($data === null || $this->tipoDocumento($doc, $body) !== 'TD04') {
            return;
        }

        foreach ($doc->elements('DatiGenerali/DatiFattureCollegate/Data', $body) as $node) {
            $collegata = self::parseDate(trim($node->textContent));
            if ($collegata !== null && $data < $collegata) {
                yield InvoiceDocument::issue('00418', "2.1.1.3 <Data> della nota di credito antecedente alla data della fattura collegata ({$collegata->format('Y-m-d')}).", $node);
            }
        }
    }

    /** @return iterable<ValidationIssue> */
    private function checkDataRettificata(InvoiceDocument $doc, DOMElement $body): iterable
    {
        $data = $this->dataDocumento($doc, $body);
        $node = $doc->element('DatiGenerali/DatiFatturaRettificata/DataFR', $body);
        $rettificata = $node !== null ? self::parseDate(trim($node->textContent)) : null;

        if ($data !== null && $rettificata !== null && $data < $rettificata) {
            yield InvoiceDocument::issue('00418', "2.1.1.3 <Data> antecedente a 2.1.2.2 <DataFR> ({$rettificata->format('Y-m-d')}).", $node);
        }
    }

    /** @return iterable<ValidationIssue> */
    private function checkRitenute(InvoiceDocument $doc, DOMElement $body, DOMElement $dati): iterable
    {
        if ($doc->element('DatiRitenuta', $dati) !== null) {
            return;
        }

        $linea = $doc->element("DatiBeniServizi/DettaglioLinee[normalize-space(Ritenuta)='SI']", $body);
        if ($linea !== null) {
            yield InvoiceDocument::issue('00411', '2.1.1.5 <DatiRitenuta> non presente a fronte di almeno una linea con 2.2.1.13 <Ritenuta> uguale a SI.', $linea);
        }

        $cassa = $doc->element("DatiCassaPrevidenziale[normalize-space(Ritenuta)='SI']", $dati);
        if ($cassa !== null) {
            yield InvoiceDocument::issue('00415', '2.1.1.5 <DatiRitenuta> non presente a fronte di 2.1.1.7.6 <Ritenuta> uguale a SI.', $cassa);
        }
    }

    /** @return iterable<ValidationIssue> */
    private function checkScontiDocumento(InvoiceDocument $doc, DOMElement $dati): iterable
    {
        foreach ($doc->elements('ScontoMaggiorazione', $dati) as $sconto) {
            if ($doc->value('Percentuale', $sconto) === null && $doc->value('Importo', $sconto) === null) {
                yield InvoiceDocument::issue('00437', '2.1.1.8.2 <Percentuale> e 2.1.1.8.3 <Importo> non presenti a fronte di 2.1.1.8.1 <Tipo> valorizzato.', $sconto);
            }
        }
    }
}
