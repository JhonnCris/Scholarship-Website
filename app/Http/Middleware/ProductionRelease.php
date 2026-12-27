<?php

namespace App\Http\Middleware;

use App\Identity\MailjetTransport;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ProductionRelease
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('production')) {
            return $next($request);
        }

        if (! MailjetTransport::configured() || config('app.debug') || ! $request->isSecure()
            || $request->getSchemeAndHttpHost() !== config('app.url')
            || ! filled(config('app.hosting_notice')) || ! filled(config('discovery.operator'))
            || ! filter_var(config('discovery.privacy_email'), FILTER_VALIDATE_EMAIL)
            || ! filter_var(config('discovery.safety_contact'), FILTER_VALIDATE_EMAIL)
            || config('database.default') !== 'pgsql' || config('database.connections.pgsql.url')
            || config('database.connections.pgsql.sslmode') !== 'verify-full'
            || ! is_readable((string) config('database.connections.pgsql.sslrootcert'))
            || config('session.driver') !== 'database' || ! config('session.secure')
            || ! config('session.encrypt') || ! config('session.http_only') || config('session.domain')
            || ! in_array(config('session.same_site'), ['lax', 'strict'], true)
            || config('cache.default') !== 'database' || ! config('discovery.official')
            || config('discovery.automatic_publication')) {
            return response('IskoLink is temporarily unavailable.', 503, ['Cache-Control' => 'no-store']);
        }

        $response = $next($request);
        $response->headers->set('Referrer-Policy', 'no-referrer');
        if (! $request->routeIs('home', 'search', 'details', 'sitemap') || $request->query->count() || ! $response->isOk()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }

        return $response;
    }
}
