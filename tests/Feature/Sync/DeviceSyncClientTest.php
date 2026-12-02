<?php

declare(strict_types=1);

use App\Application\Sync\Actions\RunDeviceSyncAction;
use App\Application\Sync\DTOs\DeviceSyncRequestDTO;
use App\Domain\Sync\Enums\SyncCategory;
use App\Domain\Sync\Enums\SyncConflictPolicy;
use App\Domain\Sync\Enums\SyncOperation;
use App\Domain\Sync\Models\SyncEntityDefinition;
use App\Infrastructure\Persistence\Eloquent\Concerns\Syncable;
use App\Models\User;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use App\Ports\Out\Sync\SyncCursorRepositoryInterface;
use App\Ports\Out\Sync\SyncEntityRegistryInterface;
use App\Ports\Out\Sync\SyncOutboxRepositoryInterface;
use App\Ports\Out\Sync\SyncRecordStoreInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

function setDeviceSyncConnectivity(bool $online): void
{
    app()->instance(ConnectivityCheckerInterface::class, new class($online) implements ConnectivityCheckerInterface
    {
        public function __construct(private readonly bool $online) {}

        public function isOnline(): bool
        {
            return $this->online;
        }
    });
}

test('device sync skips cleanly when offline and keeps outbox intact', function (): void {
    setDeviceSyncConnectivity(false);
    $user = User::factory()->create();

    app(SyncOutboxRepositoryInterface::class)->enqueue(
        userId: $user->id,
        entityType: 'notes',
        entityId: (string) Str::ulid(),
        operation: SyncOperation::Upsert,
        baseVersion: 0,
        payload: ['title' => 'Offline draft'],
    );

    $result = app(RunDeviceSyncAction::class)->execute(new DeviceSyncRequestDTO(
        userId: $user->id,
        deviceId: 'device-1',
        bearerToken: 'token-123',
    ));

    expect($result->skippedOffline)->toBeTrue()
        ->and($result->pushedCount)->toBe(0)
        ->and($result->pulledCount)->toBe(0);

    $this->assertDatabaseCount('sync_outbox', 1);
});

test('device sync pushes outbox, pulls remote deltas, and advances cursor', function (): void {
    setDeviceSyncConnectivity(true);
    $user = User::factory()->create();

    app(SyncEntityRegistryInterface::class)->register(new SyncEntityDefinition(
        entityType: 'notes',
        category: SyncCategory::Syncable,
        conflictPolicy: SyncConflictPolicy::Lww,
    ));

    $localNoteId = (string) Str::ulid();
    $remoteNoteId = (string) Str::ulid();

    app(SyncOutboxRepositoryInterface::class)->enqueue(
        userId: $user->id,
        entityType: 'notes',
        entityId: $localNoteId,
        operation: SyncOperation::Upsert,
        baseVersion: 0,
        payload: ['title' => 'Local note'],
    );

    Http::fake([
        '*/api/v1/sync/push' => Http::response([
            'success' => true,
            'data' => [
                'server_time' => now()->toIso8601String(),
                'results' => [
                    [
                        'entity_type' => 'notes',
                        'entity_id' => $localNoteId,
                        'status' => 'applied',
                        'version' => 1,
                        'conflict_id' => null,
                    ],
                ],
            ],
        ]),
        '*/api/v1/sync/pull?entity_type=entitlements*' => Http::response([
            'success' => true,
            'data' => [
                'entity_type' => 'entitlements',
                'latest_version' => 0,
                'has_more' => false,
                'records' => [],
            ],
        ]),
        '*/api/v1/sync/pull?entity_type=notes*' => Http::response([
            'success' => true,
            'data' => [
                'entity_type' => 'notes',
                'latest_version' => 2,
                'has_more' => false,
                'records' => [
                    [
                        'entity_type' => 'notes',
                        'entity_id' => $remoteNoteId,
                        'version' => 2,
                        'payload' => ['title' => 'From another device'],
                        'deleted_at' => null,
                        'last_modified_by_device_id' => 'device-2',
                        'updated_at' => now()->toIso8601String(),
                    ],
                ],
            ],
        ]),
    ]);

    $result = app(RunDeviceSyncAction::class)->execute(new DeviceSyncRequestDTO(
        userId: $user->id,
        deviceId: 'device-1',
        bearerToken: 'token-123',
    ));

    expect($result->skippedOffline)->toBeFalse()
        ->and($result->pushedCount)->toBe(1)
        ->and($result->pulledCount)->toBe(1)
        ->and($result->conflictsCount)->toBe(0);

    $this->assertDatabaseCount('sync_outbox', 0);
    expect(app(SyncCursorRepositoryInterface::class)->getCursor($user->id, 'notes'))->toBe(2);

    $pulled = app(SyncRecordStoreInterface::class)->findByEntity('notes', $remoteNoteId, $user->id);
    expect($pulled)->not->toBeNull()
        ->and($pulled?->payload['title'])->toBe('From another device');
});

test('Syncable trait enqueues model saves and deletes to outbox unless suppressed', function (): void {
    Schema::create('syncable_test_notes', function (Blueprint $table): void {
        $table->ulid('id')->primary();
        $table->foreignId('user_id');
        $table->string('title');
        $table->unsignedBigInteger('sync_version')->default(0);
        $table->timestamps();
    });

    $modelClass = new class extends Model
    {
        use HasUlids;
        use Syncable;

        protected $table = 'syncable_test_notes';

        protected $fillable = ['user_id', 'title', 'sync_version'];
    };

    $user = User::factory()->create();
    $modelClass::forceOutboxRecording(true);

    try {
        $note = $modelClass::query()->create([
            'user_id' => $user->id,
            'title' => 'Created offline',
            'sync_version' => 0,
        ]);

        $this->assertDatabaseHas('sync_outbox', [
            'user_id' => $user->id,
            'entity_type' => 'syncable_test_notes',
            'entity_id' => $note->getKey(),
            'operation' => 'upsert',
        ]);

        $modelClass::withoutSyncing(function () use ($modelClass, $user): void {
            $modelClass::query()->create([
                'user_id' => $user->id,
                'title' => 'Pulled from server',
                'sync_version' => 5,
            ]);
        });

        $this->assertDatabaseCount('sync_outbox', 1);

        $note->delete();
        $this->assertDatabaseHas('sync_outbox', [
            'entity_id' => $note->getKey(),
            'operation' => 'delete',
        ]);
    } finally {
        $modelClass::forceOutboxRecording(false);
        Schema::dropIfExists('syncable_test_notes');
    }
});
