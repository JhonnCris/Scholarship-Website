<?php

namespace App\Discovery;

use App\Models\User;
use App\Operations;
use App\Trust\ExactDestination;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Collection
{
    public function __construct(private StoredAnnouncement $parser, private ExactDestination $urls, private PublicTransport $transport) {}

    public function replay(int $sourceId, string $trigger = 'manual', ?array $citation = null, bool $fetch = false): string
    {
        return DB::transaction(function () use ($sourceId, $trigger, $citation, $fetch) {
            if (Operations::paused('collection')) {
                return 'paused';
            }
            $source = DB::table('scholarship_sources')->where('id', $sourceId)->lock('FOR UPDATE SKIP LOCKED')->first();
            if (! $source) {
                return 'busy';
            }
            $now = now('UTC');
            $at = $now->toIso8601String();
            $provider = DB::table('scholarship_providers')->where('id', $source->provider_id)->where('approval', 'approved')->where('valid_until', '>', $at)->first();
            $permission = DB::table('source_requests as r')->join('source_approvals as a', 'a.request_id', '=', 'r.id')
                ->where('source_id', $sourceId)->orderByDesc('r.id')->first();
            if (! $permission || ! $provider || $source->approval !== 'approved' || ! $source->valid_until || $now->gte($source->valid_until)
                || $permission->reviewed_url !== $source->official_url || $now->gte($permission->expires_at) || $permission->policy_version !== 'registry-v1'
                || $permission->adapter_version !== $permission->method.'-v1'
                || ! $this->urls->permits($source->official_url, strtolower((string) parse_url($source->official_url, PHP_URL_HOST)), $source->official_url)) {
                return 'blocked';
            }
            $schedule = DB::table('scan_schedule')->where('source_id', $sourceId)->first();
            if ($schedule && $schedule->failures >= 3) {
                return 'paused';
            }
            if ($trigger === 'scheduled' && $schedule && $now->lt($schedule->next_scan)) {
                return 'early';
            }
            $actor = $citation === null ? null : Auth::user();
            if (! in_array($permission->method, ['structured', 'html', 'rss', 'transcription'], true)
                || $permission->access_mode === 'upload' || ($permission->method === 'transcription') !== ($citation !== null)
                || ($citation !== null && ($fetch || $trigger !== 'manual' || $permission->access_mode !== 'replay'
                    || ! $actor instanceof User || ! $actor->hasPermission('run-discovery') || (int) $citation['proposal'] !== $permission->id))) {
                return 'blocked';
            }
            if (config('discovery.official')) {
                // A transcription grant never authorizes the scheduler to contact its URL.
                if ($fetch) {
                    if (config('discovery.directory_only') || $permission->automatic
                        || ! str_starts_with($provider->registry_key, 'owner-')
                        || ! in_array($source->official_url, array_column(config('initial_scholarships', []), 'url'), true)
                        || mb_strlen(trim($permission->permission_evidence)) < 25
                        || ! in_array($trigger, ['manual', 'scheduled'], true)
                        || ! in_array($permission->method, ['html', 'structured', 'rss'], true)) {
                        return 'blocked';
                    }
                } else {
                    abort_unless($citation && $trigger === 'manual', 403);
                }
            }
            if ($fetch && ($permission->access_mode !== 'fetch' || ! config('discovery.collection_enabled'))) {
                return 'blocked';
            }
            if ($fetch && $schedule && $now->lt($schedule->next_scan)) {
                return 'early';
            }
            if ($citation !== null) {
                try {
                    $this->parser->transcription($citation['transcription']);
                } catch (\UnexpectedValueException) {
                    return 'failed';
                }
            }
            $run = DB::table('source_collection_runs')->insertGetId(['request_id' => $permission->id, 'trigger_type' => $trigger]);
            $snapshot = DB::table('source_snapshots')->where('source_id', $sourceId)->where('original_url', $source->official_url)
                ->where('observed_at', '<=', $at)->orderByDesc('observed_at')->orderByDesc('id')->first();
            $diagnostic = null;
            $delay = 0;
            if ($fetch || $citation !== null) {
                $snapshot = null;
                try {
                    $bytes = json_encode($citation, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                    if ($fetch) {
                        $response = $this->transport->get($source->official_url, $permission->reviewed_url, 1048576);
                        if ($response['status'] !== 200) {
                            $delay = max(0, is_numeric($response['retry'] ?? null) ? (int) $response['retry'] : (int) strtotime($response['retry'] ?? '') - time());
                            $diagnostic = 'HTTP '.$response['status'];
                            throw new \UnexpectedValueException;
                        }
                        $bytes = $response['body'];
                    }
                    $body = $bytes;
                    if (! trim($body) || str_contains($body, "\0") || ! mb_check_encoding($body, 'UTF-8')) {
                        throw new \UnexpectedValueException;
                    }
                    $hash = hash('sha256', $body);
                    $snapshot = DB::table('source_snapshots')->where('source_id', $sourceId)->where('original_url', $source->official_url)->orderByDesc('observed_at')->first();
                    if (! $snapshot || $snapshot->content_hash !== $hash) {
                        $new = DB::table('source_snapshots')->insertGetId(['source_id' => $sourceId, 'original_url' => $source->official_url, 'content_hash' => $hash, 'passage' => $body, 'observed_at' => DB::raw('clock_timestamp()')]);
                        if ($citation) {
                            Operations::log('transcribed', 'source_snapshots', $new);
                        }
                        $snapshot = DB::table('source_snapshots')->where('id', $new)->first();
                    }
                } catch (\DomainException|\UnexpectedValueException|\JsonException $failure) {
                    $diagnostic ??= 'Unauthorized or unsupported evidence';
                } catch (\RuntimeException $failure) {
                    if ($failure instanceof QueryException) {
                        throw $failure;
                    }
                    $diagnostic = 'Transport or processing unavailable';
                }
            }
            if (! $snapshot) {
                $outcome = 'failed';
                $diagnostic ??= 'No authorized stored snapshot';
            } else {
                DB::table('snapshot_receipts')->insert(['run_id' => $run, 'snapshot_id' => $snapshot->id]);
                try {
                    if (! hash_equals($snapshot->content_hash, hash('sha256', $snapshot->passage))) {
                        throw new \UnexpectedValueException;
                    }
                    if (in_array($permission->method, ['html', 'rss'], true) !== str_starts_with(ltrim($snapshot->passage), '<')) {
                        throw new \UnexpectedValueException;
                    }
                    $data = iterator_to_array($this->parser->discover($snapshot->id));
                    $keys = [];
                    foreach ($data as $entry) {
                        $key = strtolower($entry['identifier']).':'.$entry['cycle'];
                        if (isset($keys[$key])) {
                            throw new \UnexpectedValueException;
                        }
                        $keys[$key] = true;
                    }
                    $outcome = 'duplicate';
                    foreach ($data as $entry) {
                        $result = $this->candidate($source, $snapshot, $entry, $permission->adapter_version);
                        if ($result === 'blocked' || $outcome === 'duplicate') {
                            $outcome = $result;
                        }
                    }
                } catch (\JsonException|\UnexpectedValueException $exception) {
                    $outcome = 'failed';
                    $diagnostic = 'Evidence or adapter validation failed';
                }
            }
            // Reprocessing stored evidence cannot clear a transport failure.
            if ($fetch || $permission->access_mode !== 'fetch' || ! $schedule) {
                $failures = $outcome === 'failed' ? ($schedule->failures ?? 0) + 1 : 0;
                $next = $now->copy()->addSeconds(max(min($delay, 31536000), 60 * $permission->interval_minutes * (2 ** $failures)));
                DB::table('scan_schedule')->upsert([['source_id' => $sourceId, 'next_scan' => $next->toIso8601String(), 'failures' => $failures]], ['source_id']);
            }
            DB::table('source_collection_runs')->where('id', $run)->update(['outcome' => $outcome, 'completed_at' => DB::raw('clock_timestamp()'), 'diagnostic' => $diagnostic]);

            return $outcome;
        }, 3);
    }

    public function reviewFeed(int $id, string $decision): void
    {
        $actor = Auth::user();
        abort_unless($actor instanceof User && $actor->hasPermission('manage-sources') && $actor->hasPermission('approve-trust-change')
            && in_array($decision, ['accept', 'reject', 'delete'], true), 403);
        DB::transaction(function () use ($id, $decision, $actor) {
            $snap = FeedInbox::pending()->where('snap.id', $id)->select('snap.*', 'p.registry_key')->lockForUpdate()->first();
            abort_unless($snap && FeedInbox::pending()->where('snap.id', $id)->exists(), 409);
            Operations::log('feed_'.$decision, 'source_snapshots', $id);
            if ($decision !== 'accept') {
                return;
            }
            $entry = json_decode($snap->passage, true, 8, JSON_THROW_ON_ERROR);
            $feed = FeedInbox::SOURCES[$entry['feed']] ?? null;
            abort_unless($feed && ! Operations::paused('collection') && ! $entry['risk']
                && hash_equals($snap->content_hash, hash('sha256', $snap->passage))
                && $snap->registry_key === 'feed-'.$entry['feed'] && $entry['url'] === $snap->original_url
                && $this->urls->permits($entry['url'], parse_url($feed[0], PHP_URL_HOST), $entry['url'])
                && (! $entry['deadline'] || $entry['deadline'] >= now('Asia/Manila')->toDateString()), 409);
            $source = DB::table('scholarship_sources')->where('id', $snap->source_id)->sole();
            abort_unless($source->official_url === $snap->original_url, 409);
            $expiry = now('UTC')->addDays(30);
            $approval = ['approval' => 'approved', 'valid_until' => $expiry];
            DB::table('scholarship_providers')->where('id', $source->provider_id)->update($approval);
            DB::table('scholarship_sources')->where('id', $source->id)->update($approval);
            $proposal = DB::table('source_requests')->insertGetId(['source_id' => $source->id, 'requested_by' => $actor->getAuthIdentifier(),
                'reviewed_url' => $source->official_url, 'permission_evidence' => 'Reviewed syndicated excerpt only from '.$feed[0],
                'method' => 'rss', 'access_mode' => 'replay', 'interval_minutes' => $feed[3], 'adapter_version' => 'rss-v1',
                'policy_version' => 'registry-v1', 'automatic' => false, 'expires_at' => $expiry]);
            DB::table('source_approvals')->insert(['request_id' => $proposal, 'approved_by' => $actor->getAuthIdentifier()]);
            $run = DB::table('source_collection_runs')->insertGetId(['request_id' => $proposal, 'trigger_type' => 'manual']);
            DB::table('snapshot_receipts')->insert(['run_id' => $run, 'snapshot_id' => $id]);
            $data = ['identifier' => hash('sha256', $entry['url']), 'cycle' => 'Provider announcement',
                'name' => $entry['name'], 'description' => $entry['description'], 'deadline' => $entry['deadline']];
            $outcome = $this->candidate($source, $snap, $data, 'rss-v1');
            DB::table('source_collection_runs')->where('id', $run)->update(['outcome' => $outcome, 'completed_at' => DB::raw('clock_timestamp()')]);
        });
    }

    private function candidate(object $source, object $snapshot, array $data, string $adapter): string
    {
        $official = config('discovery.official');
        $call = null;
        if ($official && $adapter === 'transcription-v1') {
            $call = OfficialCalls::eligible()[$data['identifier']] ?? null;
            abort_unless($call && $call['url'] === $source->official_url && $call['cycle'] === $data['cycle'], 409);
        }
        if ($official && $adapter !== 'transcription-v1' && DB::table('scholarship_revisions as r')
            ->join('source_snapshots as snap', 'snap.id', '=', 'r.snapshot_id')->where('snap.source_id', $source->id)
            ->where('r.reason', InitialCatalog::ACTION)->whereRaw('lower(trim(r.title))=lower(trim(?))', [$data['name']])
            ->where('r.deadline_date', $data['deadline'] ?? null)->exists()) {
            return 'duplicate';
        }
        $identity = ['provider_id' => $source->provider_id, 'program_key' => strtolower($data['identifier'])];
        DB::table('scholarship_programs')->insertOrIgnore($identity);
        $program = DB::table('scholarship_programs')->where($identity)->sole();
        $key = ['program_id' => $program->id, 'cycle' => trim($data['cycle'])];
        DB::table('scholarships')->insertOrIgnore($key + ['slug' => (string) Str::uuid()]);
        $cycle = DB::table('scholarships')->where($key)->lockForUpdate()->first();
        $last = DB::table('scholarship_revisions as r')->join('source_snapshots as e', 'e.id', '=', 'r.snapshot_id')->where('r.scholarship_id', $cycle->id)->orderByDesc('r.revision_number')->first(['r.id', 'r.revision_number', 'e.content_hash']);
        ksort($data);
        $digest = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        if ($last && $last->content_hash === $snapshot->content_hash) {
            return 'duplicate';
        }
        if ($last && DB::table('candidate_fingerprints')->where(['revision_id' => $last->id, 'digest' => $digest])->exists()) {
            // Only fresh evidence for an expired, previously published review can reopen an unchanged cycle.
            $renew = $official && DB::table('publication_state')->where(['scholarship_id' => $cycle->id,
                'revision_number' => $last->revision_number, 'status' => 'published'])->exists()
                && DB::table('scholarship_verification_records')->where('revision_id', $last->id)
                    ->where('status', 'verified')->where('method', 'human')->where('expires_at', '<=', now('UTC')->toIso8601String())->exists();
            if (! $renew) {
                return 'duplicate';
            }
        }
        $id = DB::table('scholarship_revisions')->insertGetId(['scholarship_id' => $cycle->id, 'revision_number' => ($last->revision_number ?? 0) + 1, 'snapshot_id' => $snapshot->id,
            'title' => $data['name'], 'description' => $data['description'], 'summary' => mb_substr($data['description'], 0, 240),
            'benefits' => $data['benefits'] ?? null, 'eligibility' => $data['eligibility'] ?? null, 'instructions' => $data['instructions'] ?? null,
            'opens_on' => $call['opens'] ?? $data['opens'] ?? null, 'confirmed_open' => $data['open'] ?? null,
            'deadline_at' => $call['deadline_at'] ?? null, 'deadline_date' => isset($call['deadline_at']) ? null : ($data['deadline'] ?? null),
            'reason' => 'Stored source extraction', 'created_at' => now('UTC')->toIso8601String()]);
        if ($call) {
            OfficialCalls::classify($id, $call);
        } elseif ($official) {
            $type = DB::table('scholarship_providers as p')->join('provider_types as t', 't.id', '=', 'p.provider_type_id')->where('p.id', $source->provider_id)->value('t.name');
            $label = InitialCatalog::category($type);
            if ($label) {
                DB::table('revision_categories')->insert(['revision_id' => $id, 'value_id' => DB::table('scholarship_categories')->where('name', $label)->sole()->id]);
            }
        }
        DB::table('candidate_fingerprints')->insert(['revision_id' => $id, 'digest' => $digest]);
        foreach ($data['requirements'] ?? [] as $requirement) {
            DB::table('revision_requirements')->insert(['revision_id' => $id, 'requirement' => $requirement]);
        }
        foreach (['source' => $source->official_url, 'application' => $data['applicationUrl'] ?? null] as $purpose => $url) {
            if ($url) {
                DB::table('scholarship_links')->insert(['revision_id' => $id, 'purpose' => $purpose, 'original_url' => $url]);
            }
        }
        $blocked = DB::table('scholarship_revisions as r')->join('scholarships as s', 's.id', '=', 'r.scholarship_id')
            ->join('scholarship_programs as g', 'g.id', '=', 's.program_id')->join('source_snapshots as e', 'e.id', '=', 'r.snapshot_id')
            ->where('r.id', $id)->whereExists(fn ($q) => Suppression::active($q))->exists();
        $text = implode("\n", [$data['name'], $data['cycle'], $data['description'], $data['eligibility'] ?? '', $data['instructions'] ?? '', $data['benefits'] ?? '', ...($data['requirements'] ?? [])]);
        if (self::suspicious($text)) {
            DB::table('scholarship_risk_findings')->insert(['scholarship_id' => $cycle->id, 'reason' => 'Possible fee or credential request in source evidence', 'severity' => 'blocking', 'detected_at' => now()]);
            $blocked = true;
        }
        $decision = $blocked ? Decision::Blocked : (! isset($data['deadline'],$data['benefits'],$data['eligibility']) ? Decision::Insufficient : Decision::Review);
        DB::table('extracted_candidates')->insert(['revision_id' => $id, 'adapter_version' => $adapter, 'decision' => $decision->value]);
        // No publication_state row means pending. A changed source must never replace
        // the published revision until a staff member has reviewed the change.
        ReviewAlerts::notify($id);

        return $blocked ? 'blocked' : 'review';
    }

    public static function suspicious(string $text): bool
    {
        $text = preg_replace('/\b(?:no (?:application|processing) fee|never share your (?:otp|password))\b/iu', '', $text);
        $demand = preg_match('/\b(?:pay|deposit|transfer|remit|send|wire)\b.{0,40}(?:₱|\b(?:php|pesos?|gcash|maya|money|cash|payment|funds?|bank account)\b)|\b(?:payment|deposit)\s+(?:required|instructions?)\b/iu', $text);

        return (bool) ($demand || preg_match('/\b(?:(?:application|processing|registration|reservation|release|verification|claim)\s+fees?|(?:send|provide|enter|share|submit|disclose)\s+(?:your\s+)?(?:bank(?:ing)?\s+(?:password|credentials|pin)|(?:account |login |email )?(?:credentials|password)|otp|one[- ]time (?:password|code|pin)))\b/iu', $text));
    }
}
