<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Rules;

use Iigap\FatturaPaValidator\InvoiceFormat;
use Iigap\FatturaPaValidator\Support\InvoiceDocument;
use Iigap\FatturaPaValidator\Support\ValidationContext;

/**
 * 00428, 00427, 00313.
 */
final class DatiTrasmissioneRule implements Rule
{
    private const DESTINATARIO_ESTERO = 'XXXXXXX';

    public function check(InvoiceDocument $doc, ValidationContext $context): iterable
    {
        $trasmissione = $doc->datiTrasmissione();
        if ($trasmissione === null) {
            return;
        }

        $formato = $doc->value('FormatoTrasmissione', $trasmissione);
        $codice = $doc->value('CodiceDestinatario', $trasmissione) ?? '';
        $codiceNode = $doc->element('CodiceDestinatario', $trasmissione);

        if ($formato !== $doc->versione()) {
            yield InvoiceDocument::issue('00428', "1.1.3 <FormatoTrasmissione> ({$formato}) non coerente con il valore dell'attributo versione ({$doc->versione()}).", $doc->element('FormatoTrasmissione', $trasmissione));
        }

        if ($formato === InvoiceFormat::FPA12->value && strlen($codice) === 7) {
            yield InvoiceDocument::issue('00427', '1.1.4 <CodiceDestinatario> di 7 caratteri non ammesso per FPA12 (il codice ufficio IPA è di 6 caratteri).', $codiceNode);
        }

        if ($formato === InvoiceFormat::FPR12->value && strlen($codice) === 6) {
            yield InvoiceDocument::issue('00427', '1.1.4 <CodiceDestinatario> di 6 caratteri non ammesso per FPR12 (usare il codice SdI di 7 caratteri).', $codiceNode);
        }

        if ($codice === self::DESTINATARIO_ESTERO && ! $doc->cessionario()->isForeign()) {
            yield InvoiceDocument::issue('00313', '1.1.4 <CodiceDestinatario> "XXXXXXX" ammesso solo verso soggetti non residenti: IdFiscaleIVA del cessionario deve essere presente con IdPaese diverso da IT.', $codiceNode);
        }
    }
}
