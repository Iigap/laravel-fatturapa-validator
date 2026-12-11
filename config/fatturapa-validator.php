<?php

return [

    /*
    | Esegue i controlli semantici del Sistema di Interscambio dopo la
    | validazione XSD. Se false viene verificato solo lo schema.
    */
    'semantic_checks' => env('FATTURAPA_SEMANTIC_CHECKS', true),

    /*
    | Codici di errore da non segnalare, es. ['00403'] per accettare fatture
    | con data futura in ambiente di test.
    */
    'ignored_codes' => [],

    /*
    | Percorsi XSD alternativi (null = schemi inclusi nel pacchetto, v1.2.3).
    | Utile per adottare nuove versioni delle specifiche prima di un rilascio
    | del pacchetto. Usare solo file locali fidati: un XSD può importare
    | altri schemi da URL remoti.
    */
    'schemas' => [
        'FPA12' => null,
        'FPR12' => null,
        'FSM10' => null,
    ],

];
