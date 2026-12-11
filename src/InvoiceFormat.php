<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator;

/**
 * Formati di trasmissione supportati (valore dell'attributo "versione" della radice).
 */
enum InvoiceFormat: string
{
    case FPA12 = 'FPA12';
    case FPR12 = 'FPR12';
    case FSM10 = 'FSM10';

    public const NS_ORDINARIA = 'http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2';
    public const NS_SEMPLIFICATA = 'http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.0';

    public function isSemplificata(): bool
    {
        return $this === self::FSM10;
    }

    public function namespace(): string
    {
        return $this->isSemplificata() ? self::NS_SEMPLIFICATA : self::NS_ORDINARIA;
    }

    public function rootElement(): string
    {
        return $this->isSemplificata() ? 'FatturaElettronicaSemplificata' : 'FatturaElettronica';
    }
}
