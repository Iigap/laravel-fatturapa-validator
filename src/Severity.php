<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator;

enum Severity: string
{
    case Error = 'error';
    case Warning = 'warning';
}
