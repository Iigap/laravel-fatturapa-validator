# Changelog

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
