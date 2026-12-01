<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Repositories;

use App\Domain\Sync\Enums\SyncOperation;
use App\Domain\Sync\Models\SyncOutboxItem;
use App\Infrastructure\Persistence\Eloquent\Models\EloquentSyncOutbox;
use App\Ports\Out\Sync\SyncOutboxRepositoryInterface;
use DateTimeImmutable;

final class EloquentSyncOutboxRepository implements SyncOutboxRepositoryInterface
{
    public function enqueue(
        int|string $userId,
        string $entityType,
        string $entityId,
        SyncOperation $operation,
        int $baseVersion,
        array $payload,
    ): SyncOutboxItem {
        $model = EloquentSyncOutbox::query()->create([
            'user_id' => $userId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'operation' => $operation->value,
            'base_version' => $baseVersion,
            'payload' => $payload,
            'attempts' => 0,
            'created_at' => new DateTimeImmutable('now'),
        ]);

        return $this->toDomain($model);
    }

    public function pendingForUser(int|string $userId, int $limit = 100): array
    {
        return array_values(
            EloquentSyncOutbox::query()
                ->where('user_id', $userId)
                ->orderBy('created_at')
                ->limit($limit)
                ->get()
                ->map(fn (EloquentSyncOutbox $model): SyncOutboxItem => $this->toDomain($model))
                ->all(),
        );
    }

    public function markSynced(array $outboxIds): void
    {
        if ($outboxIds === []) {
            return;
        }

        EloquentSyncOutbox::query()
            ->whereIn('id', $outboxIds)
            ->delete();
    }

    public function markFailed(string $outboxId, string $error): void
    {
        $model = EloquentSyncOutbox::query()->find($outboxId);
        if ($model === null) {
            return;
        }

        $model->update([
            'attempts' => $model->attempts + 1,
            'last_error' => $error,
        ]);
    }

    private function toDomain(EloquentSyncOutbox $model): SyncOutboxItem
    {
        return new SyncOutboxItem(
            id: $model->id,
            userId: $model->user_id,
            entityType: $model->entity_type,
            entityId: $model->entity_id,
            operation: SyncOperation::from($model->operation),
            baseVersion: $model->base_version,
            payload: $model->payload,
            attempts: $model->attempts,
            lastError: $model->last_error,
            createdAt: DateTimeImmutable::createFromInterface($model->created_at),
        );
    }
}
