<?php

use App\Providers\AppServiceProvider;
use App\Providers\DevelopmentServiceProvider;
use App\Providers\SyntheticDemoServiceProvider;
use App\Providers\SyntheticM1ServiceProvider;

return [
    AppServiceProvider::class,
    DevelopmentServiceProvider::class,
    SyntheticM1ServiceProvider::class,
    SyntheticDemoServiceProvider::class,
];
