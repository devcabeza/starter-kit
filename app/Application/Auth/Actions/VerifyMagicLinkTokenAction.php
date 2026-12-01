<?php

declare(strict_types=1);

namespace App\Application\Auth\Actions;

use App\Application\Auth\DTOs\VerifyMagicLinkDTO;
use App\Application\Auth\Support\MagicLinkTokenHasher;
use App\Domain\Auth\Exceptions\InvalidMagicLinkTokenException;
use App\Domain\Auth\Exceptions\MagicLinkTokenAlreadyUsedException;
use App\Domain\Auth\Exceptions\MagicLinkTokenExpiredException;
use App\Domain\User\Models\User;
use App\Ports\Out\Persistence\MagicLinkTokenRepositoryInterface;
use App\Ports\Out\Persistence\UserRepositoryInterface;

final class VerifyMagicLinkTokenAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly MagicLinkTokenRepositoryInterface $tokenRepository,
        private readonly MagicLinkTokenHasher $hasher,
    ) {}

    /**
     * @throws InvalidMagicLinkTokenException
     * @throws MagicLinkTokenExpiredException
     * @throws MagicLinkTokenAlreadyUsedException
     */
    public function execute(VerifyMagicLinkDTO $dto): User
    {
        $normalizedEmail = strtolower(trim($dto->email));
        $normalizedToken = trim($dto->token);

        if ($normalizedToken === '' || $normalizedEmail === '') {
            throw new InvalidMagicLinkTokenException;
        }

        $tokenHash = $this->hasher->hash($normalizedToken);

        $token = $this->tokenRepository->findValidToken($normalizedEmail, $tokenHash);

        if ($token === null) {
            // Transitional dual-read: tokens minted before the keyed-hash
            // rollout are stored as a bare sha256 digest. They expire within
            // the token TTL, so this branch can be removed after one rollout.
            $token = $this->tokenRepository->findValidToken(
                $normalizedEmail,
                $this->hasher->legacyHash($normalizedToken),
            );
        }

        if ($token === null) {
            throw new InvalidMagicLinkTokenException;
        }

        if ($token->isExpired()) {
            throw new MagicLinkTokenExpiredException;
        }

        if ($token->isUsed()) {
            throw new MagicLinkTokenAlreadyUsedException;
        }

        // Consume the token atomically: only the request that flips used_at
        // from null may authenticate, so concurrent replays cannot both win.
        if (! $this->tokenRepository->consumeToken($token->id)) {
            throw new MagicLinkTokenAlreadyUsedException;
        }

        // Mark email as verified
        $this->userRepository->markEmailAsVerified($token->userId);

        $user = $this->userRepository->findById($token->userId);

        if ($user === null) {
            throw new InvalidMagicLinkTokenException('No se encontró el usuario asociado a este código.');
        }

        return $user;
    }
}
