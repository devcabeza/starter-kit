<?php

declare(strict_types=1);

namespace App\Ports\Out\Sync;

use App\Domain\Sync\Models\SyncConflict;

interface SyncConflictLogRepositoryInterface
{
    public function record(SyncConflict $conflict): void;

    /**
     * @return list<SyncConflict>
     */
    public function listForUser(int|string $userId, int $limit = 50): array;
}
