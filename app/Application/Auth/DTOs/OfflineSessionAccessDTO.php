<?php

declare(strict_types=1);

namespace App\Application\Auth\DTOs;

final readonly class OfflineSessionAccessDTO
{
    public function __construct(
        public bool $allowed,
        public bool $offlineMode,
        public bool $reauthRequiredWhenOnline,
    ) {}
}
