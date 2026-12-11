<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Support;

use DateTimeImmutable;

final readonly class ValidationContext
{
    public function __construct(
        public DateTimeImmutable $today,
    ) {
    }
}
