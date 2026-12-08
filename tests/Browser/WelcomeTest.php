<?php

declare(strict_types=1);

it('renders the welcome page in a real browser without javascript errors', function () {
    $page = visit('/');

    $page->assertSee('Laravertex')
        ->assertNoJavascriptErrors();
});
