<?php

declare(strict_types=1);

use App\Models\User;

it('renders the profile page and updates profile information without javascript errors', function () {
    $user = User::factory()->create([
        'name' => 'Original Name',
        'email' => 'profile-browser@example.com',
    ]);

    $this->actingAs($user);

    $page = visit('/profile');

    $page->assertPathIs('/profile')
        ->assertSee('Mi Perfil')
        ->assertSee('Original Name')
        ->fill('input[name="name"]', 'Updated Browser Name')
        ->press('Guardar Cambios')
        ->assertSee('Tu perfil se ha actualizado correctamente.')
        ->assertSee('Updated Browser Name')
        ->assertNoJavascriptErrors();
});
