<?php

declare(strict_types=1);

namespace App\Ports\Out\Sync;

use App\Domain\Sync\Enums\SyncOperation;
use App\Domain\Sync\Models\SyncOutboxItem;

interface SyncOutboxRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function enqueue(
        int|string $userId,
        string $entityType,
        string $entityId,
        SyncOperation $operation,
        int $baseVersion,
        array $payload,
    ): SyncOutboxItem;

    /**
     * @return list<SyncOutboxItem>
     */
    public function pendingForUser(int|string $userId, int $limit = 100): array;

    /**
     * @param  list<string>  $outboxIds
     */
    public function markSynced(array $outboxIds): void;

    public function markFailed(string $outboxId, string $error): void;
}
