<?php

declare(strict_types=1);

namespace App\Application\Billing\Actions;

use App\Application\Billing\DTOs\SyncPolarEntitlementDTO;
use App\Domain\Billing\Models\Entitlement;
use App\Domain\Sync\Models\SyncableRecord;
use App\Ports\Out\Billing\EntitlementRepositoryInterface;
use App\Ports\Out\Sync\SyncRecordStoreInterface;
use App\Ports\Out\Sync\SyncTransactionManagerInterface;
use DateTimeImmutable;
use Illuminate\Support\Str;

final readonly class SyncEntitlementFromPolarAction
{
    public const string SYNC_ENTITY_TYPE = 'entitlements';

    public function __construct(
        private EntitlementRepositoryInterface $entitlements,
        private SyncRecordStoreInterface $syncRecords,
        private SyncTransactionManagerInterface $transactions,
    ) {}

    public function execute(SyncPolarEntitlementDTO $dto): Entitlement
    {
        $now = new DateTimeImmutable('now');

        return $this->transactions->run(function () use ($dto, $now): Entitlement {
            $existing = $this->entitlements->findByUserId($dto->userId);
            $entitlementId = $existing !== null ? $existing->id : (string) Str::ulid();

            $saved = $this->entitlements->upsert(new Entitlement(
                id: $entitlementId,
                userId: $dto->userId,
                plan: $dto->plan,
                status: $dto->status,
                polarSubscriptionId: $dto->polarSubscriptionId,
                expiresAt: $dto->expiresAt,
                syncedAt: $now,
            ));

            $nextVersion = $this->syncRecords->latestVersion(self::SYNC_ENTITY_TYPE, $dto->userId) + 1;

            $this->syncRecords->saveRecord(new SyncableRecord(
                entityType: self::SYNC_ENTITY_TYPE,
                entityId: $saved->id,
                userId: $saved->userId,
                version: $nextVersion,
                payload: [
                    'plan' => $saved->plan,
                    'status' => $saved->status->value,
                    'polar_subscription_id' => $saved->polarSubscriptionId,
                    'expires_at' => $saved->expiresAt?->format(DATE_ATOM),
                    'synced_at' => $saved->syncedAt?->format(DATE_ATOM),
                ],
                updatedAt: $now,
            ));

            return $saved;
        });
    }
}
