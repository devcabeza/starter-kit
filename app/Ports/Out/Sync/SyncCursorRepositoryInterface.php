<?php

declare(strict_types=1);

namespace App\Ports\Out\Sync;

interface SyncCursorRepositoryInterface
{
    public function getCursor(int|string $userId, string $entityType): int;

    public function advanceCursor(int|string $userId, string $entityType, int $version): void;
}
