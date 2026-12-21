<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class SessionVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && app()->environment('staging')) {
            $guest = $request->attributes->get('betaGuest');
            if (($guest && $guest !== $user->email) || (! $guest && preg_match('/^isko-guest0[1-5]@example\.test$/D', $user->email))) {
                return response('Use a separate browser session for this invitation.', 403, ['Cache-Control' => 'private, no-store']);
            }
        }
        if ($user && ($user->account_status !== 'active' ||
            $request->session()->get('session_version', 0) !== (int) $user->session_version)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');

        return $response;
    }
}
