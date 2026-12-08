<?php

declare(strict_types=1);

namespace App\Ports\Out\Runtime;

interface DeviceIdentityInterface
{
    public function getDeviceId(): string;
}
