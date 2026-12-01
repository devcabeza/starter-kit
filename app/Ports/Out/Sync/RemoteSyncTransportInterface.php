<?php

declare(strict_types=1);

namespace App\Ports\Out\Sync;

use App\Application\Sync\DTOs\PullSyncResultDTO;
use App\Application\Sync\DTOs\PushChangeDTO;
use App\Application\Sync\DTOs\PushSyncResultDTO;

interface RemoteSyncTransportInterface
{
    /**
     * @param  list<PushChangeDTO>  $changes
     */
    public function push(string $deviceId, array $changes, string $bearerToken): PushSyncResultDTO;

    public function pull(string $entityType, int $sinceVersion, int $limit, string $bearerToken): PullSyncResultDTO;
}
