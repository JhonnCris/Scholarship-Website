<?php

namespace App;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;

final class WorkerHeartbeat implements ShouldQueue
{
    public int $tries = 1;

    public function __construct(public int $scheduledAt) {}

    public function handle(): void
    {
        $age = now()->timestamp - $this->scheduledAt;
        if ($age >= 0 && $age < 180) {
            Cache::put('operations:queue', true, 180 - $age);
        }
    }

    public static function tick(): void
    {
        Cache::put('operations:scheduler', true, 180);
        if (config('queue.default') === 'database' && Cache::add('operations:probe', true, 55)) {
            dispatch(new self(now()->timestamp));
        }
    }
}
