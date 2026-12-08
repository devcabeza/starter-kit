<?php

declare(strict_types=1);

namespace App\Infrastructure\Runtime;

use App\Ports\Out\Runtime\DeviceIdentityInterface;
use Illuminate\Support\Str;
use Native\Mobile\Device;

final class NativeDeviceIdentity implements DeviceIdentityInterface
{
    private const MAX_DEVICE_ID_LENGTH = 100;

    public function getDeviceId(): string
    {
        $sessionDeviceId = session('device_id');
        if (is_string($sessionDeviceId) && trim($sessionDeviceId) !== '') {
            return $this->normalize($sessionDeviceId);
        }

        $nativeDeviceId = (new Device)->getId();
        $resolved = is_string($nativeDeviceId) && trim($nativeDeviceId) !== ''
            ? $this->normalize($nativeDeviceId)
            : (string) Str::ulid();

        session(['device_id' => $resolved]);

        return $resolved;
    }

    private function normalize(string $deviceId): string
    {
        return substr(trim($deviceId), 0, self::MAX_DEVICE_ID_LENGTH);
    }
}
