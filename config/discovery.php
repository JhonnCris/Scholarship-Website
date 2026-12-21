<?php

return [
    'directory_only' => env('OFFICIAL_DIRECTORY_ONLY', false),
    'official' => ! in_array(env('APP_ENV'), ['local', 'testing'], true) || env('OFFICIAL_CATALOG', false),
    'safety_contact' => env('PUBLIC_SAFETY_EMAIL'),
    'monitor_urls' => array_values(array_filter(array_map('trim', explode('|', env('APPROVED_MONITOR_URLS', ''))))),
    'mode' => env('DISCOVERY_MODE', 'observe'),
    'automatic_publication' => false,
    'collection_enabled' => env('COLLECTION_ENABLED', false),
];
