<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Iigap\FatturaPaValidator\FatturaValidator;

/**
 * @method static \Iigap\FatturaPaValidator\ValidationResult validate(string $xml)
 * @method static \Iigap\FatturaPaValidator\ValidationResult validateFile(string $path)
 * @method static \Iigap\FatturaPaValidator\ValidationResult validateDocument(\DOMDocument $dom)
 *
 * @see FatturaValidator
 */
final class FatturaPa extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return FatturaValidator::class;
    }
}
