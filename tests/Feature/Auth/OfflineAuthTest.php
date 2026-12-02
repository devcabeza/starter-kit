<?php

declare(strict_types=1);

use App\Livewire\Auth\MagicLogin;
use App\Livewire\Auth\VerifyToken;
use App\Models\User;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

function bindConnectivity(bool $online): void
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

test('magic login fails fast when offline without creating user or queueing mail', function (): void {
    Mail::fake();
    bindConnectivity(false);

    Livewire::test(MagicLogin::class)
        ->set('email', 'offline-user@example.com')
        ->call('submit')
        ->assertHasErrors(['email']);

    $this->assertDatabaseMissing('users', ['email' => 'offline-user@example.com']);
    $this->assertDatabaseCount('magic_link_tokens', 0);
    Mail::assertNothingQueued();
});

test('verify token resend fails fast when offline without queueing mail', function (): void {
    Mail::fake();
    bindConnectivity(false);

    Livewire::test(VerifyToken::class, ['email' => 'offline-user@example.com'])
        ->call('resend')
        ->assertSet('errorMessage', 'Necesitas conexión a internet para reenviar el código.');

    Mail::assertNothingQueued();
});

test('expired token does not lock out an offline user on dashboard or settings', function (): void {
    bindConnectivity(false);
    $user = User::factory()->create();

    $expiredAt = now()->subDay()->toIso8601String();

    $this->actingAs($user)
        ->withSession([
            'auth_verified_at' => now()->subDays(2)->toIso8601String(),
            'auth_token_expires_at' => $expiredAt,
        ])
        ->get('/dashboard')
        ->assertOk();

    $this->assertAuthenticatedAs($user);

    $this->actingAs($user)
        ->withSession([
            'auth_verified_at' => now()->subDays(2)->toIso8601String(),
            'auth_token_expires_at' => $expiredAt,
        ])
        ->get('/settings')
        ->assertOk();
});

test('expired token forces re-authentication once connectivity is restored', function (): void {
    bindConnectivity(true);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession([
            'auth_verified_at' => now()->subDays(2)->toIso8601String(),
            'auth_token_expires_at' => now()->subMinute()->toIso8601String(),
        ])
        ->get('/dashboard')
        ->assertRedirect(route('auth.login'));

    $this->assertGuest();
});

test('valid token allows access when online', function (): void {
    bindConnectivity(true);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession([
            'auth_verified_at' => now()->toIso8601String(),
            'auth_token_expires_at' => now()->addDay()->toIso8601String(),
        ])
        ->get('/dashboard')
        ->assertOk();

    $this->assertAuthenticatedAs($user);
});
