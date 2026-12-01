<?php

declare(strict_types=1);

namespace App\Application\Sync\DTOs;

use App\Domain\Sync\Enums\SyncOperation;

final readonly class PushChangeDTO
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $entityType,
        public string $entityId,
        public SyncOperation $operation,
        public int $baseVersion,
        public array $payload,
    ) {}
}
