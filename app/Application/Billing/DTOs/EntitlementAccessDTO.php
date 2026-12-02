<?php

declare(strict_types=1);

namespace App\Application\Billing\DTOs;

use App\Domain\Billing\Enums\EntitlementStatus;
use DateTimeImmutable;

final readonly class EntitlementAccessDTO
{
    public function __construct(
        public bool $hasAccess,
        public bool $inGracePeriod,
        public bool $offlineMode,
        public ?string $plan = null,
        public ?EntitlementStatus $status = null,
        public ?DateTimeImmutable $expiresAt = null,
    ) {}
}
