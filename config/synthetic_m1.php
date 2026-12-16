<?php

return [
    'local_accounts' => (bool) env('SYNTHETIC_M1_LOCAL_ACCOUNTS', false),
    'mfa_key' => env('SYNTHETIC_M1_MFA_KEY'),
    'authentication_key' => env('SYNTHETIC_M1_AUTHENTICATION_KEY'),
    'registration_key' => env('SYNTHETIC_M1_REGISTRATION_KEY'),
    'hosted' => env('STUDENTITY_HOSTED_M1', false),
    'enabled' => env('STUDENTITY_SYNTHETIC_M1', false),
    'uri' => env('MONGODB_URI', 'mongodb://127.0.0.1:27017/?replicaSet=rs0'),
    'database' => 'studentity_synthetic_m1_security',
    'sessions' => 'studentity_synthetic_m1_sessions',
    'authority' => 'studentity_synthetic_m1_authority',
];
