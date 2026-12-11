<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Laravel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Iigap\FatturaPaValidator\FatturaValidator;
use Iigap\FatturaPaValidator\Laravel\Console\ValidateCommand;
use Iigap\FatturaPaValidator\Laravel\Validation\ValidFatturaXml;
use Iigap\FatturaPaValidator\Support\SchemaValidator;

final class FatturaPaValidatorServiceProvider extends ServiceProvider
{
    private const CONFIG = __DIR__ . '/../../config/fatturapa-validator.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'fatturapa-validator');

        $this->app->singleton(FatturaValidator::class, static function (Application $app): FatturaValidator {
            return self::buildValidator($app->make(Config::class));
        });

        $this->app->alias(FatturaValidator::class, 'fatturapa-validator');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([self::CONFIG => config_path('fatturapa-validator.php')], 'fatturapa-validator-config');
            $this->commands([ValidateCommand::class]);
        }

        $this->callAfterResolving('validator', static function ($factory): void {
            $factory->extend(
                'fatturapa',
                static fn (string $attribute, mixed $value): bool => ValidFatturaXml::passes($value),
                'Il campo :attribute non contiene una fattura elettronica XML valida.',
            );
        });
    }

    private static function buildValidator(Config $config): FatturaValidator
    {
        $validator = FatturaValidator::create()
            ->withSchemaValidator(
                SchemaValidator::withBundledSchemas()->withOverrides((array) $config->get('fatturapa-validator.schemas', [])),
            )
            ->withIgnoredCodes(array_values((array) $config->get('fatturapa-validator.ignored_codes', [])));

        return $config->get('fatturapa-validator.semantic_checks', true)
            ? $validator
            : $validator->withoutSemanticRules();
    }
}
