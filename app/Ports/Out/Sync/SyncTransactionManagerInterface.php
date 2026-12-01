<?php

declare(strict_types=1);

namespace App\Ports\Out\Sync;

interface SyncTransactionManagerInterface
{
    /**
     * Execute the given callback inside a database transaction.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(callable $callback): mixed;
}
