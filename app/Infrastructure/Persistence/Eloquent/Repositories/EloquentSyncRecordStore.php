<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Repositories;

use App\Domain\Sync\Models\SyncableRecord;
use App\Infrastructure\Persistence\Eloquent\Models\EloquentSyncRecord;
use App\Ports\Out\Sync\SyncRecordStoreInterface;
use DateTimeImmutable;

final class EloquentSyncRecordStore implements SyncRecordStoreInterface
{
    public function findByEntity(string $entityType, string $entityId, int|string $userId): ?SyncableRecord
    {
        $model = EloquentSyncRecord::query()
            ->where('user_id', $userId)
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->first();

        return $model ? $this->toDomain($model) : null;
    }

    public function pullSince(string $entityType, int|string $userId, int $sinceVersion, int $limit): array
    {
        return array_values(
            EloquentSyncRecord::query()
                ->where('user_id', $userId)
                ->where('entity_type', $entityType)
                ->where('version', '>', $sinceVersion)
                ->orderBy('version')
                ->limit($limit)
                ->get()
                ->map(fn (EloquentSyncRecord $model): SyncableRecord => $this->toDomain($model))
                ->all(),
        );
    }

    public function latestVersion(string $entityType, int|string $userId): int
    {
        $max = EloquentSyncRecord::query()
            ->where('user_id', $userId)
            ->where('entity_type', $entityType)
            ->max('version');

        return is_numeric($max) ? (int) $max : 0;
    }

    public function saveRecord(SyncableRecord $record): SyncableRecord
    {
        $model = EloquentSyncRecord::query()->updateOrCreate(
            [
                'user_id' => $record->userId,
                'entity_type' => $record->entityType,
                'entity_id' => $record->entityId,
            ],
            [
                'version' => $record->version,
                'payload' => $record->payload,
                'last_modified_by_device_id' => $record->lastModifiedByDeviceId,
                'deleted_at' => $record->deletedAt,
            ],
        );

        return $this->toDomain($model);
    }

    private function toDomain(EloquentSyncRecord $model): SyncableRecord
    {
        return new SyncableRecord(
            entityType: $model->entity_type,
            entityId: $model->entity_id,
            userId: $model->user_id,
            version: $model->version,
            payload: $model->payload,
            deletedAt: $model->deleted_at
                ? DateTimeImmutable::createFromInterface($model->deleted_at)
                : null,
            lastModifiedByDeviceId: $model->last_modified_by_device_id,
            updatedAt: $model->updated_at
                ? DateTimeImmutable::createFromInterface($model->updated_at)
                : null,
        );
    }
}
