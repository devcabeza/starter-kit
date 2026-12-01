<?php

declare(strict_types=1);

use App\Application\Health\Actions\CheckSystemHealthAction;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\SyncController;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 Routes
|--------------------------------------------------------------------------
|
| Root file for API v1. All endpoints are versioned and rate-limited.
|
*/

Route::middleware(['throttle:api'])->group(function (): void {
    // Health check (public)
    Route::get('/health', function (CheckSystemHealthAction $healthAction) {
        $report = $healthAction->execute();
        $statusCode = $report['status'] === 'ok' ? 200 : 503;

        return ApiResponse::success(
            data: $report,
            message: $report['status'] === 'ok' ? 'System healthy' : 'System degraded',
            statusCode: $statusCode,
            meta: ['version' => 'v1'],
        );
    })->name('api.v1.health');

    Route::prefix('auth')->name('api.v1.auth.')->group(function (): void {
        Route::post('/magic-link', [AuthController::class, 'requestMagicLink'])->name('magic-link');
        Route::post('/verify', [AuthController::class, 'verifyMagicLink'])->name('verify');
    });

    // Authenticated routes via Sanctum
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/user', function (Request $request) {
            return ApiResponse::success(
                data: $request->user(),
                message: 'Perfil de usuario obtenido con éxito.',
            );
        })->name('api.v1.user');

        Route::prefix('sync')->name('api.v1.sync.')->group(function (): void {
            Route::post('/push', [SyncController::class, 'push'])->name('push');
            Route::get('/pull', [SyncController::class, 'pull'])->name('pull');
            Route::get('/conflicts', [SyncController::class, 'conflicts'])->name('conflicts');
        });
    });
});
