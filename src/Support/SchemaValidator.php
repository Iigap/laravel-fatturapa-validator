<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Support;

use DOMDocument;
use Iigap\FatturaPaValidator\InvoiceFormat;
use Iigap\FatturaPaValidator\ValidationIssue;
use Iigap\FatturaPaValidator\ValidatorException;

/**
 * Validazione XSD con gli schemi ufficiali dell'Agenzia delle Entrate.
 */
final class SchemaValidator
{
    /**
     * @param array<string, string> $schemas percorso XSD per formato (chiave = InvoiceFormat::value)
     */
    public function __construct(private readonly array $schemas)
    {
    }

    public static function withBundledSchemas(): self
    {
        $dir = dirname(__DIR__, 2) . '/resources/schemas/v1.2.3';

        return new self([
            InvoiceFormat::FPA12->value => $dir . '/Schema_VFPA12_V1.2.3.xsd',
            InvoiceFormat::FPR12->value => $dir . '/Schema_VFPR12_v1.2.3.xsd',
            InvoiceFormat::FSM10->value => $dir . '/Schema_VFSM10v_1.0.2.xsd',
        ]);
    }

    /**
     * @param array<string, string> $overrides
     */
    public function withOverrides(array $overrides): self
    {
        return new self(array_merge($this->schemas, array_filter($overrides)));
    }

    /**
     * @return list<ValidationIssue>
     */
    public function validate(DOMDocument $dom, InvoiceFormat $format): array
    {
        $schema = $this->schemaFor($format);
        $previous = libxml_use_internal_errors(true);
        $offset = $previous ? count(libxml_get_errors()) : 0;
        if (! $previous) {
            libxml_clear_errors();
        }

        try {
            $valid = $dom->schemaValidate($schema);
            $issues = XmlLoader::collectLibxmlErrors('Non conforme allo schema XSD', $offset);

            if (! $valid && $issues === []) {
                return [ValidationIssue::error(XmlLoader::CODE, 'File non conforme allo schema XSD.')];
            }

            return $issues;
        } finally {
            if (! $previous) {
                libxml_clear_errors();
            }
            libxml_use_internal_errors($previous);
        }
    }

    private function schemaFor(InvoiceFormat $format): string
    {
        $path = $this->schemas[$format->value] ?? null;

        if ($path === null || ! is_file($path) || ! is_readable($path)) {
            throw new ValidatorException("Schema XSD per il formato {$format->value} non trovato: " . ($path ?? '(non configurato)'));
        }

        return $path;
    }
}
