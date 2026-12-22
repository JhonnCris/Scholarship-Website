<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class VisitorPresence
{
    private const KEY = 'traffic:active';

    public static function excluded(Request $request): bool
    {
        return $request->session()->has('staff_id')
            || preg_match('/bot|crawler|spider|preview|uptimerobot/i', (string) $request->userAgent());
    }

    private static function recent(): array
    {
        $cutoff = now()->timestamp - 120;

        return array_filter(Cache::get(self::KEY, []), static fn ($time) => $time > $cutoff);
    }

    public static function count(): int
    {
        return count(self::recent());
    }

    public function __invoke(Request $request)
    {
        if (! self::excluded($request) && $request->ajax()) {
            $marker = hash_hmac('sha256', 'presence:'.$request->session()->getId(), config('app.key'));
            Cache::lock(self::KEY.':lock', 5)->get(function () use ($marker) {
                $recent = self::recent();
                $recent[$marker] = now()->timestamp;
                Cache::put(self::KEY, $recent, 120);
            });
        }

        return response()->noContent();
    }
}
