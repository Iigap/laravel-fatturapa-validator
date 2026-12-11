<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Rules;

use DOMElement;
use Iigap\FatturaPaValidator\Support\InvoiceDocument;
use Iigap\FatturaPaValidator\Support\Num;
use Iigap\FatturaPaValidator\Support\ValidationContext;

/**
 * Coerenza tra TipoDocumento e soggetti: 00471, 00472, 00473, 00474, 00475.
 */
final class TipoDocumentoRule extends BodyRule
{
    private const SOGGETTI_DIVERSI_ORDINARIA = ['TD01', 'TD02', 'TD03', 'TD06', 'TD16', 'TD17', 'TD18', 'TD19', 'TD20', 'TD24', 'TD25', 'TD28', 'TD29'];
    private const SOGGETTI_DIVERSI_SEMPLIFICATA = ['TD07'];
    private const SOGGETTI_UGUALI = ['TD21', 'TD27'];
    private const CEDENTE_ESTERO = ['TD17', 'TD18', 'TD19', 'TD28'];
    private const CEDENTE_ITALIANO = ['TD29'];
    private const IDFISCALE_CESSIONARIO_OBBLIGATORIO = ['TD16', 'TD17', 'TD18', 'TD19', 'TD20', 'TD22', 'TD23', 'TD28', 'TD29'];

    protected function checkBody(InvoiceDocument $doc, DOMElement $body, ValidationContext $context): iterable
    {
        $tipo = $this->tipoDocumento($doc, $body);
        if ($tipo === null) {
            return;
        }

        $node = $doc->element('DatiGenerali/DatiGeneraliDocumento/TipoDocumento', $body);
        $cedente = $doc->cedente();
        $cessionario = $doc->cessionario();
        $stesso = $cedente->sameSubjectAs($cessionario);
        $diversi = $doc->format->isSemplificata() ? self::SOGGETTI_DIVERSI_SEMPLIFICATA : self::SOGGETTI_DIVERSI_ORDINARIA;

        if (in_array($tipo, $diversi, true) && $stesso) {
            yield InvoiceDocument::issue('00471', "Per TipoDocumento {$tipo} il cedente/prestatore non può essere uguale al cessionario/committente.", $node);
        }

        if ($doc->format->isSemplificata()) {
            return;
        }

        if (in_array($tipo, self::SOGGETTI_UGUALI, true) && ! $stesso) {
            yield InvoiceDocument::issue('00472', "Per TipoDocumento {$tipo} il cedente/prestatore deve essere uguale al cessionario/committente.", $node);
        }

        if (in_array($tipo, self::CEDENTE_ESTERO, true) && $cedente->isItalian()) {
            yield InvoiceDocument::issue('00473', "Per TipoDocumento {$tipo} l'IdPaese del cedente/prestatore deve essere diverso da IT.", $node);
        }

        if (in_array($tipo, self::CEDENTE_ITALIANO, true) && $cedente->isForeign()) {
            yield InvoiceDocument::issue('00473', "Per TipoDocumento {$tipo} l'IdPaese del cedente/prestatore deve essere IT.", $node);
        }

        if ($tipo === 'TD21' && $this->hasLineaAliquotaZero($doc, $body)) {
            yield InvoiceDocument::issue('00474', 'Per TipoDocumento TD21 non sono ammesse linee di dettaglio con AliquotaIVA pari a zero.', $node);
        }

        if (in_array($tipo, self::IDFISCALE_CESSIONARIO_OBBLIGATORIO, true) && ! $cessionario->hasIdFiscaleIva()) {
            yield InvoiceDocument::issue('00475', "Per TipoDocumento {$tipo} deve essere presente l'elemento 1.4.1.1 <IdFiscaleIVA> del cessionario/committente.", $node);
        }
    }

    private function hasLineaAliquotaZero(InvoiceDocument $doc, DOMElement $body): bool
    {
        foreach ($doc->elements('DatiBeniServizi/DettaglioLinee', $body) as $linea) {
            if (Num::isZero($doc->number('AliquotaIVA', $linea))) {
                return true;
            }
        }

        return false;
    }
}
