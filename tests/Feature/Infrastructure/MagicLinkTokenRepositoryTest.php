<?php

declare(strict_types=1);

use App\Domain\Auth\Models\MagicLinkToken;
use App\Models\User;
use App\Ports\Out\Persistence\MagicLinkTokenRepositoryInterface;

test('consumeToken succeeds once and fails on replay against the real database', function () {
    $user = User::factory()->create();
    $repository = app(MagicLinkTokenRepositoryInterface::class);

    $token = $repository->createToken(
        userId: $user->id,
        email: $user->email,
        tokenHash: hash('sha256', '123456'),
        expiresAt: new DateTimeImmutable('+10 minutes'),
    );

    expect($token)->toBeInstanceOf(MagicLinkToken::class)
        ->and($repository->consumeToken($token->id))->toBeTrue()
        ->and($repository->consumeToken($token->id))->toBeFalse();
});

test('findValidToken stops returning a token once it has been consumed', function () {
    $user = User::factory()->create();
    $repository = app(MagicLinkTokenRepositoryInterface::class);
    $tokenHash = hash('sha256', '654321');

    $token = $repository->createToken(
        userId: $user->id,
        email: $user->email,
        tokenHash: $tokenHash,
        expiresAt: new DateTimeImmutable('+10 minutes'),
    );

    expect($repository->findValidToken($user->email, $tokenHash))->not->toBeNull();

    $repository->consumeToken($token->id);

    expect($repository->findValidToken($user->email, $tokenHash))->toBeNull();
});
