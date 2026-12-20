<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Only the framework health probe is public. Static assets carry no user data.
if (($_SERVER['REQUEST_URI'] ?? '') !== '/up') {
    $access = getenv('QA_ACCESS');
    if (getenv('APP_ENV') !== 'staging' || ! is_string($access) || strlen($access) < 32) {
        http_response_code(503);
        exit('QA is locked.');
    }
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (! hash_equals('Basic '.base64_encode('qa:'.$access), $header)) {
        header('WWW-Authenticate: Basic realm="IskoLink QA - synthetic data only"');
        header('Cache-Control: no-store');
        http_response_code(401);
        exit('Reviewer access required.');
    }
    unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION'], $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']);
    if (!hash_equals((string) getenv('RENDER_EXTERNAL_HOSTNAME'), $_SERVER['HTTP_HOST'] ?? '')) {
        http_response_code(400);
        exit;
    }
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
