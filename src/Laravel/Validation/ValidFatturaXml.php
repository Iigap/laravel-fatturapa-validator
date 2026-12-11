<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Laravel\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Iigap\FatturaPaValidator\FatturaValidator;
use Iigap\FatturaPaValidator\ValidationResult;
use Iigap\FatturaPaValidator\ValidatorException;
use SplFileInfo;

/**
 * Regola di validazione Laravel. Accetta il contenuto XML come stringa
 * oppure un file caricato (UploadedFile / SplFileInfo).
 *
 *   $request->validate(['fattura' => ['required', 'file', new ValidFatturaXml()]]);
 *   $request->validate(['xml' => 'required|string|fatturapa']);
 */
final class ValidFatturaXml implements ValidationRule
{
    private const MAX_MESSAGES = 5;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $result = self::run($value);
        } catch (ValidatorException $e) {
            // Errore di configurazione o di lettura: il dettaglio (percorsi inclusi)
            // va nei log, non nel messaggio mostrato all'utente.
            report($e);
            $fail('Impossibile verificare il campo :attribute in questo momento.');

            return;
        }

        if ($result === null) {
            $fail('Il campo :attribute deve contenere un file o un testo XML.');

            return;
        }

        foreach (array_slice($result->errors(), 0, self::MAX_MESSAGES) as $issue) {
            $fail(':attribute: ' . $issue);
        }

        $altri = count($result->errors()) - self::MAX_MESSAGES;
        if ($altri > 0) {
            $fail(":attribute: altri {$altri} errori.");
        }
    }

    public static function passes(mixed $value): bool
    {
        try {
            return self::run($value)?->isValid() ?? false;
        } catch (ValidatorException $e) {
            report($e);

            return false;
        }
    }

    private static function run(mixed $value): ?ValidationResult
    {
        $validator = app(FatturaValidator::class);

        if ($value instanceof SplFileInfo) {
            $path = $value->getRealPath();

            return $path === false ? null : $validator->validateFile($path);
        }

        return is_string($value) ? $validator->validate($value) : null;
    }
}
