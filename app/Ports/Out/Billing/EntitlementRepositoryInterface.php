<?php

declare(strict_types=1);

namespace App\Ports\Out\Billing;

use App\Domain\Billing\Models\Entitlement;

interface EntitlementRepositoryInterface
{
    public function findByUserId(int|string $userId): ?Entitlement;

    public function upsert(Entitlement $entitlement): Entitlement;
}
