<?php

declare(strict_types=1);

namespace App\Application\Auth\Actions;

use App\Application\Auth\DTOs\VerifyMagicLinkDTO;
use App\Application\Auth\Support\MagicLinkTokenHasher;
use App\Domain\Auth\Exceptions\InvalidMagicLinkTokenException;
use App\Domain\Auth\Exceptions\MagicLinkTokenAlreadyUsedException;
use App\Domain\Auth\Exceptions\MagicLinkTokenExpiredException;
use App\Domain\Auth\Exceptions\NetworkRequiredForAuthException;
use App\Domain\User\Models\User;
use App\Ports\Out\Auth\RemoteAuthClientInterface;
use App\Ports\Out\Auth\RemoteAuthTokenStoreInterface;
use App\Ports\Out\Persistence\MagicLinkTokenRepositoryInterface;
use App\Ports\Out\Persistence\UserRepositoryInterface;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use App\Ports\Out\Runtime\DeviceIdentityInterface;
use App\Ports\Out\Runtime\RuntimeEnvironmentInterface;

final class VerifyMagicLinkTokenAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly MagicLinkTokenRepositoryInterface $tokenRepository,
        private readonly MagicLinkTokenHasher $hasher,
        private readonly ?ConnectivityCheckerInterface $connectivity = null,
        private readonly ?RuntimeEnvironmentInterface $runtime = null,
        private readonly ?RemoteAuthClientInterface $remoteAuth = null,
        private readonly ?RemoteAuthTokenStoreInterface $tokenStore = null,
        private readonly ?DeviceIdentityInterface $deviceIdentity = null,
    ) {}

    /**
     * @throws InvalidMagicLinkTokenException
     * @throws MagicLinkTokenExpiredException
     * @throws MagicLinkTokenAlreadyUsedException
     * @throws NetworkRequiredForAuthException
     */
    public function execute(VerifyMagicLinkDTO $dto): User
    {
        $normalizedEmail = strtolower(trim($dto->email));
        $normalizedToken = trim($dto->token);

        if ($normalizedToken === '' || $normalizedEmail === '') {
            throw new InvalidMagicLinkTokenException;
        }

        if ($this->runtime?->isNative() === true) {
            return $this->verifyViaRemoteServer($normalizedEmail, $normalizedToken);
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

    private function verifyViaRemoteServer(string $email, string $token): User
    {
        if ($this->connectivity !== null && ! $this->connectivity->isOnline()) {
            throw NetworkRequiredForAuthException::offlineLoginUnavailable();
        }

        if ($this->remoteAuth === null) {
            throw new InvalidMagicLinkTokenException;
        }

        $deviceName = $this->deviceIdentity?->getDeviceId() ?? 'nativephp-mobile';
        $remote = $this->remoteAuth->verifyMagicLink($email, $token, $deviceName);

        $localUser = $this->userRepository->findByEmail($remote->email)
            ?? $this->userRepository->create($remote->email, $remote->name);

        $this->userRepository->markEmailAsVerified($localUser->id);
        $this->tokenStore?->store($remote->bearerToken, $remote->expiresAt);

        return $this->userRepository->findById($localUser->id) ?? $localUser;
    }
}
