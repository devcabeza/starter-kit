<?php

declare(strict_types=1);

namespace App\Ports\Out\Auth;

use App\Application\Auth\DTOs\RemoteAuthResultDTO;
use App\Domain\Auth\Exceptions\InvalidMagicLinkTokenException;

interface RemoteAuthClientInterface
{
    public function requestMagicLink(string $email): void;

    /**
     * @throws InvalidMagicLinkTokenException
     */
    public function verifyMagicLink(string $email, string $token, string $deviceName = 'nativephp-mobile'): RemoteAuthResultDTO;
}
