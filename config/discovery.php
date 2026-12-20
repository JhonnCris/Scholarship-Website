<?php

return [
    'directory_only' => env('APP_ENV') === 'staging' || env('OFFICIAL_DIRECTORY_ONLY', false),
    'safety_contact' => env('PUBLIC_SAFETY_EMAIL'),
    'monitor_urls' => array_values(array_filter(array_map('trim', explode('|', env('APPROVED_MONITOR_URLS', ''))))),
    'mode' => env('DISCOVERY_MODE', 'observe'),
    'automatic_publication' => false,
    'collection_enabled' => env('COLLECTION_ENABLED', false),
];
