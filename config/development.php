<?php

return [
    'enabled' => (bool) env('STUDENTITY_DEVELOPMENT', false),
    'database' => env('DEVELOPMENT_DATABASE', 'studentity_development'),
    'uri' => env('MONGODB_URI', 'mongodb://127.0.0.1:27017/?replicaSet=rs0'),
    'local_profiles_enabled' => (bool) env('DEVELOPMENT_LOCAL_PROFILES', false),
    'throttle_namespace' => 'development',
    'mail_external_enabled' => (bool) env('DEVELOPMENT_MAIL_EXTERNAL_ENABLED', false),
    'bootstrap_email' => env('DEVELOPMENT_BOOTSTRAP_EMAIL'),
    'bootstrap_password_hash' => env('DEVELOPMENT_BOOTSTRAP_PASSWORD_HASH'),
];
