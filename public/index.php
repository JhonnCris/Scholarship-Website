<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

if (getenv('APP_ENV') !== 'staging') {
    http_response_code(503);
    exit;
}

// Render probes /up using an internal hostname.
if (($_SERVER['REQUEST_URI'] ?? '') !== '/up'
    && ! hash_equals((string) getenv('RENDER_EXTERNAL_HOSTNAME'), $_SERVER['HTTP_HOST'] ?? '')) {
    http_response_code(400);
    exit;
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
