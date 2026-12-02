<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Concerns;

final class SyncableState
{
    public static bool $syncingDisabled = false;

    public static bool $forceOutbox = false;
}
