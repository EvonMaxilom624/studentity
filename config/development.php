<?php

return [
    'enabled' => (bool) env('STUDENTITY_DEVELOPMENT', false),
    'database' => env('DEVELOPMENT_DATABASE', 'studentity_development'),
    'uri' => env('MONGODB_URI', 'mongodb://127.0.0.1:27017/?replicaSet=rs0'),
    'throttle_namespace' => 'development',
    'bootstrap_email' => env('DEVELOPMENT_BOOTSTRAP_EMAIL'),
    'bootstrap_password_hash' => env('DEVELOPMENT_BOOTSTRAP_PASSWORD_HASH'),
];
