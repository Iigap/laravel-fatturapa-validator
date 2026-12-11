<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Rules;

use DOMElement;
use Iigap\FatturaPaValidator\Support\InvoiceDocument;
use Iigap\FatturaPaValidator\Support\TaxCode;
use Iigap\FatturaPaValidator\Support\ValidationContext;
use Iigap\FatturaPaValidator\ValidationIssue;

/**
 * Controlli formali su partite IVA e codici fiscali italiani (00300, 00301, 00303,
 * 00305, 00306) e sulla presenza/coerenza degli identificativi (00417, 00476).
 */
final class IdentificativiFiscaliRule implements Rule
{
    private const RAPPRESENTANTI_ORDINARIA = [
        'FatturaElettronicaHeader/RappresentanteFiscale/DatiAnagrafici/IdFiscaleIVA',
        'FatturaElettronicaHeader/CessionarioCommittente/RappresentanteFiscale/IdFiscaleIVA',
    ];

    private const RAPPRESENTANTI_SEMPLIFICATA = [
        'FatturaElettronicaHeader/CedentePrestatore/RappresentanteFiscale/IdFiscaleIVA',
        'FatturaElettronicaHeader/CessionarioCommittente/AltriDatiIdentificativi/RappresentanteFiscale/IdFiscaleIVA',
    ];

    public function check(InvoiceDocument $doc, ValidationContext $context): iterable
    {
        yield from $this->checkTrasmittente($doc);
        yield from $this->checkCedente($doc);
        yield from $this->checkCessionario($doc);
        yield from $this->checkRappresentanti($doc);
    }

    /** @return iterable<ValidationIssue> */
    private function checkTrasmittente(InvoiceDocument $doc): iterable
    {
        $node = $doc->element('FatturaElettronicaHeader/DatiTrasmissione/IdTrasmittente');
        if ($node === null || $doc->value('IdPaese', $node) !== 'IT') {
            return;
        }

        $codice = $doc->value('IdCodice', $node) ?? '';
        if (! TaxCode::isValidCodiceFiscale($codice)) {
            yield InvoiceDocument::issue('00300', "1.1.1.2 <IdCodice> del trasmittente ({$codice}) non è un codice fiscale o una partita IVA formalmente valida.", $node);
        }
    }

    /** @return iterable<ValidationIssue> */
    private function checkCedente(InvoiceDocument $doc): iterable
    {
        $cedente = $doc->cedente();
        if ($cedente->isItalian() && ! TaxCode::isValidPartitaIva((string) $cedente->idCodice)) {
            yield InvoiceDocument::issue('00301', "<IdCodice> del cedente/prestatore ({$cedente->idCodice}) non è una partita IVA formalmente valida.", $cedente->idFiscaleIvaNode);
        }
    }

    /** @return iterable<ValidationIssue> */
    private function checkCessionario(InvoiceDocument $doc): iterable
    {
        $cessionario = $doc->cessionario();

        if (! $cessionario->hasIdFiscaleIva() && $cessionario->codiceFiscale === null) {
            yield InvoiceDocument::issue('00417', '<IdFiscaleIVA> e <CodiceFiscale> del cessionario/committente non valorizzati (almeno uno dei due deve esserlo).', $cessionario->container);
        }

        if ($cessionario->isItalian() && ! TaxCode::isValidPartitaIva((string) $cessionario->idCodice)) {
            yield InvoiceDocument::issue('00305', "<IdCodice> del cessionario/committente ({$cessionario->idCodice}) non è una partita IVA formalmente valida.", $cessionario->idFiscaleIvaNode);
        }

        if ($cessionario->codiceFiscale !== null && ! TaxCode::isValidCodiceFiscale($cessionario->codiceFiscale)) {
            yield InvoiceDocument::issue('00306', "<CodiceFiscale> del cessionario/committente ({$cessionario->codiceFiscale}) non è formalmente valido.", $cessionario->codiceFiscaleNode);
        }

        if ($cessionario->isForeign() && $doc->cedente()->isForeign()) {
            yield InvoiceDocument::issue('00476', '<IdPaese> del cedente/prestatore e del cessionario/committente non possono essere entrambi diversi da IT.', $cessionario->idFiscaleIvaNode);
        }
    }

    /** @return iterable<ValidationIssue> */
    private function checkRappresentanti(InvoiceDocument $doc): iterable
    {
        $paths = $doc->format->isSemplificata() ? self::RAPPRESENTANTI_SEMPLIFICATA : self::RAPPRESENTANTI_ORDINARIA;

        foreach ($paths as $path) {
            $node = $doc->element($path);
            if ($node instanceof DOMElement && $doc->value('IdPaese', $node) === 'IT') {
                $codice = $doc->value('IdCodice', $node) ?? '';
                if (! TaxCode::isValidPartitaIva($codice)) {
                    yield InvoiceDocument::issue('00303', "<IdCodice> del rappresentante fiscale ({$codice}) non è una partita IVA formalmente valida.", $node);
                }
            }
        }
    }
}
