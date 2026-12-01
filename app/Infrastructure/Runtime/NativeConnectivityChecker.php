<?php

declare(strict_types=1);

namespace App\Infrastructure\Runtime;

use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use Native\Mobile\Network;

final class NativeConnectivityChecker implements ConnectivityCheckerInterface
{
    public function isOnline(): bool
    {
        $isNative = filter_var(getenv('NATIVEPHP_RUNNING'), FILTER_VALIDATE_BOOL)
            || (bool) config('nativephp.running', false);

        if (! $isNative) {
            return true;
        }

        $status = (new Network)->status();

        if ($status === null) {
            return false;
        }

        return (bool) ($status->connected ?? false);
    }
}
