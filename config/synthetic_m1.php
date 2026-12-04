<?php

return [
    'enabled' => env('STUDENTITY_SYNTHETIC_M1', false),
    'uri' => 'mongodb://127.0.0.1:27017/?replicaSet=rs0',
    'database' => 'studentity_synthetic_m1_security',
    'sessions' => 'studentity_synthetic_m1_sessions',
    'authority' => 'studentity_synthetic_m1_authority',
];
