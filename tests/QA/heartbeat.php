<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::connection()->getDatabaseName() !== 'iskolink_test'
    || config('discovery.collection_enabled') || config('queue.default') !== 'database'
    || config('cache.default') !== 'database' || ! Cache::pull('operations:scheduler')
    || ! Cache::pull('operations:queue') || DB::table('failed_jobs')->exists()) {
    throw new RuntimeException('Disposable scheduler or queue check failed.');
}
echo "Fresh scheduler and database queue heartbeats verified.\n";
