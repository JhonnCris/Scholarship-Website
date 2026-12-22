<?php

$private = [];
if (in_array(env('APP_ENV'), ['local', 'testing'], true) && is_file(base_path('.env.policy.json'))) {
    $private = json_decode(file_get_contents(base_path('.env.policy.json')), true, flags: JSON_THROW_ON_ERROR);
}

return [
    'cache_index' => env('APP_ENV') === 'production',
    'operator' => env('PRIVACY_OPERATOR', $private['operator'] ?? null),
    'privacy_email' => env('PRIVACY_EMAIL', $private['email'] ?? null),
    'directory_only' => env('OFFICIAL_DIRECTORY_ONLY', false),
    'catalog_approved' => env('ISKOLINK_CATALOG_APPROVED', false) === true,
    'official' => ! in_array(env('APP_ENV'), ['local', 'testing'], true) || env('OFFICIAL_CATALOG', false),
    'safety_contact' => env('PUBLIC_SAFETY_EMAIL'),
    'monitor_urls' => array_values(array_filter(array_map('trim', explode('|', env('APPROVED_MONITOR_URLS', ''))))),
    'mode' => env('DISCOVERY_MODE', 'observe'),
    'automatic_publication' => false,
    'collection_enabled' => env('COLLECTION_ENABLED', false),
];
