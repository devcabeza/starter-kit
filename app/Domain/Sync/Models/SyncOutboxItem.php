<?php

declare(strict_types=1);

namespace App\Domain\Sync\Models;

use App\Domain\Sync\Enums\SyncOperation;
use DateTimeImmutable;

final readonly class SyncOutboxItem
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $id,
        public int|string $userId,
        public string $entityType,
        public string $entityId,
        public SyncOperation $operation,
        public int $baseVersion,
        public array $payload,
        public int $attempts = 0,
        public ?string $lastError = null,
        public ?DateTimeImmutable $createdAt = null,
    ) {}
}
