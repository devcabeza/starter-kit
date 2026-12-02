<?php

declare(strict_types=1);

namespace App\Domain\Auth\Exceptions;

use DomainException;

final class NetworkRequiredForAuthException extends DomainException
{
    public static function offlineLoginUnavailable(): self
    {
        return new self('Network connectivity is required to authenticate.');
    }
}
