<?php

namespace App\Http\Middleware;

use App\Identity\StaffSecurity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PrivilegedSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->hasRole(...StaffSecurity::ROLES) && $user->hasPermission('review')
            && $user->id === $request->session()->get('staff_id') && $user->hasVerifiedEmail(), 403);
        if (! $request->isMethod('get')) {
            $age = time() - $request->session()->get('staff_verified_at', 0);
            abort_unless($age >= 0 && $age < 300, 403, 'Sign in again to confirm this action.');
        }

        return $next($request);
    }
}
