<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

$expected = getenv('ISKO_PRIVATE_CHECK');
if (!is_string($expected) || strlen($expected) < 48 || !hash_equals($expected, $_SERVER['HTTP_X_ISKO_CHECK'] ?? '')) {
    http_response_code(404);
    exit;
}
define('LARAVEL_START', microtime(true));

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
