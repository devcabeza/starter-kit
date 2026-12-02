<?php

declare(strict_types=1);

namespace App\Application\Billing\DTOs;

use App\Domain\Billing\Enums\EntitlementStatus;
use DateTimeImmutable;

final readonly class SyncPolarEntitlementDTO
{
    public function __construct(
        public int|string $userId,
        public string $plan,
        public EntitlementStatus $status,
        public ?string $polarSubscriptionId = null,
        public ?DateTimeImmutable $expiresAt = null,
    ) {}
}
