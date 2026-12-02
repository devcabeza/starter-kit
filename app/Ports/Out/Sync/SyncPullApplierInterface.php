<?php

declare(strict_types=1);

namespace App\Ports\Out\Sync;

use App\Domain\Sync\Models\SyncableRecord;
use App\Domain\Sync\Models\SyncEntityDefinition;

interface SyncPullApplierInterface
{
    public function apply(SyncEntityDefinition $definition, SyncableRecord $record, int|string $userId): void;
}
