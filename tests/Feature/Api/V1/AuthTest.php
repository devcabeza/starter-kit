<?php

declare(strict_types=1);

use App\Infrastructure\Mail\MagicLinkMail;
use App\Livewire\Auth\MagicLogin;
use App\Livewire\Auth\VerifyToken;
use App\Ports\Out\Auth\RemoteAuthTokenStoreInterface;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use App\Ports\Out\Runtime\RuntimeEnvironmentInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

function setAuthRuntime(bool $native, bool $online = true): void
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

test('api magic-link queues mail on server and verify returns sanctum token', function (): void {
    Mail::fake();
    setAuthRuntime(native: false, online: true);

    $this->postJson('/api/v1/auth/magic-link', [
        'email' => 'mobile-client@example.com',
    ])->assertOk();

    $sentToken = null;
    Mail::assertQueued(MagicLinkMail::class, function (MagicLinkMail $mail) use (&$sentToken): bool {
        $sentToken = $mail->tokenCode;

        return $mail->emailAddress === 'mobile-client@example.com';
    });

    expect($sentToken)->toBeString()->toHaveLength(6);

    $verify = $this->postJson('/api/v1/auth/verify', [
        'email' => 'mobile-client@example.com',
        'token' => $sentToken,
        'device_name' => 'pixel-9',
    ])->assertOk();

    $bearerToken = $verify->json('data.token');
    expect($bearerToken)->toBeString()->not->toBeEmpty();
    expect($verify->json('data.user.email'))->toBe('mobile-client@example.com');

    $this->withToken($bearerToken)
        ->getJson('/api/v1/user')
        ->assertOk()
        ->assertJsonPath('data.email', 'mobile-client@example.com');
});

test('api verify returns 422 for invalid code', function (): void {
    setAuthRuntime(native: false, online: true);

    $this->postJson('/api/v1/auth/verify', [
        'email' => 'nobody@example.com',
        'token' => '000000',
    ])->assertUnprocessable();
});

test('native runtime delegates magic login and verification to remote server api', function (): void {
    Mail::fake();
    setAuthRuntime(native: true, online: true);

    Http::fake([
        '*/api/v1/auth/magic-link' => Http::response([
            'success' => true,
            'message' => 'Código de verificación enviado.',
            'data' => null,
        ]),
        '*/api/v1/auth/verify' => Http::response([
            'success' => true,
            'message' => 'Autenticación completada con éxito.',
            'data' => [
                'token' => 'sanctum-remote-token-xyz',
                'expires_at' => now()->addDays(30)->toIso8601String(),
                'user' => [
                    'id' => 99,
                    'name' => 'Remote User',
                    'email' => 'remote@example.com',
                ],
            ],
        ]),
    ]);

    Livewire::test(MagicLogin::class)
        ->set('email', 'remote@example.com')
        ->call('submit')
        ->assertRedirect(route('auth.verify', ['email' => 'remote@example.com']));

    // Mobile device did NOT queue SMTP mail or create user before verification
    Mail::assertNothingQueued();
    $this->assertDatabaseMissing('users', ['email' => 'remote@example.com']);

    Livewire::test(VerifyToken::class, ['email' => 'remote@example.com'])
        ->set('token', '123456')
        ->call('verify')
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('users', ['email' => 'remote@example.com']);
    expect(app(RemoteAuthTokenStoreInterface::class)->getToken())->toBe('sanctum-remote-token-xyz');

    $resolvedDeviceId = session('device_id');
    expect($resolvedDeviceId)->toBeString()->not->toBeEmpty()->not->toBe('nativephp-mobile');

    Http::assertSent(function (Request $request) use ($resolvedDeviceId): bool {
        if (! str_contains($request->url(), '/api/v1/auth/verify')) {
            return false;
        }

        return $request['device_name'] === $resolvedDeviceId;
    });
});
