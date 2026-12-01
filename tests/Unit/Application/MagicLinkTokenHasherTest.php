<?php

declare(strict_types=1);

use App\Application\Auth\Support\MagicLinkTokenHasher;

test('hashes tokens with a keyed digest instead of a bare sha256', function () {
    $hasher = new MagicLinkTokenHasher('test-app-key');

    expect($hasher->hash('123456'))
        ->not->toBe(hash('sha256', '123456'))
        ->toBe(hash_hmac('sha256', '123456', 'test-app-key'));
});

test('is deterministic and depends on the key', function () {
    $first = new MagicLinkTokenHasher('key-one');
    $second = new MagicLinkTokenHasher('key-two');

    expect($first->hash('123456'))
        ->toBe($first->hash('123456'))
        ->not->toBe($second->hash('123456'));
});

test('matches compares the digest without early exit', function () {
    $hasher = new MagicLinkTokenHasher('test-app-key');

    expect($hasher->matches('123456', $hasher->hash('123456')))->toBeTrue()
        ->and($hasher->matches('654321', $hasher->hash('123456')))->toBeFalse();
});
