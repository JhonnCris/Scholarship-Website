<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RestrictedStaging
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('staging')) {
            return $next($request);
        }

        $headers = ['X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Cache-Control' => 'private, no-store'];
        $digest = (string) config('staging.access_digest');
        if (! $request->isSecure() || $request->getSchemeAndHttpHost() !== rtrim((string) config('app.url'), '/')
            || ! preg_match('/^[a-f0-9]{64}$/D', $digest)
            || ! config('discovery.official') || config('app.debug') || config('app.erasure_enabled')
            || config('discovery.collection_enabled') || config('discovery.automatic_publication')
            || ! config('session.secure') || ! config('session.encrypt') || ! config('session.http_only')
            || config('session.domain') || ! in_array(config('session.same_site'), ['lax', 'strict'], true)
            || config('mail.alerts_enabled') || config('mail.default') !== 'array') {
            return response('Staging unavailable.', 503, $headers);
        }
        if ($request->getUser() !== 'tester' || strlen((string) $request->getPassword()) < 32
            || ! hash_equals($digest, hash('sha256', (string) $request->getPassword()))) {
            return response('Restricted staging.', 401, $headers + ['WWW-Authenticate' => 'Basic realm="IskoLink private beta"']);
        }
        $response = $next($request);
        $response->headers->add($headers);

        return $response;
    }
}
