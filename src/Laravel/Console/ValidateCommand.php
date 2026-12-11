<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Laravel\Console;

use Illuminate\Console\Command;
use Iigap\FatturaPaValidator\FatturaValidator;
use Iigap\FatturaPaValidator\ValidationIssue;
use Iigap\FatturaPaValidator\ValidationResult;
use Iigap\FatturaPaValidator\ValidatorException;

final class ValidateCommand extends Command
{
    protected $signature = 'fatturapa:validate
        {paths* : File XML o cartelle da validare}
        {--json : Output in formato JSON}
        {--ignore=* : Codici di errore da ignorare (es. --ignore=00403)}';

    protected $description = 'Valida file XML di fattura elettronica (schema XSD e controlli SdI)';

    public function handle(FatturaValidator $validator): int
    {
        $ignore = (array) $this->option('ignore');
        if ($ignore !== []) {
            $validator = $validator->withIgnoredCodes(array_values($ignore));
        }

        $files = $this->collectFiles((array) $this->argument('paths'));
        if ($files === []) {
            $this->error('Nessun file XML trovato.');

            return self::FAILURE;
        }

        $results = [];
        $failures = [];
        foreach ($files as $file) {
            try {
                $results[$file] = $validator->validateFile($file);
            } catch (ValidatorException $e) {
                $failures[$file] = $e->getMessage();
            }
        }

        $this->option('json') ? $this->printJson($results, $failures) : $this->printText($results, $failures);

        $invalid = array_filter($results, static fn (ValidationResult $r): bool => ! $r->isValid());

        return $invalid === [] && $failures === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param list<string> $paths
     * @return list<string>
     */
    private function collectFiles(array $paths): array
    {
        $files = [];
        foreach ($paths as $path) {
            if (is_dir($path)) {
                $files = [...$files, ...$this->xmlFilesIn($path)];
            } elseif (is_file($path)) {
                $files[] = $path;
            } else {
                $this->warn("Percorso non trovato: {$path}");
            }
        }

        return array_values(array_unique($files));
    }

    /** @return list<string> */
    private function xmlFilesIn(string $dir): array
    {
        $entries = scandir($dir) ?: [];
        $dir = rtrim($dir, '/');
        $files = array_filter(
            $entries,
            static fn (string $e): bool => strtolower(pathinfo($e, PATHINFO_EXTENSION)) === 'xml' && is_file("{$dir}/{$e}"),
        );

        return array_values(array_map(static fn (string $e): string => "{$dir}/{$e}", $files));
    }

    /**
     * @param array<string, ValidationResult> $results
     * @param array<string, string> $failures
     */
    private function printJson(array $results, array $failures): void
    {
        $data = array_map(static fn (ValidationResult $r): array => $r->toArray(), $results);
        foreach ($failures as $file => $message) {
            $data[$file] = ['valid' => false, 'format' => null, 'exception' => $message];
        }
        $this->line((string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param array<string, ValidationResult> $results
     * @param array<string, string> $failures
     */
    private function printText(array $results, array $failures): void
    {
        foreach ($failures as $file => $message) {
            $this->error("✘ {$file}: {$message}");
        }

        foreach ($results as $file => $result) {
            $format = $result->format?->value ?? '?';

            if ($result->isValid()) {
                $this->info("✔ {$file} ({$format})");
            } else {
                $this->error("✘ {$file} ({$format}): " . count($result->errors()) . ' errori');
            }

            foreach ($result->issues as $issue) {
                $this->line('   ' . ($issue->isError() ? 'ERRORE ' : 'AVVISO ') . $this->describe($issue));
            }
        }
    }

    private function describe(ValidationIssue $issue): string
    {
        return (string) $issue . ($issue->path !== null ? "\n          {$issue->path}" : '');
    }
}
