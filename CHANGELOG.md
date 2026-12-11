# Changelog

## [0.1.2] - 2026-12-11

### Sicurezza
- Rifiutati prima del parsing i documenti con più di 1000 attributi: con libxml < 2.12
  un singolo elemento con decine di migliaia di attributi bloccava la CPU per minuti.
  Il controllo copre anche UTF-16 e UTF-32; le codifiche non riconosciute sono rifiutate.
- `validateFile()` legge al massimo 5 MB: i file più grandi sono rifiutati senza caricarli in memoria.
- La regola Laravel `ValidFatturaXml` non mostra più all'utente gli errori di configurazione
  (con i relativi percorsi): li registra nei log e restituisce un messaggio generico.
- Partita IVA e codice fiscale con a capo finale non sono più considerati validi.
- CI: `composer audit`, checkout senza credenziali persistenti, Dependabot per le action.

### Modificato
- Richiesta l'estensione `ext-mbstring`.

## [0.1.1] - 2026-12-11

### Modificato
- Rimosso il supporto a Laravel 11: fuori supporto e con vulnerabilità note non corrette.
  Il pacchetto richiede ora Laravel 12 o 13 (il nucleo resta utilizzabile senza Laravel).

## [0.1.0] - 2026-12-11

### Aggiunto
- Validazione XML ben formato con protezione XXE (DOCTYPE rifiutato, nessun accesso alla rete).
- Validazione XSD con gli schemi ufficiali v1.2.3 (FPA12, FPR12) e v1.0.2 (FSM10).
- Controlli semantici SdI eseguibili offline (vedi README).
- Integrazione Laravel: service provider, facade `FatturaPa`, regola `ValidFatturaXml`
  e regola stringa `fatturapa`, comando `fatturapa:validate`.
