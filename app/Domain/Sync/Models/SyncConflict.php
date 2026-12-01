<?php

declare(strict_types=1);

namespace App\Domain\Sync\Models;

use App\Domain\Sync\Enums\SyncConflictPolicy;
use DateTimeImmutable;

final readonly class SyncConflict
{
    /**
     * @param  array<string, mixed>  $winningPayload
     * @param  array<string, mixed>  $losingPayload
     */
    public function __construct(
        public string $id,
        public string $entityType,
        public string $entityId,
        public int|string $userId,
        public string $deviceId,
        public SyncConflictPolicy $policy,
        public int $baseVersion,
        public int $serverVersion,
        public array $winningPayload,
        public array $losingPayload,
        public DateTimeImmutable $resolvedAt,
    ) {}
}
