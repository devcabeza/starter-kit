<?php

declare(strict_types=1);

namespace App\Infrastructure\Sync;

use App\Application\Sync\DTOs\PullSyncResultDTO;
use App\Application\Sync\DTOs\PushChangeDTO;
use App\Application\Sync\DTOs\PushItemResultDTO;
use App\Application\Sync\DTOs\PushSyncResultDTO;
use App\Domain\Sync\Enums\SyncPushStatus;
use App\Domain\Sync\Models\SyncableRecord;
use App\Ports\Out\Sync\RemoteSyncTransportInterface;
use DateTimeImmutable;
use Illuminate\Support\Facades\Http;

final class HttpRemoteSyncTransport implements RemoteSyncTransportInterface
{
    public function __construct(
        private readonly string $baseUrl,
    ) {}

    public function push(string $deviceId, array $changes, string $bearerToken): PushSyncResultDTO
    {
        $response = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withToken($bearerToken)
            ->acceptJson()
            ->post('/api/v1/sync/push', [
                'device_id' => $deviceId,
                'changes' => array_map(
                    static fn (PushChangeDTO $change): array => [
                        'entity_type' => $change->entityType,
                        'entity_id' => $change->entityId,
                        'operation' => $change->operation->value,
                        'base_version' => $change->baseVersion,
                        'payload' => $change->payload,
                    ],
                    $changes,
                ),
            ])
            ->throw();

        /** @var array{data: array{server_time: string, results: list<array{entity_type: string, entity_id: string, status: string, version: int, conflict_id: string|null}>}} $json */
        $json = $response->json();

        return new PushSyncResultDTO(
            results: array_map(
                static fn (array $item): PushItemResultDTO => new PushItemResultDTO(
                    entityType: $item['entity_type'],
                    entityId: $item['entity_id'],
                    status: SyncPushStatus::from($item['status']),
                    version: (int) $item['version'],
                    conflictId: $item['conflict_id'],
                ),
                $json['data']['results'],
            ),
            serverTime: new DateTimeImmutable($json['data']['server_time']),
        );
    }

    public function pull(string $entityType, int $sinceVersion, int $limit, string $bearerToken): PullSyncResultDTO
    {
        $response = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withToken($bearerToken)
            ->acceptJson()
            ->get('/api/v1/sync/pull', [
                'entity_type' => $entityType,
                'since_version' => $sinceVersion,
                'limit' => $limit,
            ])
            ->throw();

        /** @var array{data: array{entity_type: string, latest_version: int, has_more: bool, records: list<array{entity_type: string, entity_id: string, version: int, payload: array<string, mixed>, deleted_at: string|null, last_modified_by_device_id: string|null, updated_at: string|null}>}} $json */
        $json = $response->json();

        return new PullSyncResultDTO(
            entityType: $json['data']['entity_type'],
            records: array_map(
                static fn (array $record): SyncableRecord => new SyncableRecord(
                    entityType: $record['entity_type'],
                    entityId: $record['entity_id'],
                    userId: 0,
                    version: (int) $record['version'],
                    payload: $record['payload'],
                    deletedAt: $record['deleted_at'] !== null ? new DateTimeImmutable($record['deleted_at']) : null,
                    lastModifiedByDeviceId: $record['last_modified_by_device_id'],
                    updatedAt: $record['updated_at'] !== null ? new DateTimeImmutable($record['updated_at']) : null,
                ),
                $json['data']['records'],
            ),
            latestVersion: (int) $json['data']['latest_version'],
            hasMore: (bool) $json['data']['has_more'],
        );
    }
}
