<?php

declare(strict_types=1);

namespace App\Domain\Auth\Models;

use DateTimeImmutable;

final readonly class OfflineAuthSession
{
    public function __construct(
        public int|string $userId,
        public DateTimeImmutable $lastVerifiedAt,
        public ?DateTimeImmutable $tokenExpiresAt = null,
    ) {}

    public function isTokenExpired(DateTimeImmutable $now): bool
    {
        if ($this->tokenExpiresAt === null) {
            return false;
        }

        return $this->tokenExpiresAt <= $now;
    }

    /**
     * An expired token must not lock out an offline user; re-authentication is
     * only enforced once network connectivity is restored.
     */
    public function allowsAccess(bool $isOnline, DateTimeImmutable $now): bool
    {
        if (! $isOnline) {
            return true;
        }

        return ! $this->isTokenExpired($now);
    }

    public function requiresReauthenticationWhenOnline(DateTimeImmutable $now): bool
    {
        return $this->isTokenExpired($now);
    }
}
