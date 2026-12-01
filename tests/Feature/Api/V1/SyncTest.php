<?php

declare(strict_types=1);

use App\Domain\Sync\Enums\SyncCategory;
use App\Domain\Sync\Enums\SyncConflictPolicy;
use App\Domain\Sync\Models\SyncableRecord;
use App\Domain\Sync\Models\SyncEntityDefinition;
use App\Models\User;
use App\Ports\Out\Sync\SyncEntityRegistryInterface;
use App\Ports\Out\Sync\SyncRecordStoreInterface;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $registry = app(SyncEntityRegistryInterface::class);
    $registry->register(new SyncEntityDefinition(
        entityType: 'notes',
        category: SyncCategory::Syncable,
        conflictPolicy: SyncConflictPolicy::Lww,
    ));
    $registry->register(new SyncEntityDefinition(
        entityType: 'entitlements',
        category: SyncCategory::Syncable,
        conflictPolicy: SyncConflictPolicy::ServerWins,
    ));
    $registry->register(new SyncEntityDefinition(
        entityType: 'device_prefs',
        category: SyncCategory::Local,
    ));
});

test('sync endpoints require authentication', function (): void {
    $this->postJson('/api/v1/sync/push', [])->assertUnauthorized();
    $this->getJson('/api/v1/sync/pull?entity_type=notes')->assertUnauthorized();
    $this->getJson('/api/v1/sync/conflicts')->assertUnauthorized();
});

