<?php

declare(strict_types=1);

namespace App\Application\Sync\Actions;

use App\Application\Sync\DTOs\PushChangeDTO;
use App\Application\Sync\DTOs\PushItemResultDTO;
use App\Application\Sync\DTOs\PushSyncRequestDTO;
use App\Application\Sync\DTOs\PushSyncResultDTO;
use App\Domain\Sync\Enums\SyncCategory;
use App\Domain\Sync\Enums\SyncConflictPolicy;
use App\Domain\Sync\Enums\SyncOperation;
use App\Domain\Sync\Enums\SyncPushStatus;
use App\Domain\Sync\Exceptions\NonSyncableEntityException;
use App\Domain\Sync\Models\SyncableRecord;
use App\Domain\Sync\Models\SyncConflict;
use App\Ports\Out\Sync\SyncConflictLogRepositoryInterface;
use App\Ports\Out\Sync\SyncEntityRegistryInterface;
use App\Ports\Out\Sync\SyncRecordStoreInterface;
use App\Ports\Out\Sync\SyncTransactionManagerInterface;
use DateTimeImmutable;
use Illuminate\Support\Str;

final readonly class PushSyncChangesAction
{
    public function __construct(
        private SyncEntityRegistryInterface $registry,
        private SyncRecordStoreInterface $records,
        private SyncConflictLogRepositoryInterface $conflictLogs,
        private SyncTransactionManagerInterface $transactions,
    ) {}

    public function execute(PushSyncRequestDTO $request): PushSyncResultDTO
    {
        $now = new DateTimeImmutable('now');

        $results = $this->transactions->run(function () use ($request, $now): array {
            $itemResults = [];

            foreach ($request->changes as $change) {
                $itemResults[] = $this->applyChange($request, $change, $now);
            }

            return $itemResults;
        });

        return new PushSyncResultDTO(
            results: $results,
            serverTime: $now,
        );
    }

    private function applyChange(
        PushSyncRequestDTO $request,
        PushChangeDTO $change,
        DateTimeImmutable $now,
    ): PushItemResultDTO {
        $definition = $this->registry->get($change->entityType);

        if ($definition->category !== SyncCategory::Syncable) {
            throw NonSyncableEntityException::forCategory($change->entityType, $definition->category);
        }

        $current = $this->records->findByEntity(
            entityType: $change->entityType,
            entityId: $change->entityId,
            userId: $request->userId,
        );

        if ($definition->conflictPolicy === SyncConflictPolicy::ServerWins) {
            $conflictId = (string) Str::ulid();

            $this->conflictLogs->record(new SyncConflict(
                id: $conflictId,
                entityType: $change->entityType,
                entityId: $change->entityId,
                userId: $request->userId,
                deviceId: $request->deviceId,
                policy: SyncConflictPolicy::ServerWins,
                baseVersion: $change->baseVersion,
                serverVersion: $current->version ?? 0,
                winningPayload: $current->payload ?? [],
                losingPayload: $change->payload,
                resolvedAt: $now,
            ));

            return new PushItemResultDTO(
                entityType: $change->entityType,
                entityId: $change->entityId,
                status: SyncPushStatus::RejectedServerWins,
                version: $current->version ?? 0,
                conflictId: $conflictId,
            );
        }

        $nextVersion = $this->records->latestVersion($change->entityType, $request->userId) + 1;
        $deletedAt = $change->operation === SyncOperation::Delete ? $now : null;

        $isConflict = $current !== null && $change->baseVersion !== $current->version;
        $conflictId = null;

        if ($isConflict) {
            $conflictId = (string) Str::ulid();

            $this->conflictLogs->record(new SyncConflict(
                id: $conflictId,
                entityType: $change->entityType,
                entityId: $change->entityId,
                userId: $request->userId,
                deviceId: $request->deviceId,
                policy: SyncConflictPolicy::Lww,
                baseVersion: $change->baseVersion,
                serverVersion: $current->version,
                winningPayload: $change->payload,
                losingPayload: $current->payload,
                resolvedAt: $now,
            ));
        }

        $saved = $this->records->saveRecord(new SyncableRecord(
            entityType: $change->entityType,
            entityId: $change->entityId,
            userId: $request->userId,
            version: $nextVersion,
            payload: $change->payload,
            deletedAt: $deletedAt,
            lastModifiedByDeviceId: $request->deviceId,
            updatedAt: $now,
        ));

        return new PushItemResultDTO(
            entityType: $saved->entityType,
            entityId: $saved->entityId,
            status: $isConflict ? SyncPushStatus::ConflictResolved : SyncPushStatus::Applied,
            version: $saved->version,
            conflictId: $conflictId,
        );
    }
}
