<?php

use App\Providers\AppServiceProvider;
use App\Providers\SyntheticDemoServiceProvider;
use App\Providers\SyntheticM1ServiceProvider;

return [
    AppServiceProvider::class,
    SyntheticM1ServiceProvider::class,
    SyntheticDemoServiceProvider::class,
];
