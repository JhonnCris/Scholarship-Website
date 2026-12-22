<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class VisitorPresence
{
    // Single web instance. Only the two-minute window is ephemeral.
    private static function key(): string
    {
        return config('cache.prefix').'traffic:active';
    }

    public static function excluded(Request $request): bool
    {
        return $request->session()->has('staff_id')
            || preg_match('/bot|crawler|spider|preview|uptimerobot/i', (string) $request->userAgent());
    }

    private static function recent(): array
    {
        $cutoff = now()->timestamp - 120;

        return array_filter(Cache::store('file')->get(self::key(), []), static fn ($time) => $time > $cutoff);
    }

    public static function count(): int
    {
        return count(self::recent());
    }

    public static function record(Request $request): void
    {
        $marker = hash_hmac('sha256', 'presence:'.$request->session()->getId(), config('app.key'));
        $cache = Cache::store('file');
        try {
            $cache->lock(self::key().':lock', 5)->betweenBlockedAttemptsSleepFor(5)->block(1, function () use ($marker, $cache) {
                $recent = self::recent();
                $recent[$marker] = now()->timestamp;
                $cache->put(self::key(), $recent, 120);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            // A later interaction can refresh presence without delaying browsing further.
        }
    }

    public function __invoke(Request $request)
    {
        if (! self::excluded($request) && $request->ajax()) {
            self::record($request);
        }

        return response()->noContent();
    }
}
