<?php

declare(strict_types=1);

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\EntitlementStatus;
use DateTimeImmutable;

final readonly class Entitlement
{
    public const int OFFLINE_GRACE_DAYS = 3;

    public function __construct(
        public string $id,
        public int|string $userId,
        public string $plan,
        public EntitlementStatus $status,
        public ?string $polarSubscriptionId = null,
        public ?DateTimeImmutable $expiresAt = null,
        public ?DateTimeImmutable $syncedAt = null,
    ) {}

    /**
     * Determine whether the entitlement grants access.
     * Fails open for up to 3 days when offline and expires_at has passed.
     */
    public function isActive(bool $isOnline, DateTimeImmutable $now): bool
    {
        if ($this->status === EntitlementStatus::Revoked || $this->status === EntitlementStatus::Expired) {
            return false;
        }

        if ($this->expiresAt === null) {
            return true;
        }

        if ($this->expiresAt > $now) {
            return true;
        }

        if ($isOnline) {
            return false;
        }

        $graceDeadline = $this->expiresAt->modify('+'.self::OFFLINE_GRACE_DAYS.' days');

        return $now <= $graceDeadline;
    }

    public function isInGracePeriod(bool $isOnline, DateTimeImmutable $now): bool
    {
        if ($isOnline || $this->expiresAt === null) {
            return false;
        }

        if ($this->status === EntitlementStatus::Revoked || $this->status === EntitlementStatus::Expired) {
            return false;
        }

        return $this->expiresAt <= $now && $this->isActive(false, $now);
    }
}
