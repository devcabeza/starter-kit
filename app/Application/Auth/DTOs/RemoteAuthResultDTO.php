<?php

declare(strict_types=1);

namespace App\Application\Auth\DTOs;

use DateTimeImmutable;

final readonly class RemoteAuthResultDTO
{
    public function __construct(
        public int|string $remoteUserId,
        public string $name,
        public string $email,
        public string $bearerToken,
        public DateTimeImmutable $expiresAt,
    ) {}
}
