<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use App\Ports\Out\Sync\SyncTransactionManagerInterface;
use Illuminate\Support\Facades\DB;

final class SyncTransactionManager implements SyncTransactionManagerInterface
{
    public function run(callable $callback): mixed
    {
        return DB::transaction(static fn () => $callback());
    }
}
