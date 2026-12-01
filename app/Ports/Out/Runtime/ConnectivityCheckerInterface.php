<?php

declare(strict_types=1);

namespace App\Ports\Out\Runtime;

interface ConnectivityCheckerInterface
{
    public function isOnline(): bool;
}
