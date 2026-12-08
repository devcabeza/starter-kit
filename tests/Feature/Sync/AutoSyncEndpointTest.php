<?php

declare(strict_types=1);

use App\Domain\Sync\Enums\SyncOperation;
use App\Models\User;
use App\Ports\Out\Auth\RemoteAuthTokenStoreInterface;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use App\Ports\Out\Runtime\RuntimeEnvironmentInterface;
use App\Ports\Out\Sync\SyncOutboxRepositoryInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

function setAutoSyncEndpointEnv(bool $native, bool $online): void
{
    app()->instance(RuntimeEnvironmentInterface::class, new class($native) implements RuntimeEnvironmentInterface
    {
        public function __construct(private readonly bool $native) {}

        public function isNative(): bool
        {
            return $this->native;
        }
    });

    app()->instance(ConnectivityCheckerInterface::class, new class($online) implements ConnectivityCheckerInterface
    {
        public function __construct(private readonly bool $online) {}

        public function isOnline(): bool
        {
            return $this->online;
        }
    });
}

test('auto sync endpoint requires authentication', function (): void {
    $this->postJson('/sync/auto')->assertUnauthorized();
});

test('auto sync endpoint runs bidirectional sync silently on native online state', function (): void {
    setAutoSyncEndpointEnv(native: true, online: true);

    $user = User::factory()->create();
    $this->actingAs($user);

    app(RemoteAuthTokenStoreInterface::class)->store('sync-token-123', now()->addDay()->toDateTimeImmutable());

    $entityId = (string) Str::ulid();
    app(SyncOutboxRepositoryInterface::class)->enqueue(
        userId: $user->id,
        entityType: 'notes',
        entityId: $entityId,
        operation: SyncOperation::Upsert,
        baseVersion: 0,
        payload: ['title' => 'Auto synced'],
    );

    Http::fake([
        '*/api/v1/sync/push' => Http::response([
            'success' => true,
            'data' => [
                'server_time' => now()->toIso8601String(),
                'results' => [
                    [
                        'entity_type' => 'notes',
                        'entity_id' => $entityId,
                        'status' => 'applied',
                        'version' => 1,
                        'conflict_id' => null,
                    ],
                ],
            ],
        ]),
        '*/api/v1/sync/pull*' => Http::response([
            'success' => true,
            'data' => [
                'entity_type' => 'entitlements',
                'latest_version' => 0,
                'has_more' => false,
                'records' => [],
            ],
        ]),
    ]);

    $this->postJson('/sync/auto')->assertNoContent();

    $this->assertDatabaseCount('sync_outbox', 0);

    $resolvedDeviceId = session('device_id');
    expect($resolvedDeviceId)->toBeString()->not->toBeEmpty()->not->toBe('nativephp-device');

    Http::assertSent(function (Request $request) use ($resolvedDeviceId): bool {
        if (! str_contains($request->url(), '/api/v1/sync/push')) {
            return false;
        }

        return $request['device_id'] === $resolvedDeviceId;
    });
});

test('auto sync endpoint reuses persisted device_id across subsequent syncs', function (): void {
    setAutoSyncEndpointEnv(native: true, online: true);

    $user = User::factory()->create();
    $this->actingAs($user);

    app(RemoteAuthTokenStoreInterface::class)->store('sync-token-123', now()->addDay()->toDateTimeImmutable());

    $firstEntityId = (string) Str::ulid();
    $secondEntityId = (string) Str::ulid();

    app(SyncOutboxRepositoryInterface::class)->enqueue(
        userId: $user->id,
        entityType: 'notes',
        entityId: $firstEntityId,
        operation: SyncOperation::Upsert,
        baseVersion: 0,
        payload: ['title' => 'First sync'],
    );

    Http::fake([
        '*/api/v1/sync/push' => Http::response([
            'success' => true,
            'data' => [
                'server_time' => now()->toIso8601String(),
                'results' => [],
            ],
        ]),
        '*/api/v1/sync/pull*' => Http::response([
            'success' => true,
            'data' => [
                'entity_type' => 'entitlements',
                'latest_version' => 0,
                'has_more' => false,
                'records' => [],
            ],
        ]),
    ]);

    $this->postJson('/sync/auto')->assertNoContent();
    $firstDeviceId = session('device_id');

    app(SyncOutboxRepositoryInterface::class)->enqueue(
        userId: $user->id,
        entityType: 'notes',
        entityId: $secondEntityId,
        operation: SyncOperation::Upsert,
        baseVersion: 0,
        payload: ['title' => 'Second sync'],
    );

    $this->postJson('/sync/auto')->assertNoContent();
    $secondDeviceId = session('device_id');

    expect($firstDeviceId)->toBeString()->not->toBeEmpty()->not->toBe('nativephp-device');
    expect($secondDeviceId)->toBe($firstDeviceId);
});

test('auto sync endpoint no-ops when offline or on web', function (): void {
    Http::fake();
    $user = User::factory()->create();
    $this->actingAs($user);

    app(RemoteAuthTokenStoreInterface::class)->store('sync-token-123', now()->addDay()->toDateTimeImmutable());

    app(SyncOutboxRepositoryInterface::class)->enqueue(
        userId: $user->id,
        entityType: 'notes',
        entityId: (string) Str::ulid(),
        operation: SyncOperation::Upsert,
        baseVersion: 0,
        payload: ['title' => 'Stay queued'],
    );

    setAutoSyncEndpointEnv(native: true, online: false);
    $this->postJson('/sync/auto')->assertNoContent();

    setAutoSyncEndpointEnv(native: false, online: true);
    $this->postJson('/sync/auto')->assertNoContent();

    Http::assertNothingSent();
    $this->assertDatabaseCount('sync_outbox', 1);
});
