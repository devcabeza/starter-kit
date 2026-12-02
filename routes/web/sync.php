<?php

use App\Http\Controllers\Sync\AutoSyncController;
use Illuminate\Support\Facades\Route;

Route::post('/sync/auto', AutoSyncController::class)
    ->middleware('auth')
    ->name('sync.auto');
