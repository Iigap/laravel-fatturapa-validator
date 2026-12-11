# Laravel FatturaPA Validator

[![tests](https://github.com/Iigap/laravel-fatturapa-validator/actions/workflows/tests.yml/badge.svg)](https://github.com/Iigap/laravel-fatturapa-validator/actions/workflows/tests.yml)

Verifica i file XML di **fattura elettronica** prima dell'invio al Sistema di Interscambio (SdI):

1. **XML ben formato**, con caricamento sicuro (niente DTD, niente accesso alla rete);
2. **schema XSD** ufficiale dell'Agenzia delle Entrate;
3. **controlli semantici** che lo SdI applica e che si possono eseguire offline (calcoli, coerenze, codici natura, partite IVA, ecc.).

Ogni anomalia riporta, quando esiste, lo **stesso codice di errore dello SdI** (es. `00423`), il percorso XPath e il numero di riga.

Formati supportati:

| Formato | Radice | Schema |
|---|---|---|
| FPA12 – fattura ordinaria verso PA | `FatturaElettronica` | v1.2.3 |
| FPR12 – fattura ordinaria verso privati | `FatturaElettronica` | v1.2.3 |
| FSM10 – fattura semplificata | `FatturaElettronicaSemplificata` | v1.0.2 |

Il nucleo non dipende da Laravel: si può usare in qualsiasi progetto PHP ≥ 8.2. Con Laravel (12, 13) si registra da solo tramite package discovery.

## Installazione

```bash
composer require iigap/laravel-fatturapa-validator
```

Configurazione opzionale:

```bash
php artisan vendor:publish --tag=fatturapa-validator-config
```

## Uso

### PHP puro

```php
use Iigap\FatturaPaValidator\FatturaValidator;

$result = FatturaValidator::create()->validate($xml);   // oppure ->validateFile($path)

if (! $result->isValid()) {
    foreach ($result->errors() as $error) {
        echo $error, PHP_EOL;   // [00423] Linea 1: 2.2.1.11 <PrezzoTotale> (170.00) non calcolato correttamente: atteso 180.00 ... (riga 74)
        // $error->code, $error->message, $error->path, $error->line
    }
}

$result->format;     // InvoiceFormat::FPR12
$result->codes();    // ['00423', '00422']
$result->toArray();  // pronto per una risposta JSON
```

Il validatore è immutabile; si personalizza con i metodi `with*()`:

```php
$validator = FatturaValidator::create()
    ->withIgnoredCodes(['00403'])             // es. accetta date future in test
    ->withToday(new DateTimeImmutable('2025-06-01'))
    ->withRule(new MiaRegola());               // implementa Iigap\FatturaPaValidator\Rules\Rule

FatturaValidator::create()->withoutSemanticRules(); // solo XSD
```

### Laravel

Facade:

```php
use Iigap\FatturaPaValidator\Laravel\Facades\FatturaPa;

$result = FatturaPa::validate($fattura->toXml());
```

Iniezione delle dipendenze:

```php
public function __construct(private FatturaValidator $validator) {}
```

Regola di validazione (stringa XML o file caricato):

```php
use Iigap\FatturaPaValidator\Laravel\Validation\ValidFatturaXml;

$request->validate([
    'fattura' => ['required', 'file', new ValidFatturaXml()],
]);

// oppure in forma stringa
$request->validate(['xml' => 'required|string|fatturapa']);
```

Comando artisan, utile anche in CI per controllare le fatture generate:

```bash
php artisan fatturapa:validate storage/fatture/IT01234567897_00001.xml
php artisan fatturapa:validate storage/fatture --json
php artisan fatturapa:validate storage/fatture --ignore=00403
```

Esce con codice 1 se almeno un file non è valido.

Un test nel progetto che genera le fatture:

```php
public function test_la_fattura_generata_e_valida(): void
{
    $xml = app(GeneratoreFattura::class)->genera($ordine);

    $result = FatturaPa::validate($xml);

    $this->assertTrue($result->isValid(), implode("\n", $result->messages()));
}
```

### Configurazione

`config/fatturapa-validator.php`:

| Chiave | Default | Descrizione |
|---|---|---|
| `semantic_checks` | `true` | Se `false` verifica solo lo schema XSD |
| `ignored_codes` | `[]` | Codici da non segnalare |
| `schemas.FPA12` / `FPR12` / `FSM10` | `null` | Percorso di un XSD alternativo |

Quando l'Agenzia pubblica nuove specifiche si possono adottare subito i nuovi XSD indicandoli in `schemas`, senza attendere un rilascio del pacchetto.

## Controlli eseguiti

I controlli semantici partono solo se lo schema XSD è rispettato, come fa lo SdI. Errori XSD e XML non ben formato hanno codice `00200`.

| Codice | Controllo | Formati |
|---|---|---|
| 00300 | IdTrasmittente italiano: codice fiscale/partita IVA formalmente valido | tutti |
| 00301 | Partita IVA del cedente formalmente valida | tutti |
| 00303 | Partita IVA dei rappresentanti fiscali formalmente valida | tutti |
| 00305 / 00306 | Partita IVA / codice fiscale del cessionario formalmente validi | tutti |
| 00313 | `CodiceDestinatario` = `XXXXXXX` solo verso cessionari esteri | tutti |
| 00400 / 00401 | Natura obbligatoria con aliquota zero, vietata altrimenti (eccezione TD16) | tutti |
| 00403 | Data documento non futura | tutti |
| 00411 / 00415 | `DatiRitenuta` presente se linee o cassa sono soggette a ritenuta | ordinaria |
| 00413 / 00414 | Natura/aliquota della cassa previdenziale | ordinaria |
| 00417 | Cessionario con almeno IdFiscaleIVA o CodiceFiscale | tutti |
| 00418 | Data della nota di credito (TD04) / rettifica non antecedente al documento collegato | tutti |
| 00419 | Un riepilogo per ogni aliquota | ordinaria |
| 00420 | Natura N6.x incompatibile con scissione dei pagamenti | ordinaria |
| 00421 | `Imposta` = imponibile × aliquota (tolleranza 0,01) | ordinaria |
| 00422 | `ImponibileImporto` = Σ PrezzoTotale + contributi cassa + arrotondamento (tolleranza 1 €) | ordinaria |
| 00423 | `PrezzoTotale` = (prezzo unitario ± sconti/maggiorazioni in cascata) × quantità (tolleranza 0,01) | ordinaria |
| 00424 | Aliquote espresse in percentuale (22.00, non 0.22) | tutti |
| 00425 | Numero documento con almeno una cifra | tutti |
| 00427 | Lunghezza `CodiceDestinatario` coerente con FPA12 (6) / FPR12 (7) | ordinaria |
| 00428 | `FormatoTrasmissione` coerente con l'attributo `versione` | tutti |
| 00429 / 00430 | Natura nei riepiloghi | ordinaria |
| 00437 / 00438 | Sconto/maggiorazione con percentuale o importo | ordinaria |
| 00443 / 00444 | Corrispondenza aliquote e nature tra linee/cassa e riepiloghi | ordinaria |
| 00445 | Codici natura generici N2, N3, N6 non ammessi dal 2021 | tutti |
| 00460 | Fattura semplificata entro 400 € (salvo rettifiche, RF19, RF20) | semplificata |
| 00471 – 00475 | Coerenze tra TipoDocumento, cedente e cessionario (TD16–TD29, TD07) | tutti |
| 00476 | Cedente e cessionario non entrambi esteri | tutti |

### Cosa non viene (e non può essere) verificato offline

- esistenza e stato di partite IVA e codici fiscali in Anagrafe Tributaria (qui solo il controllo formale);
- esistenza del `CodiceDestinatario` e degli uffici IPA (00311, 00312, 00398, 00399);
- gruppi IVA (00320 – 00327) e dichiarazioni d'intento invalidate (00477);
- firma digitale, file `.p7m`, nome del file, duplicati e unicità del progressivo.

Un esito positivo riduce drasticamente gli scarti ma non garantisce l'accettazione da parte dello SdI.

## Firma XAdES e schema XML-DSig

Gli XSD ufficiali importano lo schema XML-DSig dal sito del W3C. Per lavorare offline il pacchetto usa una copia locale minimale (`resources/schemas/xmldsig-core-schema.xsd`) che accetta un eventuale `ds:Signature` senza verificarne la struttura. Per una verifica completa si può sostituire quel file con lo schema ufficiale W3C.

## Sicurezza

Il pacchetto è pensato per validare file ricevuti da fonti non fidate (upload, fornitori, API):

- **XXE e "billion laughs":** le dichiarazioni `DOCTYPE` sono rifiutate (anche in UTF-16/UTF-32) e libxml non accede mai alla rete.
- **Esaurimento risorse:** file oltre i 5 MB (limite SdI) rifiutati senza leggerli per intero; documenti con più di 1000 attributi rifiutati prima del parsing (le versioni di libxml precedenti alla 2.12 li elaborano in tempo quadratico); profondità di annidamento limitata da libxml.
- **Messaggi di errore:** riportano porzioni del file analizzato, quindi testo scelto da chi lo invia. Vanno mostrati con escape (in Blade `{{ }}` lo fa già). Gli errori di configurazione della regola Laravel finiscono nei log, non nel messaggio all'utente.
- **Schemi personalizzati** (`schemas` nella configurazione): devono essere file locali fidati. Un XSD può importare altri schemi anche da URL remoti.

Per segnalare una vulnerabilità scrivere privatamente agli autori tramite GitHub (*Security → Report a vulnerability*) invece di aprire una issue pubblica.

## Test

```bash
composer install
composer test
```

## Licenza

[MIT con Commons Clause](LICENSE.md). Chiunque, aziende comprese, può usare, modificare e redistribuire il pacchetto, anche dentro progetti commerciali. Non è consentito vendere a terzi un prodotto o servizio il cui valore derivi interamente o in modo sostanziale da questo software, ad esempio un modulo a pagamento costruito su di esso. Gli schemi XSD dell'Agenzia delle Entrate inclusi nel pacchetto non sono coperti da questa licenza.
