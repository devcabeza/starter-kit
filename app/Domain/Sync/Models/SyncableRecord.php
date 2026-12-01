<?php

declare(strict_types=1);

namespace App\Domain\Sync\Models;

use DateTimeImmutable;

final readonly class SyncableRecord
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $entityType,
        public string $entityId,
        public int|string $userId,
        public int $version,
        public array $payload,
        public ?DateTimeImmutable $deletedAt = null,
        public ?string $lastModifiedByDeviceId = null,
        public ?DateTimeImmutable $updatedAt = null,
    ) {}

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }
}
