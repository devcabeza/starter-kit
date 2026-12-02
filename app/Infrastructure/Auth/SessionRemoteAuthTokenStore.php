<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use App\Ports\Out\Auth\RemoteAuthTokenStoreInterface;
use DateTimeImmutable;

final class SessionRemoteAuthTokenStore implements RemoteAuthTokenStoreInterface
{
    public function store(string $bearerToken, DateTimeImmutable $expiresAt): void
    {
        session([
            'api_sync_token' => $bearerToken,
            'auth_token_expires_at' => $expiresAt->format(DATE_ATOM),
            'auth_verified_at' => (new DateTimeImmutable('now'))->format(DATE_ATOM),
        ]);
    }

    public function getToken(): ?string
    {
        $token = session('api_sync_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function clear(): void
    {
        session()->forget([
            'api_sync_token',
            'auth_token_expires_at',
            'auth_verified_at',
        ]);
    }
}
