<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use Iigap\FatturaPaValidator\Rules\CassaPrevidenzialeRule;
use Iigap\FatturaPaValidator\Rules\DatiGeneraliRule;
use Iigap\FatturaPaValidator\Rules\DatiRiepilogoRule;
use Iigap\FatturaPaValidator\Rules\DatiTrasmissioneRule;
use Iigap\FatturaPaValidator\Rules\DettaglioLineeRule;
use Iigap\FatturaPaValidator\Rules\IdentificativiFiscaliRule;
use Iigap\FatturaPaValidator\Rules\Rule;
use Iigap\FatturaPaValidator\Rules\SemplificataBeniServiziRule;
use Iigap\FatturaPaValidator\Rules\TipoDocumentoRule;
use Iigap\FatturaPaValidator\Support\InvoiceDocument;
use Iigap\FatturaPaValidator\Support\SchemaValidator;
use Iigap\FatturaPaValidator\Support\ValidationContext;
use Iigap\FatturaPaValidator\Support\XmlLoader;

/**
 * Punto d'ingresso: valida un XML di fattura elettronica in tre fasi
 * (XML ben formato -> schema XSD -> controlli semantici SdI).
 * I controlli semantici girano solo se lo schema è rispettato, come fa lo SdI.
 *
 * L'oggetto è immutabile: i metodi with*() restituiscono una nuova istanza.
 */
final class FatturaValidator
{
    /**
     * @param list<Rule> $rules
     * @param list<string> $ignoredCodes
     */
    /** Fuso orario di riferimento per la data odierna (controllo 00403). */
    public const TIMEZONE = 'Europe/Rome';

    public function __construct(
        private readonly SchemaValidator $schemaValidator,
        private readonly array $rules,
        private readonly array $ignoredCodes = [],
        private readonly ?DateTimeImmutable $today = null,
        private readonly XmlLoader $loader = new XmlLoader(),
    ) {
    }

    public static function create(): self
    {
        return new self(SchemaValidator::withBundledSchemas(), self::defaultRules());
    }

    /**
     * @return list<Rule>
     */
    public static function defaultRules(): array
    {
        return [
            new DatiTrasmissioneRule(),
            new IdentificativiFiscaliRule(),
            new TipoDocumentoRule(),
            new DatiGeneraliRule(),
            new DettaglioLineeRule(),
            new CassaPrevidenzialeRule(),
            new DatiRiepilogoRule(),
            new SemplificataBeniServiziRule(),
        ];
    }

    /** @param list<Rule> $rules */
    public function withRules(array $rules): self
    {
        return new self($this->schemaValidator, $rules, $this->ignoredCodes, $this->today, $this->loader);
    }

    public function withRule(Rule $rule): self
    {
        return $this->withRules([...$this->rules, $rule]);
    }

    public function withoutSemanticRules(): self
    {
        return $this->withRules([]);
    }

    /**
     * Codici da non segnalare (es. ['00403']). Gli errori di formato (00200:
     * XML non ben formato o non conforme allo schema) non sono mai ignorabili.
     *
     * @param list<string> $codes
     */
    public function withIgnoredCodes(array $codes): self
    {
        return new self($this->schemaValidator, $this->rules, array_values($codes), $this->today, $this->loader);
    }

    /** Data di riferimento per il controllo 00403 (default: oggi). */
    public function withToday(DateTimeImmutable $today): self
    {
        return new self($this->schemaValidator, $this->rules, $this->ignoredCodes, $today, $this->loader);
    }

    public function withSchemaValidator(SchemaValidator $schemaValidator): self
    {
        return new self($schemaValidator, $this->rules, $this->ignoredCodes, $this->today, $this->loader);
    }

    public function validateFile(string $path): ValidationResult
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new ValidatorException("File non trovato o non leggibile: {$path}");
        }

        // Lettura limitata: un file oltre i 5 MB viene rifiutato senza caricarlo tutto in memoria.
        $xml = file_get_contents($path, false, null, 0, XmlLoader::MAX_READ_BYTES);
        if ($xml === false) {
            throw new ValidatorException("Impossibile leggere il file: {$path}");
        }

        return $this->validate($xml);
    }

    public function validate(string $xml): ValidationResult
    {
        [$dom, $issues] = $this->loader->load($xml);
        if ($dom === null) {
            return $this->result(null, $issues);
        }

        return $this->validateDocument($dom);
    }

    public function validateDocument(DOMDocument $dom): ValidationResult
    {
        $format = InvoiceDocument::detectFormat($dom);
        if ($format === null) {
            return $this->result(null, [ValidationIssue::error(
                XmlLoader::CODE,
                'Elemento radice non riconosciuto: attesi FatturaElettronica (namespace ' . InvoiceFormat::NS_ORDINARIA . ') o FatturaElettronicaSemplificata (namespace ' . InvoiceFormat::NS_SEMPLIFICATA . ').',
            )]);
        }

        $schemaIssues = $this->schemaValidator->validate($dom, $format);
        if ($schemaIssues !== []) {
            return $this->result($format, $schemaIssues);
        }

        return $this->result($format, $this->runRules(new InvoiceDocument($dom, $format)));
    }

    /**
     * @return list<ValidationIssue>
     */
    private function runRules(InvoiceDocument $doc): array
    {
        $context = new ValidationContext($this->today ?? new DateTimeImmutable('today', new DateTimeZone(self::TIMEZONE)));
        $issues = [];

        foreach ($this->rules as $rule) {
            foreach ($rule->check($doc, $context) as $issue) {
                $issues[] = $issue;
            }
        }

        return $issues;
    }

    /**
     * @param list<ValidationIssue> $issues
     */
    private function result(?InvoiceFormat $format, array $issues): ValidationResult
    {
        $kept = array_values(array_filter(
            $issues,
            fn (ValidationIssue $issue): bool => $issue->code === XmlLoader::CODE
                || ! in_array($issue->code, $this->ignoredCodes, true),
        ));

        return new ValidationResult($format, $kept);
    }
}
