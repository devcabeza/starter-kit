<?php

declare(strict_types=1);

use App\Application\Auth\Actions\VerifyMagicLinkTokenAction;
use App\Application\Auth\DTOs\VerifyMagicLinkDTO;
use App\Application\Auth\Support\MagicLinkTokenHasher;
use App\Domain\Auth\Exceptions\InvalidMagicLinkTokenException;
use App\Domain\Auth\Exceptions\MagicLinkTokenAlreadyUsedException;
use App\Domain\Auth\Exceptions\MagicLinkTokenExpiredException;
use App\Domain\Auth\Models\MagicLinkToken;
use App\Domain\User\Models\User;
use App\Ports\Out\Persistence\MagicLinkTokenRepositoryInterface;
use App\Ports\Out\Persistence\UserRepositoryInterface;

function magicLinkActionHasher(): MagicLinkTokenHasher
{
    return new MagicLinkTokenHasher('test-app-key');
}

test('throws InvalidMagicLinkTokenException when token is empty or not found', function () {
    $userRepo = Mockery::mock(UserRepositoryInterface::class);
    $tokenRepo = Mockery::mock(MagicLinkTokenRepositoryInterface::class);

    $action = new VerifyMagicLinkTokenAction($userRepo, $tokenRepo, magicLinkActionHasher());

    $action->execute(new VerifyMagicLinkDTO('test@example.com', ''));
})->throws(InvalidMagicLinkTokenException::class);

test('throws MagicLinkTokenExpiredException when token has expired', function () {
    $userRepo = Mockery::mock(UserRepositoryInterface::class);
    $tokenRepo = Mockery::mock(MagicLinkTokenRepositoryInterface::class);

    $expiredToken = new MagicLinkToken(
        id: 1,
        userId: 10,
        email: 'test@example.com',
        tokenHash: magicLinkActionHasher()->hash('123456'),
        expiresAt: (new DateTimeImmutable)->modify('-5 minutes'),
    );

    $tokenRepo->shouldReceive('findValidToken')
        ->once()
        ->andReturn($expiredToken);

    $action = new VerifyMagicLinkTokenAction($userRepo, $tokenRepo, magicLinkActionHasher());

    $action->execute(new VerifyMagicLinkDTO('test@example.com', '123456'));
})->throws(MagicLinkTokenExpiredException::class);

test('throws MagicLinkTokenAlreadyUsedException when token was used', function () {
    $userRepo = Mockery::mock(UserRepositoryInterface::class);
    $tokenRepo = Mockery::mock(MagicLinkTokenRepositoryInterface::class);

    $usedToken = new MagicLinkToken(
        id: 1,
        userId: 10,
        email: 'test@example.com',
        tokenHash: magicLinkActionHasher()->hash('123456'),
        expiresAt: (new DateTimeImmutable)->modify('+10 minutes'),
        usedAt: new DateTimeImmutable,
    );

    $tokenRepo->shouldReceive('findValidToken')
        ->once()
        ->andReturn($usedToken);

    $action = new VerifyMagicLinkTokenAction($userRepo, $tokenRepo, magicLinkActionHasher());

    $action->execute(new VerifyMagicLinkDTO('test@example.com', '123456'));
})->throws(MagicLinkTokenAlreadyUsedException::class);

test('throws MagicLinkTokenAlreadyUsedException when a concurrent request consumed the token first', function () {
    $userRepo = Mockery::mock(UserRepositoryInterface::class);
    $tokenRepo = Mockery::mock(MagicLinkTokenRepositoryInterface::class);

    $validToken = new MagicLinkToken(
        id: 1,
        userId: 10,
        email: 'test@example.com',
        tokenHash: magicLinkActionHasher()->hash('123456'),
        expiresAt: (new DateTimeImmutable)->modify('+10 minutes'),
    );

    $tokenRepo->shouldReceive('findValidToken')
        ->once()
        ->andReturn($validToken);

    $tokenRepo->shouldReceive('consumeToken')
        ->once()
        ->with(1)
        ->andReturnFalse();

    $action = new VerifyMagicLinkTokenAction($userRepo, $tokenRepo, magicLinkActionHasher());

    $action->execute(new VerifyMagicLinkDTO('test@example.com', '123456'));
})->throws(MagicLinkTokenAlreadyUsedException::class);

test('falls back to the legacy sha256 digest for pre-migration tokens', function () {
    $userRepo = Mockery::mock(UserRepositoryInterface::class);
    $tokenRepo = Mockery::mock(MagicLinkTokenRepositoryInterface::class);
    $hasher = magicLinkActionHasher();

    $rawCode = '123456';
    $legacyToken = new MagicLinkToken(
        id: 2,
        userId: 10,
        email: 'test@example.com',
        tokenHash: $hasher->legacyHash($rawCode),
        expiresAt: (new DateTimeImmutable)->modify('+10 minutes'),
    );

    $tokenRepo->shouldReceive('findValidToken')
        ->once()
        ->with('test@example.com', $hasher->hash($rawCode))
        ->andReturnNull();

    $tokenRepo->shouldReceive('findValidToken')
        ->once()
        ->with('test@example.com', $hasher->legacyHash($rawCode))
        ->andReturn($legacyToken);

    $tokenRepo->shouldReceive('consumeToken')
        ->once()
        ->with(2)
        ->andReturnTrue();

    $userRepo->shouldReceive('markEmailAsVerified')
        ->once()
        ->with(10);

    $userRepo->shouldReceive('findById')
        ->once()
        ->with(10)
        ->andReturn(new User(id: 10, name: 'Test User', email: 'test@example.com'));

    $action = new VerifyMagicLinkTokenAction($userRepo, $tokenRepo, $hasher);

    $result = $action->execute(new VerifyMagicLinkDTO('test@example.com', $rawCode));

    expect($result->id)->toBe(10);
});

test('successfully consumes token, verifies email and returns user', function () {
    $userRepo = Mockery::mock(UserRepositoryInterface::class);
    $tokenRepo = Mockery::mock(MagicLinkTokenRepositoryInterface::class);

    $validToken = new MagicLinkToken(
        id: 1,
        userId: 10,
        email: 'test@example.com',
        tokenHash: magicLinkActionHasher()->hash('123456'),
        expiresAt: (new DateTimeImmutable)->modify('+10 minutes'),
    );

    $domainUser = new User(
        id: 10,
        name: 'Test User',
        email: 'test@example.com',
    );

    $tokenRepo->shouldReceive('findValidToken')
        ->once()
        ->andReturn($validToken);

    $tokenRepo->shouldReceive('consumeToken')
        ->once()
        ->with(1)
        ->andReturnTrue();

    $userRepo->shouldReceive('markEmailAsVerified')
        ->once()
        ->with(10);

    $userRepo->shouldReceive('findById')
        ->once()
        ->with(10)
        ->andReturn($domainUser);

    $action = new VerifyMagicLinkTokenAction($userRepo, $tokenRepo, magicLinkActionHasher());

    $result = $action->execute(new VerifyMagicLinkDTO('test@example.com', '123456'));

    expect($result->id)->toBe(10);
    expect($result->email)->toBe('test@example.com');
});
