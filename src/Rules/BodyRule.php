<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Rules;

use DateTimeImmutable;
use DOMElement;
use Iigap\FatturaPaValidator\Support\InvoiceDocument;
use Iigap\FatturaPaValidator\Support\Num;
use Iigap\FatturaPaValidator\Support\ValidationContext;
use Iigap\FatturaPaValidator\ValidationIssue;

/**
 * Regola applicata a ogni FatturaElettronicaBody (un file può contenere un lotto di fatture).
 */
abstract class BodyRule implements Rule
{
    /** Dal 1° gennaio 2021 non sono più ammessi i codici natura generici. */
    private const NATURA_GENERICA_DAL = '2021-01-01';

    public function check(InvoiceDocument $doc, ValidationContext $context): iterable
    {
        foreach ($doc->bodies() as $body) {
            yield from $this->checkBody($doc, $body, $context);
        }
    }

    /**
     * @return iterable<ValidationIssue>
     */
    abstract protected function checkBody(InvoiceDocument $doc, DOMElement $body, ValidationContext $context): iterable;

    protected function tipoDocumento(InvoiceDocument $doc, DOMElement $body): ?string
    {
        return $doc->value('DatiGenerali/DatiGeneraliDocumento/TipoDocumento', $body);
    }

    protected function dataDocumento(InvoiceDocument $doc, DOMElement $body): ?DateTimeImmutable
    {
        return self::parseDate($doc->value('DatiGenerali/DatiGeneraliDocumento/Data', $body));
    }

    protected function isNaturaGenericaVietata(InvoiceDocument $doc, DOMElement $body, ?string $natura): bool
    {
        if (! in_array($natura, ['N2', 'N3', 'N6'], true)) {
            return false;
        }

        $data = $this->dataDocumento($doc, $body);

        return $data !== null && $data >= new DateTimeImmutable(self::NATURA_GENERICA_DAL);
    }

    /**
     * Controlli comuni su AliquotaIVA/Natura di linee, cassa previdenziale e riepiloghi:
     * aliquota in percentuale (00424), natura obbligatoria/vietata, natura generica (00445).
     *
     * @return iterable<ValidationIssue>
     */
    protected function checkAliquotaNatura(
        InvoiceDocument $doc,
        DOMElement $body,
        DOMElement $element,
        string $label,
        string $codeNaturaMancante,
        string $codeNaturaPresente,
        bool $td16Ammette = true,
    ): iterable {
        $aliquota = $doc->number('AliquotaIVA', $element);
        $natura = $doc->value('Natura', $element);

        if ($aliquota !== null && $aliquota > 0 && $aliquota < 1) {
            yield InvoiceDocument::issue('00424', "{$label}: <AliquotaIVA> ({$aliquota}) non indicata in termini percentuali (es. 22.00 e non 0.22).", $element);
        }

        if (Num::isZero($aliquota) && $natura === null) {
            yield InvoiceDocument::issue($codeNaturaMancante, "{$label}: <Natura> non presente a fronte di <AliquotaIVA> pari a zero.", $element);
        }

        $eccezioneTd16 = $td16Ammette && $this->tipoDocumento($doc, $body) === 'TD16';
        if ($aliquota !== null && ! Num::isZero($aliquota) && $natura !== null && ! $eccezioneTd16) {
            yield InvoiceDocument::issue($codeNaturaPresente, "{$label}: <Natura> ({$natura}) presente a fronte di <AliquotaIVA> diversa da zero.", $element);
        }

        if ($this->isNaturaGenericaVietata($doc, $body, $natura)) {
            yield InvoiceDocument::issue('00445', "{$label}: codice natura generico {$natura} non più ammesso (usare il sottocodice, es. {$natura}.1).", $element);
        }
    }

    protected static function parseDate(?string $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        // xs:date ammette un fuso orario in coda (es. "2025-01-31Z", "2025-01-31+01:00"): si usa solo la data.
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));

        return $date === false ? null : $date;
    }
}
