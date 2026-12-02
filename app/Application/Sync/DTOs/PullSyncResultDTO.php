<?php

declare(strict_types=1);

namespace App\Application\Sync\DTOs;

use App\Domain\Sync\Models\SyncableRecord;

final readonly class PullSyncResultDTO
{
    /**
     * @param  list<SyncableRecord>  $records
     */
    public function __construct(
        public string $entityType,
        public array $records,
        public int $latestVersion,
        public bool $hasMore,
    ) {}
}
