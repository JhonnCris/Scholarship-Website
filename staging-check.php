<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/vendor/autoload.php';

try {
    $app = require __DIR__.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $connection = config('database.connections.pgsql');
    if (! $app->environment('staging') || config('app.debug') || ! config('app.key') || $app->configurationIsCached()
        || config('database.default') !== 'pgsql' || config('session.driver') !== 'database'
        || config('session.domain') || ! in_array(config('session.same_site'), ['lax', 'strict'], true)
        || config('mail.alerts_enabled') || config('app.url') !== 'https://'.getenv('RENDER_EXTERNAL_HOSTNAME')
        || ! config('database.monster_staging') || $connection['url'] || $connection['sslmode'] !== 'verify-full'
        || ! is_readable($connection['sslrootcert']) || $connection['host'] !== $connection['database'].'.public.databaseasp.net'
        || ! preg_match('/^[a-f0-9]{64}$/D', (string) config('staging.access_digest'))
        || ! config('discovery.official') || config('discovery.collection_enabled') || config('app.erasure_enabled')
        || config('discovery.automatic_publication') || config('mail.default') !== 'array'
        || ! config('session.secure') || ! config('session.encrypt') || ! config('session.http_only')
        || ! str_starts_with(config('app.url'), 'https://')) {
        throw new RuntimeException;
    }

    $row = DB::selectOne("select current_database() as db, current_user as account, current_setting('timezone') as zone,
        (select count(*) from migrations) as migrations,
        (select count(*) from pg_constraint where connamespace='public'::regnamespace and contype='f' and convalidated) as fk");
    if ($row->db !== $connection['database'] || $row->account !== $connection['username'] || $row->zone !== 'UTC'
        || $row->migrations !== count(glob(__DIR__.'/database/migrations/*.php')) || ! trim((string) config('discovery.operator'))
        || ! filter_var(config('discovery.privacy_email'), FILTER_VALIDATE_EMAIL) || $row->fk !== 120) {
        throw new RuntimeException;
    }
    echo "Staging configuration and schema verified.\n";
} catch (Throwable) {
    fwrite(STDERR, "Staging configuration or database readiness failed.\n");
    exit(1);
}
