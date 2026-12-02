<?php

declare(strict_types=1);

namespace App\Domain\Sync\Exceptions;

use DomainException;

final class NetworkRequiredException extends DomainException
{
    public static function forOperation(string $operation): self
    {
        return new self("Network connectivity is required for [{$operation}].");
    }
}
