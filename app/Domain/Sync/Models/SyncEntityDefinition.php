<?php

declare(strict_types=1);

namespace App\Domain\Sync\Models;

use App\Domain\Sync\Enums\SyncCategory;
use App\Domain\Sync\Enums\SyncConflictPolicy;

final readonly class SyncEntityDefinition
{
    public function __construct(
        public string $entityType,
        public SyncCategory $category = SyncCategory::Syncable,
        public SyncConflictPolicy $conflictPolicy = SyncConflictPolicy::Lww,
        public ?string $modelClass = null,
    ) {}
}
