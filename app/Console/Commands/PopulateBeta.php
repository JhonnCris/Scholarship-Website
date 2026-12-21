<?php

namespace App\Console\Commands;

use App\Catalog\Catalog;
use App\Discovery\InitialCatalog;
use App\Discovery\PublicTransport;
use App\Operations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PopulateBeta extends Command
{
    protected $signature = 'isko:initial-catalog {--apply} {--inspect} {--supplement}';

    protected $description = 'Validate the fixed December 21 beta manifest and optionally apply it once';

    public function handle(InitialCatalog $initial, PublicTransport $transport, Catalog $catalog): int
    {
        $db = config('database.connections.pgsql');
        if (! app()->environment('integration') || ! InitialCatalog::enabled() || ! InitialCatalog::pinned()
            || $db['host'] !== 'db89573.public.databaseasp.net' || $db['database'] !== 'db89573'
            || $db['url'] || $db['sslmode'] !== 'verify-full' || app()->configurationIsCached()
            || config('discovery.automatic_publication') || config('discovery.collection_enabled') || config('mail.default') !== 'array'
            || ! DB::selectOne("select current_user='db89573' and current_database()='db89573' as ok")->ok) {
            return self::FAILURE;
        }
        if ($this->option('inspect')) {
            $this->line(json_encode(['visible' => $catalog->visible()->groupBy('availability')->selectRaw('availability,count(*) as n')->pluck('n', 'availability'),
                'cycles' => DB::table('scholarships')->count(), 'audit' => DB::table('audit_logs')->where('action', InitialCatalog::ACTION)->count(),
                'published' => DB::table('publication_state')->where('status', 'published')->count(),
                'pending' => DB::table('scholarship_revisions as r')->whereNotExists(fn ($q) => $q->from('publication_state as p')->whereColumn('p.scholarship_id', 'r.scholarship_id'))->count(),
                'migrations' => DB::table('migrations')->count(), 'fk' => DB::selectOne("select count(*) n from pg_constraint where connamespace='public'::regnamespace and contype='f' and convalidated")->n], JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }
        if (Operations::paused('outbound') || Operations::paused('collection') || Operations::paused('publication')) {
            return self::FAILURE;
        }
        if (! function_exists('curl_init')) {
            $this->error('Enable PHP cURL with a trusted CA bundle before checking links.');

            return self::FAILURE;
        }
        $health = [];
        $seen = [];
        $supplement = (bool) $this->option('supplement');
        $checks = $supplement ? InitialCatalog::supplement() : config('initial_scholarships');
        if ($supplement && $checks) {
            $checks['R61-dates'] = ['url' => $checks['R61']['date_evidence']];
        }
        foreach ($checks as $code => $facts) {
            $url = $facts['url'];
            if (isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            try {
                $result = $transport->get($url, $url, 0);
                $this->line($code.' HEAD '.$result['status']);
                if ($result['status'] === 200 && ! $result['location']) {
                    $health[$url] = now('UTC')->toIso8601String();
                }
            } catch (\RuntimeException|\DomainException) {
                $this->line($code.' link unavailable');
            }
        }
        $this->line(count($health).' verified links of '.count($seen));
        if (! $health || ($supplement && count($health) !== count($checks))) {
            return self::FAILURE;
        }
        if ($this->option('apply')) {
            $this->line(json_encode($initial->populate($health, $supplement), JSON_THROW_ON_ERROR));
        }

        return self::SUCCESS;
    }
}
