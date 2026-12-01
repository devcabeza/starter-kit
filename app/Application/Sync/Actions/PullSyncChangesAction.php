<?php

declare(strict_types=1);

namespace App\Application\Sync\Actions;

use App\Application\Sync\DTOs\PullSyncRequestDTO;
use App\Application\Sync\DTOs\PullSyncResultDTO;
use App\Domain\Sync\Enums\SyncCategory;
use App\Domain\Sync\Exceptions\NonSyncableEntityException;
use App\Ports\Out\Sync\SyncEntityRegistryInterface;
use App\Ports\Out\Sync\SyncRecordStoreInterface;

final readonly class PullSyncChangesAction
{
    public function __construct(
        private SyncEntityRegistryInterface $registry,
        private SyncRecordStoreInterface $records,
    ) {}

    public function execute(PullSyncRequestDTO $request): PullSyncResultDTO
    {
        $definition = $this->registry->get($request->entityType);

        if ($definition->category !== SyncCategory::Syncable) {
            throw NonSyncableEntityException::forCategory($request->entityType, $definition->category);
        }

        $limit = max(1, min($request->limit, 500));
        $fetched = $this->records->pullSince(
            entityType: $request->entityType,
            userId: $request->userId,
            sinceVersion: $request->sinceVersion,
            limit: $limit + 1,
        );

        $hasMore = count($fetched) > $limit;
        $records = $hasMore ? array_slice($fetched, 0, $limit) : $fetched;

        $latestVersion = $request->sinceVersion;
        if ($records !== []) {
            $latestVersion = $records[count($records) - 1]->version;
        }

        return new PullSyncResultDTO(
            entityType: $request->entityType,
            records: $records,
            latestVersion: $latestVersion,
            hasMore: $hasMore,
        );
    }
}
