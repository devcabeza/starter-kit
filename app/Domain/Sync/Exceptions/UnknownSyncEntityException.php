<?php

declare(strict_types=1);

namespace App\Domain\Sync\Exceptions;

use DomainException;

final class UnknownSyncEntityException extends DomainException
{
    public static function forType(string $entityType): self
    {
        return new self("Unknown sync entity type [{$entityType}].");
    }
}
