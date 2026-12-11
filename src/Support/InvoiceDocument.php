<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Iigap\FatturaPaValidator\InvoiceFormat;
use Iigap\FatturaPaValidator\ValidationIssue;

/**
 * Accesso in sola lettura alla fattura. Gli elementi figli della radice non
 * hanno namespace (elementFormDefault="unqualified"), quindi i percorsi XPath
 * relativi funzionano senza prefissi.
 */
final class InvoiceDocument
{
    private readonly DOMXPath $xpath;

    public function __construct(
        public readonly DOMDocument $dom,
        public readonly InvoiceFormat $format,
    ) {
        $this->xpath = new DOMXPath($dom);
    }

    /**
     * Riconosce il formato da radice e namespace, senza ancora validarlo.
     */
    public static function detectFormat(DOMDocument $dom): ?InvoiceFormat
    {
        $root = $dom->documentElement;
        if ($root === null) {
            return null;
        }

        $versione = strtoupper(trim($root->getAttribute('versione')));
        $declared = InvoiceFormat::tryFrom($versione);

        if ($root->localName === 'FatturaElettronicaSemplificata' && $root->namespaceURI === InvoiceFormat::NS_SEMPLIFICATA) {
            return InvoiceFormat::FSM10;
        }

        if ($root->localName === 'FatturaElettronica' && $root->namespaceURI === InvoiceFormat::NS_ORDINARIA) {
            return $declared === InvoiceFormat::FPA12 ? InvoiceFormat::FPA12 : InvoiceFormat::FPR12;
        }

        return null;
    }

    public function root(): DOMElement
    {
        /** @var DOMElement */
        return $this->dom->documentElement;
    }

    public function versione(): string
    {
        return trim($this->root()->getAttribute('versione'));
    }

    /**
     * @return list<DOMElement>
     */
    public function elements(string $path, ?DOMNode $context = null): array
    {
        $result = $this->xpath->query($path, $context ?? $this->root());
        if ($result === false) {
            return [];
        }

        $elements = [];
        foreach ($result as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    public function element(string $path, ?DOMNode $context = null): ?DOMElement
    {
        return $this->elements($path, $context)[0] ?? null;
    }

    public function value(string $path, ?DOMNode $context = null): ?string
    {
        $element = $this->element($path, $context);
        if ($element === null) {
            return null;
        }

        $value = trim($element->textContent);

        return $value === '' ? null : $value;
    }

    public function number(string $path, ?DOMNode $context = null): ?float
    {
        return Num::parse($this->value($path, $context));
    }

    /** @return list<DOMElement> */
    public function bodies(): array
    {
        return $this->elements('FatturaElettronicaBody');
    }

    public function datiTrasmissione(): ?DOMElement
    {
        return $this->element('FatturaElettronicaHeader/DatiTrasmissione');
    }

    public function cedente(): Party
    {
        $base = $this->format->isSemplificata()
            ? 'FatturaElettronicaHeader/CedentePrestatore'
            : 'FatturaElettronicaHeader/CedentePrestatore/DatiAnagrafici';

        return $this->party($base);
    }

    public function cessionario(): Party
    {
        $base = $this->format->isSemplificata()
            ? 'FatturaElettronicaHeader/CessionarioCommittente/IdentificativiFiscali'
            : 'FatturaElettronicaHeader/CessionarioCommittente/DatiAnagrafici';

        return $this->party($base);
    }

    public function regimeFiscale(): ?string
    {
        $path = $this->format->isSemplificata()
            ? 'FatturaElettronicaHeader/CedentePrestatore/RegimeFiscale'
            : 'FatturaElettronicaHeader/CedentePrestatore/DatiAnagrafici/RegimeFiscale';

        return $this->value($path);
    }

    public function party(string $basePath): Party
    {
        $container = $this->element($basePath);
        $idNode = $container !== null ? $this->element('IdFiscaleIVA', $container) : null;
        $cfNode = $container !== null ? $this->element('CodiceFiscale', $container) : null;

        return new Party(
            idPaese: $idNode !== null ? $this->value('IdPaese', $idNode) : null,
            idCodice: $idNode !== null ? $this->value('IdCodice', $idNode) : null,
            codiceFiscale: $cfNode !== null ? (trim($cfNode->textContent) ?: null) : null,
            idFiscaleIvaNode: $idNode,
            codiceFiscaleNode: $cfNode,
            container: $container,
        );
    }

    public static function issue(string $code, string $message, ?DOMNode $node = null): ValidationIssue
    {
        return ValidationIssue::error($code, $message, self::pathOf($node), $node?->getLineNo() ?: null);
    }

    public static function warning(string $code, string $message, ?DOMNode $node = null): ValidationIssue
    {
        return ValidationIssue::warning($code, $message, self::pathOf($node), $node?->getLineNo() ?: null);
    }

    private static function pathOf(?DOMNode $node): ?string
    {
        return $node?->getNodePath();
    }
}
