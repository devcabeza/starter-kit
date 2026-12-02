<?php

declare(strict_types=1);

namespace App\Application\Sync\DTOs;

final readonly class DeviceSyncResultDTO
{
    public function __construct(
        public bool $skippedOffline,
        public int $pushedCount,
        public int $pulledCount,
        public int $conflictsCount,
    ) {}
}
