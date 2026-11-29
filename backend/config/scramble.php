<?php

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;

return [
    'api_path' => '',
    'api_domain' => null,
    'export_path' => 'api.json',
    'info' => [
        'version' => '1.0.0',
        'description' => 'Apartment management API. Panel operations use Laravel Sanctum Bearer tokens. Login and token refresh are public. Monetary fields are JSON numbers; dates use YYYY-MM-DD and timestamps use UTC ISO 8601. Null response fields are omitted.',
    ],
    'ui' => ['title' => 'FuatAmca API'],
    'servers' => ['Local' => 'http://localhost:8000'],
    'middleware' => ['web', RestrictedDocsAccess::class],
    'security_strategy' => null,
];