test('push creates records with monotonic versions and pull returns delta since cursor', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $noteA = (string) Str::ulid();
    $noteB = (string) Str::ulid();

    $this->postJson('/api/v1/sync/push', [
        'device_id' => 'device-a',
        'changes' => [
            [
                'entity_type' => 'notes',
                'entity_id' => $noteA,
                'operation' => 'upsert',
                'base_version' => 0,
                'payload' => ['title' => 'First note'],
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.results.0.status', 'applied')
        ->assertJsonPath('data.results.0.version', 1)
        ->assertJsonPath('data.results.0.conflict_id', null);

    $this->postJson('/api/v1/sync/push', [
        'device_id' => 'device-a',
        'changes' => [
            [
                'entity_type' => 'notes',
                'entity_id' => $noteB,
                'operation' => 'upsert',
                'base_version' => 0,
                'payload' => ['title' => 'Second note'],
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.results.0.status', 'applied')
        ->assertJsonPath('data.results.0.version', 2);

    $this->getJson('/api/v1/sync/pull?entity_type=notes&since_version=1')
        ->assertOk()
        ->assertJsonPath('data.latest_version', 2)
        ->assertJsonPath('data.has_more', false)
        ->assertJsonCount(1, 'data.records')
        ->assertJsonPath('data.records.0.entity_id', $noteB)
        ->assertJsonPath('data.records.0.payload.title', 'Second note');
});

test('concurrent offline edit resolves via LWW and records conflict log', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $noteId = (string) Str::ulid();

    // Device A creates record at version 1
    $this->postJson('/api/v1/sync/push', [
        'device_id' => 'device-a',
        'changes' => [
            [
                'entity_type' => 'notes',
                'entity_id' => $noteId,
                'operation' => 'upsert',
                'base_version' => 0,
                'payload' => ['title' => 'Initial'],
            ],
        ],
    ])->assertOk();

    // Device A updates record to version 2
    $this->postJson('/api/v1/sync/push', [
        'device_id' => 'device-a',
        'changes' => [
            [
                'entity_type' => 'notes',
                'entity_id' => $noteId,
                'operation' => 'upsert',
                'base_version' => 1,
                'payload' => ['title' => 'Edit from A'],
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.results.0.version', 2);

    // Device B (stale base_version = 1) pushes offline edit -> LWW wins & logs conflict
    $pushB = $this->postJson('/api/v1/sync/push', [
        'device_id' => 'device-b',
        'changes' => [
            [
                'entity_type' => 'notes',
                'entity_id' => $noteId,
                'operation' => 'upsert',
                'base_version' => 1,
                'payload' => ['title' => 'Edit from B'],
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.results.0.status', 'conflict_resolved')
        ->assertJsonPath('data.results.0.version', 3);

    $conflictId = $pushB->json('data.results.0.conflict_id');
    expect($conflictId)->toBeString()->not->toBeEmpty();

    $this->getJson('/api/v1/sync/pull?entity_type=notes&since_version=0')
        ->assertOk()
        ->assertJsonPath('data.records.0.payload.title', 'Edit from B')
        ->assertJsonPath('data.records.0.version', 3);

    $this->getJson('/api/v1/sync/conflicts')
        ->assertOk()
        ->assertJsonCount(1, 'data.conflicts')
        ->assertJsonPath('data.conflicts.0.id', $conflictId)
        ->assertJsonPath('data.conflicts.0.device_id', 'device-b')
        ->assertJsonPath('data.conflicts.0.policy', 'lww')
        ->assertJsonPath('data.conflicts.0.base_version', 1)
        ->assertJsonPath('data.conflicts.0.server_version', 2)
        ->assertJsonPath('data.conflicts.0.winning_payload.title', 'Edit from B')
        ->assertJsonPath('data.conflicts.0.losing_payload.title', 'Edit from A');
});

test('delete operation writes tombstone and propagates on pull', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $noteId = (string) Str::ulid();

    $this->postJson('/api/v1/sync/push', [
        'device_id' => 'device-a',
        'changes' => [
            [
                'entity_type' => 'notes',
                'entity_id' => $noteId,
                'operation' => 'upsert',
                'base_version' => 0,
                'payload' => ['title' => 'To be deleted'],
            ],
        ],
    ])->assertOk();

    $this->postJson('/api/v1/sync/push', [
        'device_id' => 'device-a',
        'changes' => [
            [
                'entity_type' => 'notes',
                'entity_id' => $noteId,
                'operation' => 'delete',
                'base_version' => 1,
                'payload' => ['title' => 'To be deleted'],
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.results.0.status', 'applied')
        ->assertJsonPath('data.results.0.version', 2);

    $pull = $this->getJson('/api/v1/sync/pull?entity_type=notes&since_version=1')
        ->assertOk()
        ->assertJsonCount(1, 'data.records')
        ->assertJsonPath('data.records.0.version', 2);

    expect($pull->json('data.records.0.deleted_at'))->not->toBeNull();
});

test('server_wins policy rejects client mutation and preserves server state', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $entitlementId = (string) Str::ulid();
    app(SyncRecordStoreInterface::class)->saveRecord(new SyncableRecord(
        entityType: 'entitlements',
        entityId: $entitlementId,
        userId: $user->id,
        version: 1,
        payload: ['plan' => 'free'],
    ));

    $this->postJson('/api/v1/sync/push', [
        'device_id' => 'device-a',
        'changes' => [
            [
                'entity_type' => 'entitlements',
                'entity_id' => $entitlementId,
                'operation' => 'upsert',
                'base_version' => 1,
                'payload' => ['plan' => 'pro'],
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.results.0.status', 'rejected_server_wins')
        ->assertJsonPath('data.results.0.version', 1);

    $this->getJson('/api/v1/sync/pull?entity_type=entitlements&since_version=0')
        ->assertOk()
        ->assertJsonPath('data.records.0.payload.plan', 'free');

    $this->getJson('/api/v1/sync/conflicts')
        ->assertOk()
        ->assertJsonPath('data.conflicts.0.policy', 'server_wins')
        ->assertJsonPath('data.conflicts.0.winning_payload.plan', 'free')
        ->assertJsonPath('data.conflicts.0.losing_payload.plan', 'pro');
});

test('unknown or non-syncable entity returns 422', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/sync/pull?entity_type=unknown_entity')
        ->assertUnprocessable();

    $this->getJson('/api/v1/sync/pull?entity_type=device_prefs')
        ->assertUnprocessable();
});

test('sync records and conflicts are isolated per user', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    Sanctum::actingAs($userA);
    $this->postJson('/api/v1/sync/push', [
        'device_id' => 'device-a',
        'changes' => [
            [
                'entity_type' => 'notes',
                'entity_id' => (string) Str::ulid(),
                'operation' => 'upsert',
                'base_version' => 0,
                'payload' => ['title' => 'User A secret'],
            ],
        ],
    ])->assertOk();

    Sanctum::actingAs($userB);
    $this->getJson('/api/v1/sync/pull?entity_type=notes&since_version=0')
        ->assertOk()
        ->assertJsonCount(0, 'data.records')
        ->assertJsonPath('data.latest_version', 0);
});
