<?php

declare(strict_types=1);

namespace App\Ports\Out\Runtime;

interface RuntimeEnvironmentInterface
{
    public function isNative(): bool;
}
