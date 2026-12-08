<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Concerns;

use App\Domain\Sync\Enums\SyncOperation;
use App\Ports\Out\Sync\SyncOutboxRepositoryInterface;
use Illuminate\Database\Eloquent\Model;

trait Syncable
{
    public static function bootSyncable(): void
    {
        static::saved(function (Model $model): void {
            /** @var self $model */
            $model->enqueueSyncMutation(SyncOperation::Upsert);
        });

        static::deleted(function (Model $model): void {
            /** @var self $model */
            $model->enqueueSyncMutation(SyncOperation::Delete);
        });
    }

    /**
     * Execute a callback without enqueuing model mutations to sync_outbox
     * (used when applying pulled server records locally).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutSyncing(callable $callback): mixed
    {
        $previous = SyncableState::$syncingDisabled;
        SyncableState::$syncingDisabled = true;

        try {
            return $callback();
        } finally {
            SyncableState::$syncingDisabled = $previous;
        }
    }

    public static function forceOutboxRecording(bool $enabled): void
    {
        SyncableState::$forceOutbox = $enabled;
    }

    public function syncEntityType(): string
    {
        return $this->getTable();
    }

    public function syncUserId(): int|string|null
    {
        $userId = $this->getAttribute('user_id');

        return is_int($userId) || is_string($userId) ? $userId : null;
    }

    public function syncBaseVersion(): int
    {
        $version = $this->getAttribute('sync_version');

        return is_numeric($version) ? (int) $version : 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toSyncPayload(): array
    {
        return $this->attributesToArray();
    }

    private function enqueueSyncMutation(SyncOperation $operation): void
    {
        if (SyncableState::$syncingDisabled || ! self::shouldRecordOutbox()) {
            return;
        }

        $userId = $this->syncUserId();
        $entityId = $this->getKey();

        if ($userId === null || ! is_string($entityId) || $entityId === '') {
            return;
        }

        app(SyncOutboxRepositoryInterface::class)->enqueue(
            userId: $userId,
            entityType: $this->syncEntityType(),
            entityId: $entityId,
            operation: $operation,
            baseVersion: $this->syncBaseVersion(),
            payload: $this->toSyncPayload(),
        );
    }

    private static function shouldRecordOutbox(): bool
    {
        if (SyncableState::$forceOutbox) {
            return true;
        }

        return filter_var(getenv('NATIVEPHP_RUNNING'), FILTER_VALIDATE_BOOL)
            || (bool) config('nativephp.running', false);
    }
}
