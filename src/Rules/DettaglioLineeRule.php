<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Rules;

use DOMElement;
use Iigap\FatturaPaValidator\Support\InvoiceDocument;
use Iigap\FatturaPaValidator\Support\Num;
use Iigap\FatturaPaValidator\Support\ValidationContext;
use Iigap\FatturaPaValidator\ValidationIssue;

/**
 * Linee di dettaglio (fattura ordinaria): 00400, 00401, 00423, 00424, 00438, 00445.
 */
final class DettaglioLineeRule extends BodyRule
{
    /** Tolleranza SdI sul calcolo di PrezzoTotale. */
    public const TOLLERANZA_PREZZO_TOTALE = 0.01;

    protected function checkBody(InvoiceDocument $doc, DOMElement $body, ValidationContext $context): iterable
    {
        if ($doc->format->isSemplificata()) {
            return;
        }

        foreach ($doc->elements('DatiBeniServizi/DettaglioLinee', $body) as $linea) {
            $label = 'Linea ' . ($doc->value('NumeroLinea', $linea) ?? '?');

            yield from $this->checkSconti($doc, $linea, $label);
            yield from $this->checkPrezzoTotale($doc, $linea, $label);
            yield from $this->checkAliquotaNatura($doc, $body, $linea, $label, '00400', '00401');
        }
    }

    /** @return iterable<ValidationIssue> */
    private function checkSconti(InvoiceDocument $doc, DOMElement $linea, string $label): iterable
    {
        foreach ($doc->elements('ScontoMaggiorazione', $linea) as $sconto) {
            if ($doc->value('Percentuale', $sconto) === null && $doc->value('Importo', $sconto) === null) {
                yield InvoiceDocument::issue('00438', "{$label}: 2.2.1.10.2 <Percentuale> e 2.2.1.10.3 <Importo> non presenti a fronte di 2.2.1.10.1 <Tipo> valorizzato.", $sconto);
            }
        }
    }

    /** @return iterable<ValidationIssue> */
    private function checkPrezzoTotale(InvoiceDocument $doc, DOMElement $linea, string $label): iterable
    {
        $totale = $doc->number('PrezzoTotale', $linea);
        $atteso = self::prezzoTotaleAtteso($doc, $linea);

        if ($totale === null || $atteso === null) {
            return;
        }

        if (! Num::within($totale, $atteso, self::TOLLERANZA_PREZZO_TOTALE)) {
            yield InvoiceDocument::issue('00423', sprintf('%s: 2.2.1.11 <PrezzoTotale> (%s) non calcolato correttamente: atteso %s (PrezzoUnitario ± sconti/maggiorazioni × Quantita).', $label, Num::format($totale), Num::format($atteso)), $doc->element('PrezzoTotale', $linea));
        }
    }

    /**
     * Sconti e maggiorazioni sono applicati in cascata al prezzo unitario,
     * poi il risultato è moltiplicato per la quantità (1 se assente).
     */
    public static function prezzoTotaleAtteso(InvoiceDocument $doc, DOMElement $linea): ?float
    {
        $prezzo = $doc->number('PrezzoUnitario', $linea);
        if ($prezzo === null) {
            return null;
        }

        foreach ($doc->elements('ScontoMaggiorazione', $linea) as $sconto) {
            $segno = $doc->value('Tipo', $sconto) === 'MG' ? 1 : -1;
            $percentuale = $doc->number('Percentuale', $sconto);
            $importo = $doc->number('Importo', $sconto);

            if ($percentuale !== null) {
                $prezzo += $segno * $prezzo * $percentuale / 100;
            } elseif ($importo !== null) {
                $prezzo += $segno * $importo;
            }
        }

        return $prezzo * ($doc->number('Quantita', $linea) ?? 1.0);
    }
}
