<?php

declare(strict_types=1);

namespace App\Domain\Sync\Exceptions;

use App\Domain\Sync\Enums\SyncCategory;
use DomainException;

final class NonSyncableEntityException extends DomainException
{
    public static function forCategory(string $entityType, SyncCategory $category): self
    {
        return new self("Entity [{$entityType}] has category [{$category->value}] and cannot be synchronized.");
    }
}
