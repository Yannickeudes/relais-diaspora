<?php

use App\Providers\AppServiceProvider;
use Laravel\Reverb\ReverbServiceProvider;
use Laravel\Sanctum\SanctumServiceProvider;

return [
    AppServiceProvider::class,
    SanctumServiceProvider::class,
    ReverbServiceProvider::class,
];
