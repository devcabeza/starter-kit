<?php

declare(strict_types=1);

use App\Application\Sync\Actions\RunDeviceSyncAction;
use App\Application\Sync\DTOs\DeviceSyncRequestDTO;
use App\Domain\Sync\Enums\SyncCategory;
use App\Domain\Sync\Enums\SyncConflictPolicy;
use App\Domain\Sync\Models\SyncEntityDefinition;
use App\Infrastructure\Persistence\Eloquent\Models\SyncableModel;
use App\Models\User;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use App\Ports\Out\Sync\SyncEntityRegistryInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class PullHydrationNote extends SyncableModel
{
    protected $table = 'syncable_pull_notes';

    protected $fillable = ['user_id', 'title', 'sync_version'];
}

test('pull hydrates registered SyncableModel table for upserts and deletes without re-enqueuing outbox', function (): void {
    Schema::create('syncable_pull_notes', function (Blueprint $table): void {
        $table->ulid('id')->primary();
        $table->foreignId('user_id');
        $table->string('title');
        $table->unsignedBigInteger('sync_version')->default(0);
        $table->timestamps();
    });

    PullHydrationNote::forceOutboxRecording(true);

    try {
        app()->instance(ConnectivityCheckerInterface::class, new class implements ConnectivityCheckerInterface
        {
            public function isOnline(): bool
            {
                return true;
            }
        });

        app(SyncEntityRegistryInterface::class)->register(new SyncEntityDefinition(
            entityType: 'syncable_pull_notes',
            category: SyncCategory::Syncable,
            conflictPolicy: SyncConflictPolicy::Lww,
            modelClass: PullHydrationNote::class,
        ));

        $user = User::factory()->create();
        $noteId = (string) Str::ulid();

        Http::fake([
            '*/api/v1/sync/pull?entity_type=entitlements*' => Http::response([
                'success' => true,
                'data' => [
                    'entity_type' => 'entitlements',
                    'latest_version' => 0,
                    'has_more' => false,
                    'records' => [],
                ],
            ]),
            '*/api/v1/sync/pull?entity_type=syncable_pull_notes&since_version=0*' => Http::response([
                'success' => true,
                'data' => [
                    'entity_type' => 'syncable_pull_notes',
                    'latest_version' => 4,
                    'has_more' => false,
                    'records' => [
                        [
                            'entity_type' => 'syncable_pull_notes',
                            'entity_id' => $noteId,
                            'version' => 4,
                            'payload' => ['title' => 'Hydrated from server'],
                            'deleted_at' => null,
                            'last_modified_by_device_id' => 'device-2',
                            'updated_at' => now()->toIso8601String(),
                        ],
                    ],
                ],
            ]),
            '*/api/v1/sync/pull?entity_type=syncable_pull_notes&since_version=4*' => Http::response([
                'success' => true,
                'data' => [
                    'entity_type' => 'syncable_pull_notes',
                    'latest_version' => 5,
                    'has_more' => false,
                    'records' => [
                        [
                            'entity_type' => 'syncable_pull_notes',
                            'entity_id' => $noteId,
                            'version' => 5,
                            'payload' => ['title' => 'Hydrated from server'],
                            'deleted_at' => now()->toIso8601String(),
                            'last_modified_by_device_id' => 'device-2',
                            'updated_at' => now()->toIso8601String(),
                        ],
                    ],
                ],
            ]),
        ]);

        // First pull: upsert hydrates local table without touching sync_outbox
        app(RunDeviceSyncAction::class)->execute(new DeviceSyncRequestDTO(
            userId: $user->id,
            deviceId: 'device-1',
            bearerToken: 'token-123',
        ));

        $this->assertDatabaseHas('syncable_pull_notes', [
            'id' => $noteId,
            'user_id' => $user->id,
            'title' => 'Hydrated from server',
            'sync_version' => 4,
        ]);
        $this->assertDatabaseCount('sync_outbox', 0);

        // Second pull: tombstone deletes local row without touching sync_outbox
        app(RunDeviceSyncAction::class)->execute(new DeviceSyncRequestDTO(
            userId: $user->id,
            deviceId: 'device-1',
            bearerToken: 'token-123',
        ));

        $this->assertDatabaseMissing('syncable_pull_notes', ['id' => $noteId]);
        $this->assertDatabaseCount('sync_outbox', 0);
    } finally {
        PullHydrationNote::forceOutboxRecording(false);
        Schema::dropIfExists('syncable_pull_notes');
    }
});
