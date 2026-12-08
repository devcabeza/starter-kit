<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sync;

use App\Application\Sync\Actions\RunDeviceSyncAction;
use App\Application\Sync\DTOs\DeviceSyncRequestDTO;
use App\Http\Controllers\Controller;
use App\Ports\Out\Auth\RemoteAuthTokenStoreInterface;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use App\Ports\Out\Runtime\RuntimeEnvironmentInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

final class AutoSyncController extends Controller
{
    public function __invoke(
        Request $request,
        RuntimeEnvironmentInterface $runtime,
        ConnectivityCheckerInterface $connectivity,
        RemoteAuthTokenStoreInterface $tokenStore,
        RunDeviceSyncAction $syncAction,
    ): Response {
        if (! $runtime->isNative() || ! $connectivity->isOnline()) {
            return response()->noContent();
        }

        $user = $request->user();
        $token = $tokenStore->getToken();

        if ($user === null || $token === null) {
            return response()->noContent();
        }

        $deviceId = $request->session()->get('device_id');
        $resolvedDeviceId = is_string($deviceId) && $deviceId !== '' ? $deviceId : 'nativephp-device';

        try {
            $syncAction->execute(new DeviceSyncRequestDTO(
                userId: $user->getAuthIdentifier(),
                deviceId: $resolvedDeviceId,
                bearerToken: $token,
            ));
        } catch (Throwable $e) {
            Log::warning('Automatic background sync failed.', [
                'user_id' => $user->getAuthIdentifier(),
                'error' => $e->getMessage(),
            ]);
        }

        return response()->noContent();
    }
}
