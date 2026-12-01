<?php

declare(strict_types=1);

namespace App\Application\Sync\DTOs;

use DateTimeImmutable;

final readonly class PushSyncResultDTO
{
    /**
     * @param  list<PushItemResultDTO>  $results
     */
    public function __construct(
        public array $results,
        public DateTimeImmutable $serverTime,
    ) {}
}
