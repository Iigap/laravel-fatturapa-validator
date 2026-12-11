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

    /** Byte da leggere da un file: il limite più il BOM e un byte per riconoscere il superamento. */
    public const MAX_READ_BYTES = self::MAX_BYTES + 4;

    /**
     * Numero massimo di attributi nel documento. Una fattura ne usa poche decine
     * (radice e firma); libxml < 2.12 impiega tempo quadratico sugli attributi di
     * uno stesso elemento, quindi un file con migliaia di attributi blocca la CPU.
     */
    public const MAX_ATTRIBUTES = 1000;

    private const XML_SPACE = '\\x09\\x0A\\x0D\\x20';

    /** Spazio, nome, "=", virgoletta: la forma di ogni attributo XML. */
    private const ATTRIBUTE_PATTERN = '/[' . self::XML_SPACE . '][^' . self::XML_SPACE . '=<>"\']++[' . self::XML_SPACE . ']*+=[' . self::XML_SPACE . ']*+["\']/';

    /** Firme iniziali delle codifiche non compatibili con ASCII riconosciute da libxml. */
    private const WIDE_ENCODINGS = [
        "\x00\x00\xFE\xFF" => 'UTF-32BE',
        "\xFF\xFE\x00\x00" => 'UTF-32LE',
        "\x00\x00\x00<" => 'UTF-32BE',
        "<\x00\x00\x00" => 'UTF-32LE',
        "\xFE\xFF" => 'UTF-16BE',
        "\xFF\xFE" => 'UTF-16LE',
        "\x00<" => 'UTF-16BE',
        "<\x00" => 'UTF-16LE',
    ];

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

        $issue = $this->checkStructureLimits($xml);
        if ($issue !== null) {
            return [null, [$issue]];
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

    /**
     * Controllo testuale prima del parsing, per non consegnare a libxml input
     * costruiti per esaurire la CPU.
     */
    private function checkStructureLimits(string $xml): ?ValidationIssue
    {
        $text = $this->toAsciiCompatible($xml);
        if ($text === null) {
            return ValidationIssue::error(self::CODE, 'Codifica del file non riconosciuta: usare UTF-8.');
        }

        $attributes = preg_match_all(self::ATTRIBUTE_PATTERN, $text);
        if ($attributes === false || $attributes > self::MAX_ATTRIBUTES) {
            return ValidationIssue::error(
                self::CODE,
                'Il file contiene troppi attributi XML (oltre ' . self::MAX_ATTRIBUTES . '): struttura non compatibile con una fattura elettronica.',
            );
        }

        return null;
    }

    /**
     * Restituisce un testo in cui i caratteri di markup (<, >, =, virgolette, spazi)
     * sono i byte ASCII corrispondenti: converte UTF-16/UTF-32 in UTF-8, lascia
     * com'è un input compatibile con ASCII (UTF-8, ISO-8859-*), null se la codifica
     * non è riconosciuta.
     */
    private function toAsciiCompatible(string $xml): ?string
    {
        foreach (self::WIDE_ENCODINGS as $signature => $encoding) {
            if (str_starts_with($xml, $signature)) {
                return mb_convert_encoding($xml, 'UTF-8', $encoding);
            }
        }

        return str_starts_with(ltrim($xml), '<') && ! str_contains($xml, "\x00") ? $xml : null;
    }

    private function stripBom(string $xml): string
    {
        return str_starts_with($xml, self::UTF8_BOM) ? substr($xml, strlen(self::UTF8_BOM)) : $xml;
    }
}
