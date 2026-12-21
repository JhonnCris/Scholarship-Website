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
        $secret = (string) $request->getPassword();
        $owner = $request->getUser() === 'tester' && strlen($secret) >= 32 && hash_equals($digest, hash('sha256', $secret));
        // Keep the owner challenge scoped to the staff sign-in page.
        if (! $owner && $request->is('admin/login')) {
            return response('Staff access only.', 401, $headers + ['WWW-Authenticate' => 'Basic realm="IskoLink staff"']);
        }
        if (! $owner || $request->is('register')) {
            $uri = $request->route()?->uri();
            $allowed = match ($request->method()) {
                'GET', 'HEAD' => ['/', 'search', 'scholarships/{slug}', 'login', 'register', 'saved', 'terms', 'privacy-notice'],
                'POST' => ['register', 'login', 'logout', 'save/{slug}', 'saved/{id}/remove', 'leave/{slug}/{purpose}/{id}'],
                default => [],
            };
            if (! in_array($uri, $allowed, true) || $request->has('matches') || $request->allFiles()) {
                return response('Unavailable during invitation testing.', 403, $headers);
            }
            if ($request->isMethod('POST')) {
                $fields = match ($uri) {
                    'register' => ['invitation', 'password', 'password_confirmation', 'adult', 'terms'],
                    'login' => ['tester', 'password', 'scholarship'],
                    'saved/{id}/remove' => ['confirm'],
                    'leave/{slug}/{purpose}/{id}' => ['confirm', 'version', 'host'],
                    default => [],
                };
                if (array_diff($request->keys(), [...$fields, '_token'])) {
                    return response('Unexpected test fields.', 422, $headers);
                }
            }
            $request->attributes->set('betaGuest', true);
        }
        $response = $next($request);
        $response->headers->add($headers);

        return $response;
    }
}
