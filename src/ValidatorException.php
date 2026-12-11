<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator;

use RuntimeException;

/**
 * Sollevata solo per problemi di configurazione o di I/O (file illeggibile,
 * schema mancante). Le anomalie della fattura non sono eccezioni: finiscono
 * nel ValidationResult.
 */
final class ValidatorException extends RuntimeException
{
}
