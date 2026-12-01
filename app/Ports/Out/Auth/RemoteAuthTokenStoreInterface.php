<?php

declare(strict_types=1);

namespace App\Ports\Out\Auth;

use DateTimeImmutable;

interface RemoteAuthTokenStoreInterface
{
    public function store(string $bearerToken, DateTimeImmutable $expiresAt): void;

    public function getToken(): ?string;

    public function clear(): void;
}
