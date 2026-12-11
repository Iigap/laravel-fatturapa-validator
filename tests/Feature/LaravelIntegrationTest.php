<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Iigap\FatturaPaValidator\FatturaValidator;
use Iigap\FatturaPaValidator\Laravel\Facades\FatturaPa;
use Iigap\FatturaPaValidator\Laravel\FatturaPaValidatorServiceProvider;
use Iigap\FatturaPaValidator\Laravel\Validation\ValidFatturaXml;
use Orchestra\Testbench\TestCase;

final class LaravelIntegrationTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../Fixtures';

    protected function getPackageProviders($app): array
    {
        return [FatturaPaValidatorServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['FatturaPa' => FatturaPa::class];
    }

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(self::FIXTURES . '/' . $name);
    }

    private static function invalidXml(): string
    {
        return str_replace('<Numero>FT-1/2025</Numero>', '<Numero>SENZA-CIFRE</Numero>', self::fixture('ordinaria_fpr12.xml'));
    }

    public function test_validatore_registrato_come_singleton(): void
    {
        $this->assertInstanceOf(FatturaValidator::class, $this->app->make(FatturaValidator::class));
        $this->assertSame($this->app->make(FatturaValidator::class), $this->app->make('fatturapa-validator'));
    }

    public function test_facade(): void
    {
        $this->assertTrue(FatturaPa::validate(self::fixture('ordinaria_fpr12.xml'))->isValid());
        $this->assertTrue(FatturaPa::validateFile(self::FIXTURES . '/semplificata_fsm10.xml')->isValid());
        $this->assertSame(['00425'], FatturaPa::validate(self::invalidXml())->codes());
    }

    public function test_regola_oggetto_su_stringa(): void
    {
        $ok = Validator::make(['xml' => self::fixture('ordinaria_fpr12.xml')], ['xml' => [new ValidFatturaXml()]]);
        $ko = Validator::make(['xml' => self::invalidXml()], ['xml' => [new ValidFatturaXml()]]);

        $this->assertTrue($ok->passes());
        $this->assertTrue($ko->fails());
        $this->assertStringContainsString('[00425]', $ko->errors()->first('xml'));
    }

    public function test_regola_oggetto_su_file_caricato(): void
    {
        $file = UploadedFile::fake()->createWithContent('fattura.xml', self::invalidXml());

        $validator = Validator::make(['fattura' => $file], ['fattura' => ['required', 'file', new ValidFatturaXml()]]);

        $this->assertTrue($validator->fails());
        $this->assertStringContainsString('00425', $validator->errors()->first('fattura'));
    }

    public function test_regola_rifiuta_valori_non_xml(): void
    {
        $validator = Validator::make(['xml' => ['array']], ['xml' => [new ValidFatturaXml()]]);

        $this->assertTrue($validator->fails());
    }

    public function test_regola_con_errore_di_configurazione_non_espone_percorsi(): void
    {
        $this->app['config']->set('fatturapa-validator.schemas.FPR12', '/schema/riservato/inesistente.xsd');
        $this->app->forgetInstance(FatturaValidator::class);

        $validator = Validator::make(['xml' => self::fixture('ordinaria_fpr12.xml')], ['xml' => [new ValidFatturaXml()]]);

        $this->assertTrue($validator->fails());
        $this->assertStringNotContainsString('riservato', $validator->errors()->first('xml'));
    }

    public function test_regola_stringa_fatturapa(): void
    {
        $this->assertTrue(Validator::make(['xml' => self::fixture('ordinaria_fpa12.xml')], ['xml' => 'fatturapa'])->passes());

        $ko = Validator::make(['xml' => self::invalidXml()], ['xml' => 'fatturapa']);
        $this->assertTrue($ko->fails());
        $this->assertStringContainsString('fattura elettronica', $ko->errors()->first('xml'));
    }

    public function test_config_codici_ignorati(): void
    {
        $this->app['config']->set('fatturapa-validator.ignored_codes', ['00425']);
        $this->app->forgetInstance(FatturaValidator::class);

        $this->assertTrue(FatturaPa::validate(self::invalidXml())->isValid());
    }

    public function test_config_disattiva_controlli_semantici(): void
    {
        $this->app['config']->set('fatturapa-validator.semantic_checks', false);
        $this->app->forgetInstance(FatturaValidator::class);

        $this->assertTrue(FatturaPa::validate(self::invalidXml())->isValid());
    }

    public function test_comando_file_valido(): void
    {
        $this->artisan('fatturapa:validate', ['paths' => [self::FIXTURES . '/ordinaria_fpr12.xml']])
            ->expectsOutputToContain('ordinaria_fpr12.xml (FPR12)')
            ->assertSuccessful();
    }

    public function test_comando_cartella(): void
    {
        $this->artisan('fatturapa:validate', ['paths' => [self::FIXTURES]])->assertSuccessful();
    }

    public function test_comando_file_non_valido_esce_con_errore(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'fpa') . '.xml';
        file_put_contents($path, self::invalidXml());

        try {
            $this->artisan('fatturapa:validate', ['paths' => [$path]])
                ->expectsOutputToContain('[00425]')
                ->assertFailed();

            $this->artisan('fatturapa:validate', ['paths' => [$path], '--ignore' => ['00425']])->assertSuccessful();
        } finally {
            @unlink($path);
        }
    }

    public function test_comando_output_json(): void
    {
        $this->artisan('fatturapa:validate', ['paths' => [self::FIXTURES . '/semplificata_fsm10.xml'], '--json' => true])
            ->expectsOutputToContain('"format": "FSM10"')
            ->assertSuccessful();
    }

    public function test_comando_cartella_con_estensione_maiuscola(): void
    {
        $dir = sys_get_temp_dir() . '/fpa-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir . '/FATTURA.XML', self::invalidXml());

        try {
            $this->artisan('fatturapa:validate', ['paths' => [$dir]])
                ->expectsOutputToContain('FATTURA.XML')
                ->assertFailed();
        } finally {
            @unlink($dir . '/FATTURA.XML');
            @rmdir($dir);
        }
    }

    public function test_comando_schema_mancante_non_va_in_crash(): void
    {
        $this->app['config']->set('fatturapa-validator.schemas.FPR12', '/schema/inesistente.xsd');
        $this->app->forgetInstance(FatturaValidator::class);

        $this->artisan('fatturapa:validate', ['paths' => [self::FIXTURES . '/ordinaria_fpr12.xml']])
            ->expectsOutputToContain('Schema XSD')
            ->assertFailed();
    }

    public function test_comando_senza_file(): void
    {
        $this->artisan('fatturapa:validate', ['paths' => ['/percorso/inesistente']])->assertFailed();
    }
}
