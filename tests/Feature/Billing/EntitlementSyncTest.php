<?php

declare(strict_types=1);

use App\Application\Billing\Actions\CheckUserEntitlementAction;
use App\Domain\Billing\Enums\EntitlementStatus;
use App\Listeners\PolarEventListener;
use App\Models\User;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use Danestves\LaravelPolar\Events\WebhookHandled;
use Laravel\Sanctum\Sanctum;

function setBillingConnectivity(bool $online): void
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

test('polar webhook persists entitlement and publishes it to sync pull', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $expiresAt = now()->addMonth()->toIso8601String();

    app(PolarEventListener::class)->handle(new WebhookHandled([
        'type' => 'subscription.active',
        'data' => [
            'id' => 'sub_polar_123',
            'status' => 'active',
            'current_period_end' => $expiresAt,
            'product' => ['name' => 'Pro Plan'],
            'customer' => [
                'external_id' => (string) $user->id,
                'email' => $user->email,
            ],
        ],
    ]));

    $this->assertDatabaseHas('entitlements', [
        'user_id' => $user->id,
        'plan' => 'Pro Plan',
        'status' => 'active',
        'polar_subscription_id' => 'sub_polar_123',
    ]);

    $this->getJson('/api/v1/sync/pull?entity_type=entitlements&since_version=0')
        ->assertOk()
        ->assertJsonCount(1, 'data.records')
        ->assertJsonPath('data.records.0.payload.plan', 'Pro Plan')
        ->assertJsonPath('data.records.0.payload.status', 'active');
});

test('device cannot overwrite entitlement via sync push because policy is server_wins', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    app(PolarEventListener::class)->handle(new WebhookHandled([
        'type' => 'subscription.created',
        'data' => [
            'id' => 'sub_polar_456',
            'product' => ['name' => 'Starter'],
            'customer' => ['email' => $user->email],
        ],
    ]));

    $pull = $this->getJson('/api/v1/sync/pull?entity_type=entitlements&since_version=0')->assertOk();
    $entityId = $pull->json('data.records.0.entity_id');

    $this->postJson('/api/v1/sync/push', [
        'device_id' => 'mobile-1',
        'changes' => [
            [
                'entity_type' => 'entitlements',
                'entity_id' => $entityId,
                'operation' => 'upsert',
                'base_version' => 1,
                'payload' => ['plan' => 'Enterprise', 'status' => 'active'],
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.results.0.status', 'rejected_server_wins');

    $this->getJson('/api/v1/sync/pull?entity_type=entitlements&since_version=0')
        ->assertOk()
        ->assertJsonPath('data.records.0.payload.plan', 'Starter');
});

test('expired entitlement fails open for 3-day grace when offline and denies when online or past grace', function (): void {
    $user = User::factory()->create();
    $expiredTwoDaysAgo = new DateTimeImmutable('-2 days');
    $expiredFourDaysAgo = new DateTimeImmutable('-4 days');

    app(PolarEventListener::class)->handle(new WebhookHandled([
        'type' => 'subscription.active',
        'data' => [
            'id' => 'sub_grace_1',
            'current_period_end' => $expiredTwoDaysAgo->format(DATE_ATOM),
            'product' => ['name' => 'Pro Plan'],
            'customer' => ['external_id' => (string) $user->id],
        ],
    ]));

    // Offline within 3-day grace -> allowed + inGracePeriod
    setBillingConnectivity(false);
    $offlineAccess = app(CheckUserEntitlementAction::class)->execute($user->id, new DateTimeImmutable('now'));
    expect($offlineAccess->hasAccess)->toBeTrue()
        ->and($offlineAccess->inGracePeriod)->toBeTrue()
        ->and($offlineAccess->offlineMode)->toBeTrue();

    // Online and expired -> denied
    setBillingConnectivity(true);
    $onlineAccess = app(CheckUserEntitlementAction::class)->execute($user->id, new DateTimeImmutable('now'));
    expect($onlineAccess->hasAccess)->toBeFalse()
        ->and($onlineAccess->inGracePeriod)->toBeFalse();

    // Offline past 3-day grace -> denied
    app(PolarEventListener::class)->handle(new WebhookHandled([
        'type' => 'subscription.active',
        'data' => [
            'id' => 'sub_grace_1',
            'current_period_end' => $expiredFourDaysAgo->format(DATE_ATOM),
            'product' => ['name' => 'Pro Plan'],
            'customer' => ['external_id' => (string) $user->id],
        ],
    ]));

    setBillingConnectivity(false);
    $pastGraceAccess = app(CheckUserEntitlementAction::class)->execute($user->id, new DateTimeImmutable('now'));
    expect($pastGraceAccess->hasAccess)->toBeFalse();
});

test('revoked entitlement denies access immediately even when offline', function (): void {
    $user = User::factory()->create();

    app(PolarEventListener::class)->handle(new WebhookHandled([
        'type' => 'subscription.revoked',
        'data' => [
            'id' => 'sub_revoked_1',
            'current_period_end' => now()->addMonth()->toIso8601String(),
            'product' => ['name' => 'Pro Plan'],
            'customer' => ['external_id' => (string) $user->id],
        ],
    ]));

    setBillingConnectivity(false);
    $access = app(CheckUserEntitlementAction::class)->execute($user->id);

    expect($access->hasAccess)->toBeFalse()
        ->and($access->status)->toBe(EntitlementStatus::Revoked);
});
