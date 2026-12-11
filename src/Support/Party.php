<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Support;

use DOMElement;

/**
 * Identificativi fiscali di un soggetto (cedente o cessionario), indipendenti
 * dal formato (ordinaria/semplificata).
 */
final readonly class Party
{
    public function __construct(
        public ?string $idPaese,
        public ?string $idCodice,
        public ?string $codiceFiscale,
        public ?DOMElement $idFiscaleIvaNode,
        public ?DOMElement $codiceFiscaleNode,
        public ?DOMElement $container,
    ) {
    }

    public function hasIdFiscaleIva(): bool
    {
        return $this->idPaese !== null && $this->idCodice !== null;
    }

    public function isItalian(): bool
    {
        return $this->idPaese === 'IT';
    }

    public function isForeign(): bool
    {
        return $this->hasIdFiscaleIva() && ! $this->isItalian();
    }

    public function sameSubjectAs(self $other): bool
    {
        if ($this->hasIdFiscaleIva() && $other->hasIdFiscaleIva()) {
            return strtoupper($this->idPaese . $this->idCodice) === strtoupper($other->idPaese . $other->idCodice);
        }

        $mine = $this->fiscalCodes();
        $theirs = $other->fiscalCodes();

        return $mine !== [] && array_intersect($mine, $theirs) !== [];
    }

    /**
     * Codici con cui il soggetto può essere identificato in Italia: codice fiscale
     * e, per i soggetti italiani, la partita IVA (spesso coincide col CF numerico).
     *
     * @return list<string>
     */
    private function fiscalCodes(): array
    {
        $codes = [];
        if ($this->codiceFiscale !== null) {
            $codes[] = strtoupper($this->codiceFiscale);
        }
        if ($this->isItalian() && $this->idCodice !== null) {
            $codes[] = strtoupper($this->idCodice);
        }

        return $codes;
    }
}
