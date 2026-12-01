<?php

declare(strict_types=1);

namespace App\Application\Sync\DTOs;

final readonly class PullSyncRequestDTO
{
    public function __construct(
        public int|string $userId,
        public string $entityType,
        public int $sinceVersion = 0,
        public int $limit = 100,
    ) {}
}
