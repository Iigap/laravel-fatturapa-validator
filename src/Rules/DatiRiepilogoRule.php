<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Rules;

use DOMElement;
use Iigap\FatturaPaValidator\Support\InvoiceDocument;
use Iigap\FatturaPaValidator\Support\Num;
use Iigap\FatturaPaValidator\Support\ValidationContext;
use Iigap\FatturaPaValidator\ValidationIssue;

/**
 * Riepiloghi IVA (fattura ordinaria): 00419, 00420, 00421, 00422, 00424,
 * 00429, 00430, 00443, 00444, 00445.
 */
final class DatiRiepilogoRule extends BodyRule
{
    /** Tolleranza SdI su ImponibileImporto (per aliquota). */
    public const TOLLERANZA_IMPONIBILE = 1.00;

    /** Tolleranza SdI su Imposta. */
    public const TOLLERANZA_IMPOSTA = 0.01;

    protected function checkBody(InvoiceDocument $doc, DOMElement $body, ValidationContext $context): iterable
    {
        if ($doc->format->isSemplificata()) {
            return;
        }

        $riepiloghi = $doc->elements('DatiBeniServizi/DatiRiepilogo', $body);
        $sorgenti = $this->sorgenti($doc, $body);

        foreach ($riepiloghi as $riepilogo) {
            yield from $this->checkBlocco($doc, $body, $riepilogo);
        }

        yield from $this->checkCorrispondenze($doc, $body, $riepiloghi, $sorgenti);
        yield from $this->checkImponibili($doc, $body, $riepiloghi, $sorgenti);
    }

    /** @return iterable<ValidationIssue> */
    private function checkBlocco(InvoiceDocument $doc, DOMElement $body, DOMElement $riepilogo): iterable
    {
        $aliquota = $doc->number('AliquotaIVA', $riepilogo);
        $label = 'Riepilogo aliquota ' . ($aliquota !== null ? Num::format($aliquota) : '?');

        yield from $this->checkAliquotaNatura($doc, $body, $riepilogo, $label, '00429', '00430');

        $natura = $doc->value('Natura', $riepilogo) ?? '';
        if (str_starts_with($natura, 'N6') && $doc->value('EsigibilitaIVA', $riepilogo) === 'S') {
            yield InvoiceDocument::issue('00420', "{$label}: <Natura> {$natura} (inversione contabile) incompatibile con <EsigibilitaIVA> S (scissione dei pagamenti).", $riepilogo);
        }

        $imponibile = $doc->number('ImponibileImporto', $riepilogo);
        $imposta = $doc->number('Imposta', $riepilogo);
        if ($aliquota === null || $imponibile === null || $imposta === null) {
            return;
        }

        $attesa = round($imponibile * $aliquota / 100, 2);
        if (! Num::within($imposta, $attesa, self::TOLLERANZA_IMPOSTA)) {
            yield InvoiceDocument::issue('00421', sprintf('%s: 2.2.2.6 <Imposta> (%s) non calcolata correttamente: atteso %s (ImponibileImporto × AliquotaIVA / 100).', $label, Num::format($imposta), Num::format($attesa)), $doc->element('Imposta', $riepilogo));
        }
    }

    /**
     * Aliquote e nature delle linee e della cassa previdenziale, con gli importi imponibili.
     *
     * @return list<array{aliquota: string, natura: ?string, importo: float}>
     */
    private function sorgenti(InvoiceDocument $doc, DOMElement $body): array
    {
        $sorgenti = [];

        foreach ($doc->elements('DatiBeniServizi/DettaglioLinee', $body) as $linea) {
            $sorgenti[] = $this->sorgente($doc, $linea, 'PrezzoTotale');
        }

        foreach ($doc->elements('DatiGenerali/DatiGeneraliDocumento/DatiCassaPrevidenziale', $body) as $cassa) {
            $sorgenti[] = $this->sorgente($doc, $cassa, 'ImportoContributoCassa');
        }

        return array_values(array_filter($sorgenti));
    }

    /**
     * @return array{aliquota: string, natura: ?string, importo: float}|null
     */
    private function sorgente(InvoiceDocument $doc, DOMElement $element, string $campoImporto): ?array
    {
        $aliquota = $doc->number('AliquotaIVA', $element);
        if ($aliquota === null) {
            return null;
        }

        return [
            'aliquota' => Num::rateKey($aliquota),
            'natura' => $doc->value('Natura', $element),
            'importo' => $doc->number($campoImporto, $element) ?? 0.0,
        ];
    }

