<?php

return [
    'auth' => [
        'access_minutes' => (int) env('FUAT_JWT_ACCESS_TOKEN_LIFETIME_MINUTES', 15),
        'refresh_days' => (int) env('FUAT_JWT_REFRESH_TOKEN_LIFETIME_DAYS', 14),
    ],
];
