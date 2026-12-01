<?php

declare(strict_types=1);

namespace App\Application\Sync\DTOs;

final readonly class DeviceSyncRequestDTO
{
    public function __construct(
        public int|string $userId,
        public string $deviceId,
        public string $bearerToken,
        public int $batchLimit = 100,
    ) {}
}
