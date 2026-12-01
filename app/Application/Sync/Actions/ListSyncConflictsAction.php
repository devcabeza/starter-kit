<?php

declare(strict_types=1);

namespace App\Application\Sync\Actions;

use App\Domain\Sync\Models\SyncConflict;
use App\Ports\Out\Sync\SyncConflictLogRepositoryInterface;

final readonly class ListSyncConflictsAction
{
    public function __construct(
        private SyncConflictLogRepositoryInterface $conflictLogs,
    ) {}

    /**
     * @return list<SyncConflict>
     */
    public function execute(int|string $userId, int $limit = 50): array
    {
        return $this->conflictLogs->listForUser($userId, max(1, min($limit, 200)));
    }
}
