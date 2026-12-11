<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Support;

use DOMDocument;
use Iigap\FatturaPaValidator\ValidationIssue;
use LibXMLError;

/**
 * Carica l'XML in modo sicuro: niente accesso alla rete, niente DTD
 * (protezione da XXE e "billion laughs").
 */
final class XmlLoader
{
    public const CODE = '00200';

    private const UTF8_BOM = "\xEF\xBB\xBF";

    /** Limite dimensionale dei file accettati dallo SdI. */
    public const MAX_BYTES = 5 * 1024 * 1024;

    /**
     * @return array{0: ?DOMDocument, 1: list<ValidationIssue>}
     */
    public function load(string $xml): array
    {
        $xml = $this->stripBom($xml);

        if (strlen($xml) > self::MAX_BYTES) {
            return [null, [ValidationIssue::error(self::CODE, 'File di dimensione superiore a 5 MB, limite ammesso dal Sistema di Interscambio.')]];
        }

        if (trim($xml) === '') {
            return [null, [ValidationIssue::error(self::CODE, 'Il contenuto XML è vuoto.')]];
        }

        if (preg_match('/<!DOCTYPE/i', $xml) === 1) {
            return [null, [ValidationIssue::error(self::CODE, 'Dichiarazioni DOCTYPE non ammesse nel file fattura.')]];
        }

        return $this->parse($xml);
    }

    /**
     * @return array{0: ?DOMDocument, 1: list<ValidationIssue>}
     */
    private function parse(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        $offset = $previous ? count(libxml_get_errors()) : 0;
        if (! $previous) {
            libxml_clear_errors();
        }

        try {
            $dom = new DOMDocument();
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
            $issues = self::collectLibxmlErrors('XML non ben formato', $offset);

            if (! $loaded) {
                return [null, $issues === [] ? [ValidationIssue::error(self::CODE, 'XML non ben formato.')] : $issues];
            }

            // Controllo sul documento già analizzato: copre anche codifiche diverse da
            // UTF-8 (es. UTF-16) che sfuggono al controllo testuale. Le entità non
            // vengono espanse finché nessuno legge il contenuto.
            if ($dom->doctype !== null) {
                return [null, [ValidationIssue::error(self::CODE, 'Dichiarazioni DOCTYPE non ammesse nel file fattura.')]];
            }

            return [$dom, []];
        } finally {
            if (! $previous) {
                libxml_clear_errors();
            }
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * @return list<ValidationIssue>
     */
    public static function collectLibxmlErrors(string $prefix, int $offset = 0): array
    {
        return array_map(
            static fn (LibXMLError $e): ValidationIssue => ValidationIssue::error(
                self::CODE,
                $prefix . ': ' . trim($e->message),
                null,
                $e->line > 0 ? $e->line : null,
            ),
            array_values(array_filter(
                array_slice(libxml_get_errors(), $offset),
                static fn (LibXMLError $e): bool => $e->level !== LIBXML_ERR_WARNING,
            )),
        );
    }

    private function stripBom(string $xml): string
    {
        return str_starts_with($xml, self::UTF8_BOM) ? substr($xml, strlen(self::UTF8_BOM)) : $xml;
    }
}
