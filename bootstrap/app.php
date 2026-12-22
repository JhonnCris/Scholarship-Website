<?php

use App\Http\Middleware\RestrictedStaging;
use App\Http\Middleware\SessionVersion;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [\App\Http\Middleware\ProductionRelease::class, RestrictedStaging::class], append: [SessionVersion::class, \App\Http\Middleware\CountVisits::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['invitation', 'password', 'current_password', 'password_confirmation', 'factor', 'token', 'academic_program', 'education_level_id', 'region_id', 'receiving_scholarship', 'year_level', 'other_program', 'study_consent']);
        // Opening the terms in another tab changes the session's previous URL.
        $exceptions->render(function (ValidationException $error, Request $request) {
            if ($request->attributes->has('betaGuest') && $request->isMethod('POST')
                && $request->is('register', 'login') && ! $request->expectsJson()) {
                return redirect()->route($request->is('register') ? 'register' : 'login')->withErrors($error->errors());
            }

            return null;
        });
        $exceptions->report(function (Throwable $exception) {
            if (app()->environment('staging', 'production')) {
                // Query bindings, signed URLs and transport details do not belong in host logs.
                $context = ['type' => $exception::class];
                if ($exception instanceof \Illuminate\Database\QueryException
                    && preg_match('/^[0-9A-Z]{5}$/D', (string) $exception->getCode())) {
                    $context['sqlstate'] = $exception->getCode();
                }
                Log::error('Application failure', $context);

                return false;
            }
        });
    })->create();
