<?php

declare(strict_types=1);

namespace App\Infrastructure\Runtime;

use App\Ports\Out\Runtime\RuntimeEnvironmentInterface;

final class NativeRuntimeEnvironment implements RuntimeEnvironmentInterface
{
    public function isNative(): bool
    {
        return filter_var(getenv('NATIVEPHP_RUNNING'), FILTER_VALIDATE_BOOL)
            || (bool) config('nativephp.running', false);
    }
}
