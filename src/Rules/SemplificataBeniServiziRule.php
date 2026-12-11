<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Rules;

use DOMElement;
use Iigap\FatturaPaValidator\Support\InvoiceDocument;
use Iigap\FatturaPaValidator\Support\Num;
use Iigap\FatturaPaValidator\Support\ValidationContext;
use Iigap\FatturaPaValidator\ValidationIssue;

/**
 * Beni/servizi della fattura semplificata: 00400, 00401, 00424, 00445, 00460.
 */
final class SemplificataBeniServiziRule extends BodyRule
{
    /** Limite art. 21-bis DPR 633/72 per la fattura semplificata. */
    public const LIMITE_IMPORTO = 400.00;

    /** Regimi per cui il limite non si applica: forfettario e franchigia transfrontaliera. */
    private const REGIMI_SENZA_LIMITE = ['RF19', 'RF20'];

    protected function checkBody(InvoiceDocument $doc, DOMElement $body, ValidationContext $context): iterable
    {
        if (! $doc->format->isSemplificata()) {
            return;
        }

        $totale = 0.0;
        foreach ($doc->elements('DatiBeniServizi', $body) as $bene) {
            $totale += $doc->number('Importo', $bene) ?? 0.0;
            yield from $this->checkIva($doc, $body, $bene);
        }

        yield from $this->checkLimite($doc, $body, $totale);
    }

    /** @return iterable<ValidationIssue> */
    private function checkIva(InvoiceDocument $doc, DOMElement $body, DOMElement $bene): iterable
    {
        $aliquota = $doc->number('DatiIVA/Aliquota', $bene);
        $imposta = $doc->number('DatiIVA/Imposta', $bene);
        $natura = $doc->value('Natura', $bene);
        $aliquotaZero = $aliquota !== null ? Num::isZero($aliquota) : Num::isZero($imposta);

        if ($aliquota !== null && $aliquota > 0 && $aliquota < 1) {
            yield InvoiceDocument::issue('00424', "2.2.3.2 <Aliquota> ({$aliquota}) non indicata in termini percentuali (es. 22.00 e non 0.22).", $bene);
        }

        if ($aliquotaZero && $natura === null) {
            yield InvoiceDocument::issue('00400', '2.2.4 <Natura> non presente a fronte di aliquota/imposta pari a zero.', $bene);
        }

        if ($aliquota !== null && ! Num::isZero($aliquota) && $natura !== null) {
            yield InvoiceDocument::issue('00401', "2.2.4 <Natura> ({$natura}) presente a fronte di 2.2.3.2 <Aliquota> diversa da zero.", $bene);
        }

        if ($this->isNaturaGenericaVietata($doc, $body, $natura)) {
            yield InvoiceDocument::issue('00445', "Codice natura generico {$natura} non più ammesso (usare il sottocodice, es. {$natura}.1).", $bene);
        }
    }

    /** @return iterable<ValidationIssue> */
    private function checkLimite(InvoiceDocument $doc, DOMElement $body, float $totale): iterable
    {
        $esente = $doc->element('DatiGenerali/DatiFatturaRettificata', $body) !== null
            || in_array($doc->regimeFiscale(), self::REGIMI_SENZA_LIMITE, true);

        if (! $esente && $totale > self::LIMITE_IMPORTO + 1e-9) {
            yield InvoiceDocument::issue('00460', sprintf('Importo totale (%s) superiore al limite di %s euro previsto per le fatture semplificate (art. 21-bis DPR 633/72).', Num::format($totale), Num::format(self::LIMITE_IMPORTO)), $doc->element('DatiBeniServizi', $body));
        }
    }
}
