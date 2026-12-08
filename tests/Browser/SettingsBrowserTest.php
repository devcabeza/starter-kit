<?php

declare(strict_types=1);

use App\Models\User;

it('renders the settings page and opens the delete account confirmation modal without javascript errors', function () {
    $user = User::factory()->create([
        'name' => 'Settings User',
        'email' => 'settings-browser@example.com',
    ]);

    $this->actingAs($user);

    $page = visit('/settings');

    $page->assertPathIs('/settings')
        ->assertSee('Configuraciones')
        ->assertSee('Seguridad y Autenticación')
        ->assertSee('Zona de Peligro')
        ->click('button:has-text("Eliminar Cuenta")')
        ->assertSee('Confirmar eliminación de cuenta')
        ->click('button:has-text("Cancelar")')
        ->assertNoJavascriptErrors();
});
