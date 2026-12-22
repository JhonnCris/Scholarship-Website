<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

final class CountVisits
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $response->isOk() || ! $request->isMethod('GET')
            || ! $request->routeIs('home', 'search', 'details', 'providers', 'help', 'terms', 'privacy.notice')
            || $request->session()->has('staff_id') || $request->ajax() || $request->prefetch()
            || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            || preg_match('/bot|crawler|spider|preview|uptimerobot/i', (string) $request->userAgent())) {
            return $response;
        }

        $day = now('Asia/Manila')->toDateString();
        try {
            $this->count("traffic:$day:views");
            if ($request->session()->get('visit_day') !== $day) {
                $this->count("traffic:$day:visits");
                $request->session()->put('visit_day', $day);
            }
        } catch (\Throwable $error) {
            // Optional traffic reporting must never prevent access to scholarships.
            report($error);
        }

        return $response;
    }

    private function count(string $key): void
    {
        if (! Cache::add($key, 1, now()->addDays(8))) {
            Cache::increment($key);
        }
    }
}
