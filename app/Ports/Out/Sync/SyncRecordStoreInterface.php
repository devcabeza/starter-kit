<?php

declare(strict_types=1);

namespace App\Ports\Out\Sync;

use App\Domain\Sync\Models\SyncableRecord;

interface SyncRecordStoreInterface
{
    public function findByEntity(string $entityType, string $entityId, int|string $userId): ?SyncableRecord;

    /**
     * Return records for the given user and entity type with version > $sinceVersion,
     * ordered by version ascending, including tombstones (deleted_at != null).
     *
     * @return list<SyncableRecord>
     */
    public function pullSince(string $entityType, int|string $userId, int $sinceVersion, int $limit): array;

    public function latestVersion(string $entityType, int|string $userId): int;

    public function saveRecord(SyncableRecord $record): SyncableRecord;
}
