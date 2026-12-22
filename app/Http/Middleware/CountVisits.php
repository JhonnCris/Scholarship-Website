<?php

namespace App\Http\Middleware;

use App\VisitorPresence;
use Closure;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Database\PostgresConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

final class CountVisits
{
    public static function countsPage(Request $request): bool
    {
        return $request->isMethod('GET') && $request->routeIs('home', 'search', 'details', 'providers', 'help', 'terms', 'privacy.notice')
            && ! VisitorPresence::excluded($request) && ! $request->ajax() && ! $request->prefetch();
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $response->isOk() || ! self::countsPage($request)
            || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
        ) {
            return $response;
        }

        $day = now('Asia/Manila')->toDateString();
        try {
            $first = $request->session()->get('visit_day') !== $day;
            $this->count($day, $first);
            if ($first) {
                $request->session()->put('visit_day', $day);
            }
            VisitorPresence::record($request);
        } catch (\Throwable $error) {
            // Optional traffic reporting must never prevent access to scholarships.
            report($error);
        }

        return $response;
    }

    private function count(string $day, bool $first): void
    {
        $keys = ["traffic:$day:views"];
        if ($first) {
            $keys[] = "traffic:$day:visits";
        }
        $store = Cache::getStore();
        $expires = now()->addDays(8);
        $db = $store instanceof DatabaseStore ? $store->getConnection() : null;
        if ($db instanceof PostgresConnection && $store instanceof DatabaseStore) {
            // One atomic statement for both counters. Preserve Laravel's serialized integer format.
            $table = config('cache.stores.database.table');
            $value = $db->getQueryGrammar()->wrapTable($table).'.value';
            $rows = array_map(fn ($key) => [
                'key' => $store->getPrefix().$key, 'value' => serialize(1), 'expiration' => $expires->timestamp,
            ], $keys);
            $db->table($table)->upsert($rows, ['key'], [
                'value' => $db->raw("'i:' || (substring($value from 3 for length($value)-3)::bigint + 1) || ';'"),
            ]);

            return;
        }
        foreach ($keys as $key) {
            if (! Cache::add($key, 1, $expires)) {
                Cache::increment($key);
            }
        }
    }
}
