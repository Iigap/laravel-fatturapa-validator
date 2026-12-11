<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator;

final readonly class ValidationResult
{
    /**
     * @param list<ValidationIssue> $issues
     */
    public function __construct(
        public ?InvoiceFormat $format,
        public array $issues = [],
    ) {
    }

    public function isValid(): bool
    {
        return $this->errors() === [];
    }

    /** @return list<ValidationIssue> */
    public function errors(): array
    {
        return array_values(array_filter($this->issues, static fn (ValidationIssue $i): bool => $i->isError()));
    }

    /** @return list<ValidationIssue> */
    public function warnings(): array
    {
        return array_values(array_filter($this->issues, static fn (ValidationIssue $i): bool => ! $i->isError()));
    }

    public function hasCode(string $code): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->code === $code) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_values(array_unique(array_map(static fn (ValidationIssue $i): string => $i->code, $this->issues)));
    }

    /** @return list<string> */
    public function messages(): array
    {
        return array_map(static fn (ValidationIssue $i): string => (string) $i, $this->issues);
    }

    /**
     * @return array{valid: bool, format: ?string, errors: list<array<string, mixed>>, warnings: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'valid' => $this->isValid(),
            'format' => $this->format?->value,
            'errors' => array_map(static fn (ValidationIssue $i): array => $i->toArray(), $this->errors()),
            'warnings' => array_map(static fn (ValidationIssue $i): array => $i->toArray(), $this->warnings()),
        ];
    }
}
