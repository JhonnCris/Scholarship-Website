<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class UsageMeter
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('production')) {
            return $next($request);
        }
        $queries = 0;
        DB::listen(static function () use (&$queries) {
            $queries++;
        });
        $response = $next($request);
        $bytes = strlen((string) $response->getContent());
        app()->terminating(static fn () => self::sample($queries, $bytes));

        return $response;
    }

    // Local aggregates only. Never record SQL, URLs, cookies, IPs or request bodies.
    public static function sample(?int $queries = null, int $bytes = 0): ?array
    {
        $file = null;
        try {
            $file = fopen(storage_path('framework/cache/usage-'.md5(config('cache.prefix')).'.json'), 'c+');
            if (! $file || ! flock($file, LOCK_EX)) {
                return null;
            }
            $data = json_decode(stream_get_contents($file), true);
            $now = now('UTC')->timestamp;
            if (! $data || $data['start'] < now('UTC')->startOfMonth()->timestamp) {
                if ($queries === null) {
                    return null;
                }
                $data = ['start' => $now, 'last' => $now, 'hours' => 0, 'bandwidth' => 0, 'operations' => 0];
            }
            if ($queries !== null) {
                $data['hours'] += min(900, max(0, $now - $data['last'])) / 3600;
                $data['last'] = $now;
                $data['operations'] += $queries;
                $data['bandwidth'] += $bytes / 1e9;
                rewind($file);
                ftruncate($file, 0);
                fwrite($file, json_encode($data, JSON_THROW_ON_ERROR));
            }

            return $data;
        } catch (\Throwable) {
            return null;
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
        }
    }
}
