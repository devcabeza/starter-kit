<?php

declare(strict_types=1);

namespace App\Application\Auth\Actions;

use App\Application\Auth\DTOs\SendMagicLinkDTO;
use App\Application\Auth\Support\MagicLinkTokenHasher;
use App\Domain\Auth\Exceptions\NetworkRequiredForAuthException;
use App\Ports\Out\Auth\RemoteAuthClientInterface;
use App\Ports\Out\Messaging\MagicLinkNotifierInterface;
use App\Ports\Out\Persistence\MagicLinkTokenRepositoryInterface;
use App\Ports\Out\Persistence\UserRepositoryInterface;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use App\Ports\Out\Runtime\RuntimeEnvironmentInterface;
use DateTimeImmutable;

final class SendMagicLinkAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly MagicLinkTokenRepositoryInterface $tokenRepository,
        private readonly MagicLinkNotifierInterface $notifier,
        private readonly MagicLinkTokenHasher $hasher,
        private readonly ConnectivityCheckerInterface $connectivity,
        private readonly RuntimeEnvironmentInterface $runtime,
        private readonly RemoteAuthClientInterface $remoteAuth,
    ) {}

    public function execute(SendMagicLinkDTO $dto): void
    {
        if (! $this->connectivity->isOnline()) {
            throw NetworkRequiredForAuthException::offlineLoginUnavailable();
        }

        $normalizedEmail = strtolower(trim($dto->email));

        if ($this->runtime->isNative()) {
            $this->remoteAuth->requestMagicLink($normalizedEmail);

            return;
        }

        $user = $this->userRepository->findByEmail($normalizedEmail);

        if ($user === null) {
            $defaultName = $this->deriveNameFromEmail($normalizedEmail);
            $user = $this->userRepository->create($normalizedEmail, $defaultName);
        }

        // Invalidate any existing active tokens for this email
        $this->tokenRepository->invalidateTokensForEmail($normalizedEmail);

        // Generate a 6-digit numeric token
        $rawToken = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $tokenHash = $this->hasher->hash($rawToken);
        $expiresAt = (new DateTimeImmutable)->modify('+15 minutes');

        // Persist token
        $this->tokenRepository->createToken(
            userId: $user->id,
            email: $normalizedEmail,
            tokenHash: $tokenHash,
            expiresAt: $expiresAt,
            ip: $dto->ipAddress,
            userAgent: $dto->userAgent,
        );

        // Notify user via queued email
        $this->notifier->send(
            email: $normalizedEmail,
            rawToken: $rawToken,
            expiresAt: $expiresAt,
        );
    }

    private function deriveNameFromEmail(string $email): string
    {
        $parts = explode('@', $email);
        $localPart = $parts[0];
        $cleaned = preg_replace('/[^a-zA-Z0-9]/', ' ', $localPart) ?: 'Usuario';

        return ucwords(trim($cleaned));
    }
}
