<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator;

/**
 * Singola anomalia rilevata. Il codice corrisponde, dove possibile, al codice
 * di errore restituito dal Sistema di Interscambio (es. "00423").
 */
final readonly class ValidationIssue
{
    public function __construct(
        public string $code,
        public string $message,
        public Severity $severity = Severity::Error,
        public ?string $path = null,
        public ?int $line = null,
    ) {
    }

    public static function error(string $code, string $message, ?string $path = null, ?int $line = null): self
    {
        return new self($code, $message, Severity::Error, $path, $line);
    }

    public static function warning(string $code, string $message, ?string $path = null, ?int $line = null): self
    {
        return new self($code, $message, Severity::Warning, $path, $line);
    }

    public function isError(): bool
    {
        return $this->severity === Severity::Error;
    }

    /**
     * @return array{code: string, message: string, severity: string, path: ?string, line: ?int}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'message' => $this->message,
            'severity' => $this->severity->value,
            'path' => $this->path,
            'line' => $this->line,
        ];
    }

    public function __toString(): string
    {
        $where = $this->line !== null ? " (riga {$this->line})" : '';

        return "[{$this->code}] {$this->message}{$where}";
    }
}
