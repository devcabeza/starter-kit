<?php

declare(strict_types=1);

namespace App\Application\Sync\Actions;

use App\Application\Sync\DTOs\DeviceSyncRequestDTO;
use App\Application\Sync\DTOs\DeviceSyncResultDTO;
use App\Application\Sync\DTOs\PushChangeDTO;
use App\Domain\Sync\Enums\SyncCategory;
use App\Domain\Sync\Enums\SyncPushStatus;
use App\Domain\Sync\Models\SyncableRecord;
use App\Domain\Sync\Models\SyncOutboxItem;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use App\Ports\Out\Sync\RemoteSyncTransportInterface;
use App\Ports\Out\Sync\SyncCursorRepositoryInterface;
use App\Ports\Out\Sync\SyncEntityRegistryInterface;
use App\Ports\Out\Sync\SyncOutboxRepositoryInterface;
use App\Ports\Out\Sync\SyncPullApplierInterface;
use App\Ports\Out\Sync\SyncRecordStoreInterface;
use Throwable;

final readonly class RunDeviceSyncAction
{
    public function __construct(
        private ConnectivityCheckerInterface $connectivity,
        private SyncEntityRegistryInterface $registry,
        private SyncOutboxRepositoryInterface $outbox,
        private SyncCursorRepositoryInterface $cursors,
        private SyncRecordStoreInterface $localRecords,
        private RemoteSyncTransportInterface $transport,
        private ?SyncPullApplierInterface $pullApplier = null,
    ) {}

    public function execute(DeviceSyncRequestDTO $request): DeviceSyncResultDTO
    {
        if (! $this->connectivity->isOnline()) {
            return new DeviceSyncResultDTO(
                skippedOffline: true,
                pushedCount: 0,
                pulledCount: 0,
                conflictsCount: 0,
            );
        }

        [$pushedCount, $conflictsCount] = $this->pushOutbox($request);
        $pulledCount = $this->pullEntities($request);

        return new DeviceSyncResultDTO(
            skippedOffline: false,
            pushedCount: $pushedCount,
            pulledCount: $pulledCount,
            conflictsCount: $conflictsCount,
        );
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function pushOutbox(DeviceSyncRequestDTO $request): array
    {
        $pending = $this->outbox->pendingForUser($request->userId, $request->batchLimit);
        if ($pending === []) {
            return [0, 0];
        }

        $changes = array_map(
            static fn (SyncOutboxItem $item): PushChangeDTO => new PushChangeDTO(
                entityType: $item->entityType,
                entityId: $item->entityId,
                operation: $item->operation,
                baseVersion: $item->baseVersion,
                payload: $item->payload,
            ),
            $pending,
        );

        try {
            $pushResult = $this->transport->push(
                deviceId: $request->deviceId,
                changes: $changes,
                bearerToken: $request->bearerToken,
            );
        } catch (Throwable $e) {
            foreach ($pending as $item) {
                $this->outbox->markFailed($item->id, $e->getMessage());
            }

            throw $e;
        }

        $this->outbox->markSynced(array_map(
            static fn (SyncOutboxItem $item): string => $item->id,
            $pending,
        ));

        $conflictsCount = 0;
        foreach ($pushResult->results as $result) {
            if ($result->status !== SyncPushStatus::Applied) {
                $conflictsCount++;
            }
        }

        return [count($pushResult->results), $conflictsCount];
    }

    private function pullEntities(DeviceSyncRequestDTO $request): int
    {
        $pulledCount = 0;

        foreach ($this->registry->all() as $definition) {
            if ($definition->category !== SyncCategory::Syncable) {
                continue;
            }

            $sinceVersion = $this->cursors->getCursor($request->userId, $definition->entityType);

            do {
                $pullResult = $this->transport->pull(
                    entityType: $definition->entityType,
                    sinceVersion: $sinceVersion,
                    limit: $request->batchLimit,
                    bearerToken: $request->bearerToken,
                );

                foreach ($pullResult->records as $record) {
                    $storedRecord = new SyncableRecord(
                        entityType: $record->entityType,
                        entityId: $record->entityId,
                        userId: $request->userId,
                        version: $record->version,
                        payload: $record->payload,
                        deletedAt: $record->deletedAt,
                        lastModifiedByDeviceId: $record->lastModifiedByDeviceId,
                        updatedAt: $record->updatedAt,
                    );

                    $this->localRecords->saveRecord($storedRecord);
                    $this->pullApplier?->apply($definition, $storedRecord, $request->userId);
                    $pulledCount++;
                }

                if ($pullResult->latestVersion > $sinceVersion) {
                    $sinceVersion = $pullResult->latestVersion;
                    $this->cursors->advanceCursor($request->userId, $definition->entityType, $sinceVersion);
                }
            } while ($pullResult->hasMore);
        }

        return $pulledCount;
    }
}
