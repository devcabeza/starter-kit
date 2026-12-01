<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Repositories;

use App\Domain\Sync\Enums\SyncConflictPolicy;
use App\Domain\Sync\Models\SyncConflict;
use App\Infrastructure\Persistence\Eloquent\Models\EloquentSyncConflictLog;
use App\Ports\Out\Sync\SyncConflictLogRepositoryInterface;
use DateTimeImmutable;

final class EloquentSyncConflictLogRepository implements SyncConflictLogRepositoryInterface
{
    public function record(SyncConflict $conflict): void
    {
        EloquentSyncConflictLog::query()->create([
            'id' => $conflict->id,
            'user_id' => $conflict->userId,
            'entity_type' => $conflict->entityType,
            'entity_id' => $conflict->entityId,
            'device_id' => $conflict->deviceId,
            'policy' => $conflict->policy->value,
            'base_version' => $conflict->baseVersion,
            'server_version' => $conflict->serverVersion,
            'winning_payload' => $conflict->winningPayload,
            'losing_payload' => $conflict->losingPayload,
            'resolved_at' => $conflict->resolvedAt,
        ]);
    }

    public function listForUser(int|string $userId, int $limit = 50): array
    {
        return array_values(
            EloquentSyncConflictLog::query()
                ->where('user_id', $userId)
                ->orderByDesc('resolved_at')
                ->limit($limit)
                ->get()
                ->map(fn (EloquentSyncConflictLog $model): SyncConflict => new SyncConflict(
                    id: $model->id,
                    entityType: $model->entity_type,
                    entityId: $model->entity_id,
                    userId: $model->user_id,
                    deviceId: $model->device_id,
                    policy: SyncConflictPolicy::from($model->policy),
                    baseVersion: $model->base_version,
                    serverVersion: $model->server_version,
                    winningPayload: $model->winning_payload,
                    losingPayload: $model->losing_payload,
                    resolvedAt: DateTimeImmutable::createFromInterface($model->resolved_at),
                ))
                ->all(),
        );
    }
}
