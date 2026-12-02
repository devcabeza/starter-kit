<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Repositories;

use App\Domain\Billing\Enums\EntitlementStatus;
use App\Domain\Billing\Models\Entitlement;
use App\Infrastructure\Persistence\Eloquent\Models\EloquentEntitlement;
use App\Ports\Out\Billing\EntitlementRepositoryInterface;
use DateTimeImmutable;

final class EloquentEntitlementRepository implements EntitlementRepositoryInterface
{
    public function findByUserId(int|string $userId): ?Entitlement
    {
        $model = EloquentEntitlement::query()
            ->where('user_id', $userId)
            ->first();

        return $model ? $this->toDomain($model) : null;
    }

    public function upsert(Entitlement $entitlement): Entitlement
    {
        $model = EloquentEntitlement::query()->updateOrCreate(
            ['user_id' => $entitlement->userId],
            [
                'id' => $entitlement->id,
                'plan' => $entitlement->plan,
                'status' => $entitlement->status->value,
                'polar_subscription_id' => $entitlement->polarSubscriptionId,
                'expires_at' => $entitlement->expiresAt,
                'synced_at' => $entitlement->syncedAt,
            ],
        );

        return $this->toDomain($model);
    }

    private function toDomain(EloquentEntitlement $model): Entitlement
    {
        return new Entitlement(
            id: $model->id,
            userId: $model->user_id,
            plan: $model->plan,
            status: EntitlementStatus::from($model->status),
            polarSubscriptionId: $model->polar_subscription_id,
            expiresAt: $model->expires_at
                ? DateTimeImmutable::createFromInterface($model->expires_at)
                : null,
            syncedAt: $model->synced_at
                ? DateTimeImmutable::createFromInterface($model->synced_at)
                : null,
        );
    }
}
