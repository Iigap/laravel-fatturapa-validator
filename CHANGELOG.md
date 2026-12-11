# Changelog

## [0.1.0] - 2026-12-11

### Aggiunto
- Validazione XML ben formato con protezione XXE (DOCTYPE rifiutato, nessun accesso alla rete).
- Validazione XSD con gli schemi ufficiali v1.2.3 (FPA12, FPR12) e v1.0.2 (FSM10).
- Controlli semantici SdI eseguibili offline (vedi README).
- Integrazione Laravel: service provider, facade `FatturaPa`, regola `ValidFatturaXml`
  e regola stringa `fatturapa`, comando `fatturapa:validate`.
