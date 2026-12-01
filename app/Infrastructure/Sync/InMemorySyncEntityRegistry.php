<?php

declare(strict_types=1);

namespace App\Infrastructure\Sync;

use App\Domain\Sync\Exceptions\UnknownSyncEntityException;
use App\Domain\Sync\Models\SyncEntityDefinition;
use App\Ports\Out\Sync\SyncEntityRegistryInterface;

final class InMemorySyncEntityRegistry implements SyncEntityRegistryInterface
{
    /** @var array<string, SyncEntityDefinition> */
    private array $definitions = [];

    public function register(SyncEntityDefinition $definition): void
    {
        $this->definitions[$definition->entityType] = $definition;
    }

    public function get(string $entityType): SyncEntityDefinition
    {
        if (! isset($this->definitions[$entityType])) {
            throw UnknownSyncEntityException::forType($entityType);
        }

        return $this->definitions[$entityType];
    }

    public function all(): array
    {
        return $this->definitions;
    }
}
