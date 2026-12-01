<?php

declare(strict_types=1);

namespace App\Application\Auth\Support;

/**
 * Hashes magic link tokens with a keyed digest.
 *
 * A bare sha256 over a 6-digit code is reversible offline in milliseconds,
 * so the digest must depend on a server-side secret that never leaves the app.
 */
final class MagicLinkTokenHasher
{
    public function __construct(private readonly string $key) {}

    public function hash(string $token): string
    {
        return hash_hmac('sha256', trim($token), $this->key);
    }

    public function matches(string $token, string $hash): bool
    {
        return hash_equals($hash, $this->hash($token));
    }

    /**
     * Legacy digest used before the keyed-hash migration.
     *
     * @deprecated Only to accept tokens minted before the HMAC rollout.
     *             Remove once no pre-deploy token can still be valid.
     */
    public function legacyHash(string $token): string
    {
        return hash('sha256', trim($token));
    }
}
