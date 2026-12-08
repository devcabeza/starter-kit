<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;

it('renders the magic login page and redirects to verification after submitting email', function () {
    Mail::fake();

    $page = visit('/auth');

    $page->assertSee('Acceso sin contraseña')
        ->type('#email', 'browser-user@example.com')
        ->press('Continuar con Email')
        ->assertPathIs('/auth/verify')
        ->assertSee('Revisa tu correo')
        ->assertSee('browser-user@example.com')
        ->assertNoJavascriptErrors();
});

it('renders the verify token page and handles invalid code submission without javascript errors', function () {
    $page = visit('/auth/verify?email=browser-user@example.com');

    $page->assertSee('Revisa tu correo')
        ->assertSee('browser-user@example.com')
        ->type('#token', '000000')
        ->press('Verificar y Entrar')
        ->assertNoJavascriptErrors();
});
