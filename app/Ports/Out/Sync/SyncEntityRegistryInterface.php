<?php

declare(strict_types=1);

namespace App\Ports\Out\Sync;

use App\Domain\Sync\Exceptions\UnknownSyncEntityException;
use App\Domain\Sync\Models\SyncEntityDefinition;

interface SyncEntityRegistryInterface
{
    public function register(SyncEntityDefinition $definition): void;

    /**
     * @throws UnknownSyncEntityException
     */
    public function get(string $entityType): SyncEntityDefinition;

    /**
     * @return array<string, SyncEntityDefinition>
     */
    public function all(): array;
}