    /**
     * @param list<DOMElement> $riepiloghi
     * @param list<array{aliquota: string, natura: ?string, importo: float}> $sorgenti
     * @return iterable<ValidationIssue>
     */
    private function checkCorrispondenze(InvoiceDocument $doc, DOMElement $body, array $riepiloghi, array $sorgenti): iterable
    {
        $aliquoteSorgenti = array_values(array_unique(array_column($sorgenti, 'aliquota')));
        $natureSorgenti = array_values(array_unique(array_filter(array_column($sorgenti, 'natura'))));
        $aliquoteRiepilogo = [];
        $natureRiepilogo = [];

        foreach ($riepiloghi as $riepilogo) {
            $aliquota = $doc->number('AliquotaIVA', $riepilogo);
            $aliquoteRiepilogo[] = $aliquota !== null ? Num::rateKey($aliquota) : null;
            $natureRiepilogo[] = $doc->value('Natura', $riepilogo);
        }

        $datiBeni = $doc->element('DatiBeniServizi', $body);

        if (count($riepiloghi) < count($aliquoteSorgenti)) {
            yield InvoiceDocument::issue('00419', sprintf('2.2.2 <DatiRiepilogo>: %d blocchi presenti a fronte di %d aliquote IVA distinte nel documento.', count($riepiloghi), count($aliquoteSorgenti)), $datiBeni);
        }

        foreach (array_diff($aliquoteSorgenti, $aliquoteRiepilogo) as $aliquota) {
            yield InvoiceDocument::issue('00443', "AliquotaIVA {$aliquota} presente nelle linee/cassa ma non in alcun blocco <DatiRiepilogo>.", $datiBeni);
        }

        foreach (array_diff(array_filter($aliquoteRiepilogo), $aliquoteSorgenti) as $aliquota) {
            yield InvoiceDocument::issue('00443', "AliquotaIVA {$aliquota} presente in <DatiRiepilogo> ma non nelle linee/cassa.", $datiBeni);
        }

        foreach (array_diff($natureSorgenti, array_filter($natureRiepilogo)) as $natura) {
            yield InvoiceDocument::issue('00444', "Natura {$natura} presente nelle linee/cassa ma non in alcun blocco <DatiRiepilogo>.", $datiBeni);
        }

        foreach (array_diff(array_filter($natureRiepilogo), $natureSorgenti) as $natura) {
            yield InvoiceDocument::issue('00444', "Natura {$natura} presente in <DatiRiepilogo> ma non nelle linee/cassa.", $datiBeni);
        }
    }

    /**
     * Per ogni aliquota: somma ImponibileImporto = somma PrezzoTotale + contributi cassa + Arrotondamento.
     *
     * @param list<DOMElement> $riepiloghi
     * @param list<array{aliquota: string, natura: ?string, importo: float}> $sorgenti
     * @return iterable<ValidationIssue>
     */
    private function checkImponibili(InvoiceDocument $doc, DOMElement $body, array $riepiloghi, array $sorgenti): iterable
    {
        $attesi = [];
        foreach ($sorgenti as $sorgente) {
            $attesi[$sorgente['aliquota']] = ($attesi[$sorgente['aliquota']] ?? 0.0) + $sorgente['importo'];
        }

        $dichiarati = [];
        $nodi = [];
        foreach ($riepiloghi as $riepilogo) {
            $aliquota = $doc->number('AliquotaIVA', $riepilogo);
            if ($aliquota === null) {
                continue;
            }
            $key = Num::rateKey($aliquota);
            $dichiarati[$key] = ($dichiarati[$key] ?? 0.0) + ($doc->number('ImponibileImporto', $riepilogo) ?? 0.0);
            $attesi[$key] = ($attesi[$key] ?? 0.0) + ($doc->number('Arrotondamento', $riepilogo) ?? 0.0);
            $nodi[$key] ??= $riepilogo;
        }

        foreach ($dichiarati as $key => $imponibile) {
            $atteso = $attesi[$key];
            if (! Num::within($imponibile, $atteso, self::TOLLERANZA_IMPONIBILE)) {
                yield InvoiceDocument::issue('00422', sprintf('Riepilogo aliquota %s: 2.2.2.5 <ImponibileImporto> (%s) non calcolato correttamente: atteso %s (somma PrezzoTotale + contributi cassa + Arrotondamento, tolleranza 1 euro).', $key, Num::format($imponibile), Num::format($atteso)), $doc->element('ImponibileImporto', $nodi[$key]));
            }
        }
    }
}
