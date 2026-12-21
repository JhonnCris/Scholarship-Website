<?php

use App\Http\Middleware\RestrictedStaging;
use App\Http\Middleware\SessionVersion;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [RestrictedStaging::class], append: [SessionVersion::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['invitation', 'password', 'current_password', 'password_confirmation', 'factor', 'token', 'academic_program', 'education_level_id', 'region_id', 'receiving_scholarship', 'year_level', 'other_program', 'study_consent']);
        $exceptions->report(function (Throwable $exception) {
            if (app()->environment('staging', 'production')) {
                // Query bindings, signed URLs and transport details do not belong in host logs.
                Log::error('Application failure', ['type' => $exception::class]);

                return false;
            }
        });
    })->create();
