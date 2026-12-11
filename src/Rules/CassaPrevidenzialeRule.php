<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Rules;

use DOMElement;
use Iigap\FatturaPaValidator\Support\InvoiceDocument;
use Iigap\FatturaPaValidator\Support\ValidationContext;

/**
 * Dati cassa previdenziale (fattura ordinaria): 00413, 00414, 00424, 00445.
 */
final class CassaPrevidenzialeRule extends BodyRule
{
    protected function checkBody(InvoiceDocument $doc, DOMElement $body, ValidationContext $context): iterable
    {
        if ($doc->format->isSemplificata()) {
            return;
        }

        foreach ($doc->elements('DatiGenerali/DatiGeneraliDocumento/DatiCassaPrevidenziale', $body) as $cassa) {
            $label = 'Cassa previdenziale ' . ($doc->value('TipoCassa', $cassa) ?? '');
            yield from $this->checkAliquotaNatura($doc, $body, $cassa, trim($label), '00413', '00414', false);
        }
    }
}
