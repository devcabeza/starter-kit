<?php

declare(strict_types=1);

namespace App\Application\Billing\Actions;

use App\Application\Billing\DTOs\EntitlementAccessDTO;
use App\Ports\Out\Billing\EntitlementRepositoryInterface;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use DateTimeImmutable;

final readonly class CheckUserEntitlementAction
{
    public function __construct(
        private EntitlementRepositoryInterface $entitlements,
        private ConnectivityCheckerInterface $connectivity,
    ) {}

    public function execute(int|string $userId, ?DateTimeImmutable $now = null): EntitlementAccessDTO
    {
        $currentTime = $now ?? new DateTimeImmutable('now');
        $isOnline = $this->connectivity->isOnline();
        $entitlement = $this->entitlements->findByUserId($userId);

        if ($entitlement === null) {
            return new EntitlementAccessDTO(
                hasAccess: false,
                inGracePeriod: false,
                offlineMode: ! $isOnline,
            );
        }

        return new EntitlementAccessDTO(
            hasAccess: $entitlement->isActive($isOnline, $currentTime),
            inGracePeriod: $entitlement->isInGracePeriod($isOnline, $currentTime),
            offlineMode: ! $isOnline,
            plan: $entitlement->plan,
            status: $entitlement->status,
            expiresAt: $entitlement->expiresAt,
        );
    }
}
