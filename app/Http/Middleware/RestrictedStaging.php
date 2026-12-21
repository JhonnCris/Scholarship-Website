<?php

namespace App\Http\Middleware;

use App\Identity\BetaInvitation;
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
        $secret = (string) $request->getPassword();
        $owner = $request->getUser() === 'tester' && strlen($secret) >= 32 && hash_equals($digest, hash('sha256', $secret));
        $guest = $owner ? null : BetaInvitation::resolve((string) $request->getUser(), $secret);
        if (! $owner && ! $guest) {
            return response('Restricted staging.', 401, $headers + ['WWW-Authenticate' => 'Basic realm="IskoLink private beta"']);
        }
        if ($request->is('register')) {
            return response('Registration is closed during this beta.', 404, $headers);
        }
        if ($guest) {
            $uri = $request->route()?->uri();
            $allowed = match ($request->method()) {
                'GET', 'HEAD' => ['/', 'search', 'scholarships/{slug}', 'login', 'saved', 'terms', 'privacy-notice'],
                'POST' => ['login', 'logout', 'save/{slug}', 'saved/{id}/remove', 'leave/{slug}/{purpose}/{id}'],
                default => [],
            };
            if (! in_array($uri, $allowed, true) || $request->has('matches') || $request->allFiles()
                || ($request->isMethod('POST') && $uri === 'login' && $request->input('email') !== $guest)) {
                return response('Unavailable during invitation testing.', 403, $headers);
            }
            if ($request->isMethod('POST')) {
                $fields = match ($uri) {
                    'login' => ['email', 'password', 'scholarship'],
                    'saved/{id}/remove' => ['confirm'],
                    'leave/{slug}/{purpose}/{id}' => ['confirm', 'version', 'host'],
                    default => [],
                };
                if (array_diff($request->keys(), [...$fields, '_token'])) {
                    return response('Unexpected test fields.', 422, $headers);
                }
            }
            $request->attributes->set('betaGuest', $guest);
        }
        $response = $next($request);
        $response->headers->add($headers);

        return $response;
    }
}
