<?php

declare(strict_types=1);

use App\Livewire\Profile\EditProfile;
use App\Livewire\Settings\AccountSettings;
use App\Models\User;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use Livewire\Livewire;

function setAccountConnectivity(bool $online): void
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

test('profile update is blocked when offline without mutating user', function (): void {
    setAccountConnectivity(false);
    $user = User::factory()->create([
        'name' => 'Original Name',
        'email' => 'original@example.com',
    ]);

    $this->actingAs($user);

    Livewire::test(EditProfile::class)
        ->set('name', 'Changed Offline')
        ->set('email', 'changed@example.com')
        ->call('save')
        ->assertHasErrors(['email']);

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'name' => 'Original Name',
        'email' => 'original@example.com',
    ]);
});

test('account deletion is blocked when offline without logging out or deleting user', function (): void {
    setAccountConnectivity(false);
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(AccountSettings::class)
        ->call('deleteAccount')
        ->assertHasErrors(['account']);

    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseHas('users', ['id' => $user->id]);
});
