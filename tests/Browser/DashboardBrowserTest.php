<?php

declare(strict_types=1);

use App\Models\User;

it('redirects guests from dashboard to login', function () {
    $page = visit('/dashboard');

    $page->assertPathIs('/login')
        ->assertSee('Acceso sin contraseña')
        ->assertNoJavascriptErrors();
});

it('renders the dashboard for an authenticated user without javascript errors', function () {
    $user = User::factory()->create([
        'name' => 'Alejandro Cabeza',
        'email' => 'alejandro@example.com',
    ]);

    $this->actingAs($user);

    $page = visit('/dashboard');

    $page->assertPathIs('/dashboard')
        ->assertSee('¡Hola, Alejandro Cabeza!')
        ->assertSee('alejandro@example.com')
        ->assertNoJavascriptErrors();
});
