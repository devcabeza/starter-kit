<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Repositories;

use App\Infrastructure\Persistence\Eloquent\Models\EloquentSyncCursor;
use App\Ports\Out\Sync\SyncCursorRepositoryInterface;
use DateTimeImmutable;

final class EloquentSyncCursorRepository implements SyncCursorRepositoryInterface
{
    public function getCursor(int|string $userId, string $entityType): int
    {
        $model = EloquentSyncCursor::query()
            ->where('user_id', $userId)
            ->where('entity_type', $entityType)
            ->first();

        return $model !== null ? $model->last_version : 0;
    }

    public function advanceCursor(int|string $userId, string $entityType, int $version): void
    {
        $current = $this->getCursor($userId, $entityType);

        if ($version <= $current) {
            return;
        }

        EloquentSyncCursor::query()->updateOrCreate(
            [
                'user_id' => $userId,
                'entity_type' => $entityType,
            ],
            [
                'last_version' => $version,
                'last_synced_at' => new DateTimeImmutable('now'),
            ],
        );
    }
}
