<?php

namespace App\Discovery;

use App\Catalog\Catalog;
use App\Operations;
use App\Trust\ExactDestination;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class InitialCatalog
{
    private const DIGEST = '5e0c12d6d1571a0597c217ddc2d9045dfa5892f592156232fde8d43e515936d2';

    public static function category(string $type): ?string
    {
        return match ($type) {
            'Government agency' => 'Government',
            'Foundation' => 'Private foundations',
            'Local government' => 'Local government',
            'Educational institution' => 'University',
            default => null,
        };
    }

    public static function pinned(): bool
    {
        return hash_equals(self::DIGEST, hash('sha256', json_encode(config('initial_scholarships'), JSON_THROW_ON_ERROR)));
    }

    public const ACTION = 'owner-factual-population-20261221';

    public static function enabled(): bool
    {
        return app()->environment('testing') || (config('database.monster_staging') && app()->environment('staging', 'integration'));
    }

    public static function receipt(Builder $q): Builder
    {
        return $q->from('snapshot_receipts as receipt')
            ->join('source_collection_runs as run', 'run.id', '=', 'receipt.run_id')
            ->join('source_requests as req', 'req.id', '=', 'run.request_id')
            ->join('source_approvals as authz', 'authz.request_id', '=', 'req.id')
            ->whereIn('run.outcome', ['review', 'duplicate', 'blocked'])->whereNotNull('run.completed_at')
            ->where('req.automatic', false)->where('req.policy_version', 'registry-v1')
            ->where('req.expires_at', '>', now('UTC')->toIso8601String())
            ->whereNotExists(fn ($q) => $q->from('trust_restrictions as stop')->whereColumn('stop.source_id', 'req.source_id')
                ->whereColumn('stop.occurred_at', '>=', 'req.requested_at'));
    }

    public static function fetch(Builder $q): Builder
    {
        return $q->where('req.access_mode', 'fetch')->whereIn('req.method', ['html', 'rss', 'structured'])
            ->whereRaw("req.adapter_version=req.method||'-v1'");
    }

    public static function collected(int $snapshotId): bool
    {
        return self::fetch(self::receipt(DB::query()))
            ->join('source_snapshots as e', 'e.id', '=', 'receipt.snapshot_id')
            ->join('scholarship_sources as src', 'src.id', '=', 'e.source_id')
            ->where('e.id', $snapshotId)->whereColumn('req.source_id', 'src.id')
            ->whereColumn('req.reviewed_url', 'src.official_url')->whereColumn('src.official_url', 'e.original_url')->exists();
    }

    private static function passage(string $code, array $facts): string
    {
        return json_encode(['authority' => self::ACTION, 'record' => $code, 'facts' => $facts], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function hashes(): array
    {
        $hashes = [];
        foreach (config('initial_scholarships', []) as $code => $facts) {
            $hashes[hash('sha256', self::passage($code, $facts))] = $code;
        }

        return $hashes;
    }

    public static function match(Builder $q): void
    {
        // A closed set of immutable evidence digests. No permission to fetch, apply or add another intake.
        $q->whereIn('e.content_hash', array_keys(self::hashes()))
            ->whereRaw("e.content_hash=encode(sha256(convert_to(e.passage,'UTF8')),'hex')")
            ->whereRaw("case when p.registry_key like 'owner-%' and e.passage like '{%owner-factual-population-%' and pg_input_is_valid(e.passage,'jsonb') then p.name=e.passage::jsonb #>> '{facts,provider}' and e.original_url=e.passage::jsonb #>> '{facts,url}' and g.program_key=e.passage::jsonb->>'record' else false end")
            ->whereExists(fn ($a) => $a->from('audit_logs as mandate')->where('mandate.action', self::ACTION)
                ->where('mandate.entity_type', 'source_snapshots')->whereColumn('mandate.entity_id', 'e.id'));
    }

    public static function authorized(int $snapshotId): bool
    {
        if (! self::enabled()) {
            return false;
        }
        $q = DB::table('source_snapshots as e')->join('scholarship_sources as src', 'src.id', '=', 'e.source_id')
            ->join('scholarship_providers as p', 'p.id', '=', 'src.provider_id')->join('scholarship_programs as g', 'g.provider_id', '=', 'p.id')
            ->where('e.id', $snapshotId)->whereColumn('src.official_url', 'e.original_url');
        self::match($q);

        return $q->exists();
    }

    public function populate(array $health): array
    {
        $records = config('initial_scholarships');
        if (! self::enabled() || ! self::pinned() || ! config('discovery.official') || config('discovery.directory_only') || ! $records || Operations::paused('publication')) {
            throw new \DomainException('Unavailable in this environment.');
        }

        return DB::transaction(function () use ($records, $health) {
            DB::statement('SELECT pg_advisory_xact_lock(20261221,68)');
            $now = now('UTC');
            if (now('Asia/Manila')->toDateString() !== '2026-12-21' && ! app()->environment('testing')) {
                throw new \DomainException('Recheck source dates before initial publication.');
            }
            $stamp = $now->toIso8601String();
            $limit = $now->copy()->addDays(30)->toIso8601String();
            $grant = ['approval' => 'approved', 'valid_until' => $limit];
            $options = app(Catalog::class)->options();
            $existing = DB::table('scholarships')->pluck('id', 'slug')->all();
            $providers = $sources = $rows = $seen = [];
            $batch = (string) Str::uuid();
            foreach ($records as $code => $f) {
                $url = $f['url'];
                $slug = 'official-'.strtolower($code).'-20261221';
                $key = 'owner-'.Str::slug($f['provider']);
                $type = array_search($f['type'], $options['type'], true);
                $unique = Str::slug($f['provider'].'-'.$f['title']);
                if (! $type || ! preg_match('/^(?:C[1-8]|R(?:0[1-9]|[1-5][0-9]|60))$/D', $code) || isset($seen[$unique])
                    || ! app(ExactDestination::class)->permits($url, (string) parse_url($url, PHP_URL_HOST), $url)
                    || Collection::suspicious(implode("\n", [$f['summary'], $f['title'], $f['instructions'], $f['eligibility'], $f['benefits']]))
                    || ! in_array($f['status'], ['open', 'closed', 'upcoming', 'unknown'], true)
                    || (in_array($f['status'], ['open', 'upcoming'], true) && ! $f['deadline'] && ! $f['deadline_at'])
                    || ($f['status'] === 'upcoming' && ! $f['opens'])) {
                    throw new \DomainException("Check evidence $code");
                }
                $seen[$unique] = true;
                if (isset($existing[$slug])) {
                    continue; // Includes all previous moderator decisions, even removal.
                }
                $providers[$key] = ['registry_key' => $key, 'name' => $f['provider'], 'provider_type_id' => $type] + $grant;
                $rows[$code] = compact('key', 'slug', 'url', 'f');
            }
            if (! $rows) {
                return ['inserted' => 0];
            }
            // Do not merge a partially applied set or another provider into this one-time mandate.
            if (DB::table('scholarship_providers')->whereIn('registry_key', array_keys($providers))->orWhereIn('name', array_column($providers, 'name'))->exists()
                || DB::table('scholarship_sources')->whereIn('official_url', array_column($rows, 'url'))->exists()) {
                throw new \DomainException('Existing provider or source needs reconciliation.');
            }
            DB::table('scholarship_providers')->insert(array_values($providers));
            $ids = DB::table('scholarship_providers')->whereIn('registry_key', array_keys($providers))->pluck('id', 'registry_key');
            $tables = ['scholarship_sources', 'source_snapshots', 'scholarship_programs', 'scholarships', 'scholarship_revisions'];
            $sequences = [];
            foreach ($tables as $table) {
                $sequences[$table] = array_column(DB::select("select nextval(pg_get_serial_sequence(?, 'id')) as id from generate_series(1,?::int)", [$table, count($rows)]), 'id');
            }
            $data = [];
            foreach ($rows as $code => $record) {
                ['key' => $key,'slug' => $slug,'url' => $url,'f' => $f] = $record;
                $provider = $ids[$key];
                if (! isset($sources[$key][$url])) {
                    $sources[$key][$url] = array_pop($sequences['scholarship_sources']);
                    $data['scholarship_sources'][] = ['id' => $sources[$key][$url], 'provider_id' => $provider, 'official_url' => $url] + $grant;
                }
                $snapshot = array_pop($sequences['source_snapshots']);
                $passage = self::passage($code, $f);
                $data['source_snapshots'][] = ['id' => $snapshot, 'source_id' => $sources[$key][$url], 'original_url' => $url, 'passage' => $passage, 'content_hash' => hash('sha256', $passage), 'observed_at' => $stamp];
                $program = array_pop($sequences['scholarship_programs']);
                $data['scholarship_programs'][] = ['id' => $program, 'provider_id' => $provider, 'program_key' => $code];
                $scholarship = array_pop($sequences['scholarships']);
                $cycle = $f['deadline'] ? 'Intake · '.substr($f['deadline'], 0, 4) : 'Intake date unconfirmed';
                $data['scholarships'][] = ['id' => $scholarship, 'program_id' => $program, 'slug' => $slug, 'cycle' => $cycle];
                $id = array_pop($sequences['scholarship_revisions']);
                $data['scholarship_revisions'][] = ['id' => $id, 'scholarship_id' => $scholarship, 'revision_number' => 1, 'snapshot_id' => $snapshot,
                    'title' => $f['title'], 'summary' => $f['summary'], 'description' => $f['summary'], 'eligibility' => $f['eligibility'], 'benefits' => $f['benefits'],
                    'instructions' => $f['instructions'], 'opens_on' => $f['opens'], 'deadline_date' => $f['deadline_at'] ? null : $f['deadline'], 'deadline_at' => $f['deadline_at'],
                    'confirmed_open' => match ($f['status']) {
                        'closed' => false,'unknown' => null,default => true
                    }, 'created_at' => $stamp, 'reason' => self::ACTION];
                $rev = ['revision_id' => $id];
                $data['scholarship_verification_records'][] = $rev + ['method' => 'owner', 'status' => 'verified', 'checked_at' => $stamp, 'expires_at' => $limit];
                $ok = $health[$url] ?? null;
                $data['scholarship_links'][] = $rev + ['purpose' => 'source', 'original_url' => $url, 'final_url' => $ok ? $url : null, 'health' => $ok ? 'operational' : 'unchecked',
                    'checked_at' => $ok, 'valid_until' => $ok ? $now->copy()->addDay()->toIso8601String() : null];
                $areas = match ($code) {
                    'C3' => config('official_calls.sm-college.regions', []),
                    'R12','R13','R14','R15','R16','R17','R54','R55','R56','R53','R52','C1' => ['XI'],
                    'C5','C6','C7' => array_values($options['regions']),
                    'R18','R38' => ['MIMAROPA'],
                    'R21' => ['CAR'],
                    'R25' => ['VIII'],
                    'R36' => ['I'],
                    'R37' => ['VII'],
                    'R39' => ['V'],
                    default => [],
                };
                foreach (array_intersect($options['regions'], $areas) as $value => $area) {
                    $data['revision_regions'][] = $rev + ['value_id' => $value];
                }
                $category = self::category($f['type']);
                foreach (['categories' => $category, 'levels' => $f['level']] as $group => $label) {
                    if (! $label) {
                        continue;
                    }
                    $value = array_search($label, $options[$group], true);
                    if (! $value) {
                        throw new \DomainException("Check classification $code");
                    }
                    $data['revision_'.$group][] = $rev + ['value_id' => $value];
                    if ($group === 'levels') {
                        $data['eligibility_rules'][] = $rev + ['node' => 1, 'operation' => 'eq', 'field' => 'education_level_id', 'operand' => (string) $value, 'original' => 'Check all provider criteria. Education level: '.$label];
                    }
                }
                foreach (['source_snapshots' => $snapshot, 'scholarship_revisions' => $id] as $entity => $entityId) {
                    $data['audit_logs'][] = ['entity_type' => $entity, 'entity_id' => $entityId, 'correlation' => $batch, 'action' => self::ACTION];
                }
                $data['publication_state'][] = ['scholarship_id' => $scholarship, 'revision_number' => 1, 'status' => 'published', 'published_at' => $stamp];
            }
            foreach ($data as $table => $values) {
                DB::table($table)->insert($values);
            }
            $counts = app(Catalog::class)->visible()->whereIn('id', array_column($data['scholarships'], 'id'))->groupBy('availability')->selectRaw('availability,count(*) as total')->pluck('total', 'availability')->all();
            if (array_sum($counts) !== count($rows)) {
                throw new \DomainException('Visibility check failed.');
            }

            return ['inserted' => count($rows)] + $counts;
        });
    }
}
