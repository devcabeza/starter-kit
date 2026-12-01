<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Application\Sync\Actions\ListSyncConflictsAction;
use App\Application\Sync\Actions\PullSyncChangesAction;
use App\Application\Sync\Actions\PushSyncChangesAction;
use App\Application\Sync\DTOs\PullSyncRequestDTO;
use App\Application\Sync\DTOs\PushChangeDTO;
use App\Application\Sync\DTOs\PushItemResultDTO;
use App\Application\Sync\DTOs\PushSyncRequestDTO;
use App\Domain\Sync\Enums\SyncOperation;
use App\Domain\Sync\Exceptions\NonSyncableEntityException;
use App\Domain\Sync\Exceptions\UnknownSyncEntityException;
use App\Domain\Sync\Models\SyncableRecord;
use App\Domain\Sync\Models\SyncConflict;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SyncController extends Controller
{
    public function push(Request $request, PushSyncChangesAction $action): JsonResponse
    {
        /** @var array{device_id: string, changes: list<array{entity_type: string, entity_id: string, operation: string, base_version: int, payload: array<string, mixed>}>} $validated */
        $validated = $request->validate([
            'device_id' => ['required', 'string', 'max:100'],
            'changes' => ['required', 'array', 'min:1', 'max:100'],
            'changes.*.entity_type' => ['required', 'string', 'max:100'],
            'changes.*.entity_id' => ['required', 'ulid'],
            'changes.*.operation' => ['required', 'string', Rule::in(array_column(SyncOperation::cases(), 'value'))],
            'changes.*.base_version' => ['required', 'integer', 'min:0'],
            'changes.*.payload' => ['required', 'array'],
        ]);

        $user = $request->user();
        if ($user === null) {
            return ApiResponse::error('Unauthenticated.', statusCode: 401);
        }

        $changes = array_map(
            fn (array $change): PushChangeDTO => new PushChangeDTO(
                entityType: $change['entity_type'],
                entityId: $change['entity_id'],
                operation: SyncOperation::from($change['operation']),
                baseVersion: (int) $change['base_version'],
                payload: $change['payload'],
            ),
            $validated['changes'],
        );

        try {
            $result = $action->execute(new PushSyncRequestDTO(
                userId: $user->getAuthIdentifier(),
                deviceId: $validated['device_id'],
                changes: $changes,
            ));
        } catch (UnknownSyncEntityException|NonSyncableEntityException $e) {
            return ApiResponse::error($e->getMessage(), statusCode: 422);
        }

        return ApiResponse::success([
            'server_time' => $result->serverTime->format(DATE_ATOM),
            'results' => array_map(
                fn (PushItemResultDTO $item): array => [
                    'entity_type' => $item->entityType,
                    'entity_id' => $item->entityId,
                    'status' => $item->status->value,
                    'version' => $item->version,
                    'conflict_id' => $item->conflictId,
                ],
                $result->results,
            ),
        ], 'Sync push processed.');
    }

    public function pull(Request $request, PullSyncChangesAction $action): JsonResponse
    {
        /** @var array{entity_type: string, since_version?: int, limit?: int} $validated */
        $validated = $request->validate([
            'entity_type' => ['required', 'string', 'max:100'],
            'since_version' => ['sometimes', 'integer', 'min:0'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:500'],
        ]);

        $user = $request->user();
        if ($user === null) {
            return ApiResponse::error('Unauthenticated.', statusCode: 401);
        }

        try {
            $result = $action->execute(new PullSyncRequestDTO(
                userId: $user->getAuthIdentifier(),
                entityType: $validated['entity_type'],
                sinceVersion: (int) ($validated['since_version'] ?? 0),
                limit: (int) ($validated['limit'] ?? 100),
            ));
        } catch (UnknownSyncEntityException|NonSyncableEntityException $e) {
            return ApiResponse::error($e->getMessage(), statusCode: 422);
        }

        return ApiResponse::success([
            'entity_type' => $result->entityType,
            'latest_version' => $result->latestVersion,
            'has_more' => $result->hasMore,
            'records' => array_map(
                fn (SyncableRecord $record): array => [
                    'entity_type' => $record->entityType,
                    'entity_id' => $record->entityId,
                    'version' => $record->version,
                    'payload' => $record->payload,
                    'deleted_at' => $record->deletedAt?->format(DATE_ATOM),
                    'last_modified_by_device_id' => $record->lastModifiedByDeviceId,
                    'updated_at' => $record->updatedAt?->format(DATE_ATOM),
                ],
                $result->records,
            ),
        ], 'Sync pull completed.');
    }

    public function conflicts(Request $request, ListSyncConflictsAction $action): JsonResponse
    {
        /** @var array{limit?: int} $validated */
        $validated = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        $user = $request->user();
        if ($user === null) {
            return ApiResponse::error('Unauthenticated.', statusCode: 401);
        }

        $conflicts = $action->execute(
            userId: $user->getAuthIdentifier(),
            limit: (int) ($validated['limit'] ?? 50),
        );

        return ApiResponse::success([
            'conflicts' => array_map(
                fn (SyncConflict $conflict): array => [
                    'id' => $conflict->id,
                    'entity_type' => $conflict->entityType,
                    'entity_id' => $conflict->entityId,
                    'device_id' => $conflict->deviceId,
                    'policy' => $conflict->policy->value,
                    'base_version' => $conflict->baseVersion,
                    'server_version' => $conflict->serverVersion,
                    'winning_payload' => $conflict->winningPayload,
                    'losing_payload' => $conflict->losingPayload,
                    'resolved_at' => $conflict->resolvedAt->format(DATE_ATOM),
                ],
                $conflicts,
            ),
        ], 'Sync conflicts retrieved.');
    }
}
