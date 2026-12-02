<?php

declare(strict_types=1);

namespace App\Application\Sync\DTOs;

final readonly class PushSyncRequestDTO
{
    /**
     * @param  list<PushChangeDTO>  $changes
     */
    public function __construct(
        public int|string $userId,
        public string $deviceId,
        public array $changes,
    ) {}
}
