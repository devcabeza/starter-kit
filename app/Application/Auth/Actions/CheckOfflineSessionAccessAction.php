<?php

declare(strict_types=1);

namespace App\Application\Auth\Actions;

use App\Application\Auth\DTOs\OfflineSessionAccessDTO;
use App\Domain\Auth\Models\OfflineAuthSession;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use DateTimeImmutable;

final readonly class CheckOfflineSessionAccessAction
{
    public function __construct(
        private ConnectivityCheckerInterface $connectivity,
    ) {}

    public function execute(OfflineAuthSession $session, ?DateTimeImmutable $now = null): OfflineSessionAccessDTO
    {
        $currentTime = $now ?? new DateTimeImmutable('now');
        $isOnline = $this->connectivity->isOnline();

        return new OfflineSessionAccessDTO(
            allowed: $session->allowsAccess($isOnline, $currentTime),
            offlineMode: ! $isOnline,
            reauthRequiredWhenOnline: $session->requiresReauthenticationWhenOnline($currentTime),
        );
    }
}
