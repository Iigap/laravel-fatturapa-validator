<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Rules;

use Iigap\FatturaPaValidator\Support\InvoiceDocument;
use Iigap\FatturaPaValidator\Support\ValidationContext;
use Iigap\FatturaPaValidator\ValidationIssue;

/**
 * Controllo semantico eseguito dopo la validazione XSD.
 * Ogni regola decide da sé a quali formati si applica.
 */
interface Rule
{
    /**
     * @return iterable<ValidationIssue>
     */
    public function check(InvoiceDocument $doc, ValidationContext $context): iterable;
}
