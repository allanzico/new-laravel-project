<?php

return [
    'release_id' => env('STARTER_RELEASE_ID', 'local'),
    'retention_days' => (int) env('AUDIT_RETENTION_DAYS', 180),
    'limits' => ['api' => 60, 'upload' => 10, 'invite' => 5, 'token' => 5, 'enroll' => 5],
    'invite_hours' => 48,
    'token_days' => 30,
    'r2' => [
        'driver' => 's3', 'region' => 'auto', 'endpoint' => env('R2_ENDPOINT'),
        'key' => env('R2_ACCESS_KEY_ID'), 'secret' => env('R2_SECRET_ACCESS_KEY'),
        'bucket' => env('R2_BUCKET'), 'throw' => true,
    ],
];
