<?php

declare(strict_types=1);

namespace App\Application\Sync\DTOs;

use App\Domain\Sync\Enums\SyncPushStatus;

final readonly class PushItemResultDTO
{
    public function __construct(
        public string $entityType,
        public string $entityId,
        public SyncPushStatus $status,
        public int $version,
        public ?string $conflictId = null,
    ) {}
}
