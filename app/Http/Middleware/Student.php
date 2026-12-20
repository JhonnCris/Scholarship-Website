<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class Student
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->hasRole('student') && ! $user->hasRole('reviewer', 'administrator', 'super_administrator')
            && $user->hasPermission('manage-own-profile'), 403);

        if ($request->isMethodSafe()) {
            return $next($request);
        }

        return DB::transaction(function () use ($request, $user, $next) {
            $current = DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            abort_unless($current && $current->account_status === 'active' && $current->session_version === $user->session_version && $user->hasRole('student'), 403);

            return $next($request);
        });
    }
}
