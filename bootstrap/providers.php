<?php

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\TelescopeServiceProvider;
use Laravel\Horizon\HorizonApplicationServiceProvider;
use Laravel\Telescope\TelescopeApplicationServiceProvider;

$isNativeMobile = (bool) env('NATIVEPHP_RUNNING', false);

return [
    AppServiceProvider::class,
    ...class_exists(HorizonApplicationServiceProvider::class)
        ? [HorizonServiceProvider::class]
        : [],
    // Telescope is a debugging tool, and the mobile PHP runtime is compiled
    // without gethostname(), which Telescope calls for every recorded entry.
    // Registering it on device crashes the app on the first dispatched event.
    ...! $isNativeMobile && class_exists(TelescopeApplicationServiceProvider::class)
        ? [TelescopeServiceProvider::class]
        : [],
];
