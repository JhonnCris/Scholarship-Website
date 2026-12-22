<?php

namespace App\Http\Controllers;

use App\Catalog\Announcements;
use App\Catalog\Catalog;
use App\Catalog\Outbound;
use App\Discovery\FeedInbox;
use App\Discovery\InitialCatalog;
use App\Discovery\OfficialCalls;
use App\Discovery\ReviewEvidence;
use App\Models\User;
use App\Operations;
use App\Trust\ExactDestination;
use App\Trust\MonitorApprovedLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ReviewController extends Controller
{
    private const POLICY = 'review-v2';

    public const CHECKS = ['provider', 'announcement', 'description', 'eligibility', 'benefits', 'deadline', 'links'];

    private const GRANTS = ['correct' => 'review', 'merge' => 'review', 'review' => 'review', 'reject' => 'review', 'recheck' => 'review', 'publish' => 'review',
        'quarantine' => 'suspend-listing', 'suspend' => 'suspend-listing', 'remove' => 'remove-listing', 'unpublish' => 'remove-listing',
        'request' => 'request-restoration', 'restore' => 'approve-trust-change'];

    public function notifications(Request $request)
    {
        [, $pending] = $this->reviewQueues();

        return response()->json([
            'discoveries' => $request->user()->hasPermission('manage-sources') ? FeedInbox::pending()->count() : null,
            'pending' => $pending->count(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function reviewQueues(): array
    {
        $rows = DB::table('scholarship_revisions as r')->leftJoin('publication_state as p', 'p.scholarship_id', '=', 'r.scholarship_id')
            ->join('source_snapshots as e', 'e.id', '=', 'r.snapshot_id')
            ->join('scholarship_sources as src', 'src.id', '=', 'e.source_id')
            ->join('scholarship_providers as provider', 'provider.id', '=', 'src.provider_id')
            ->when(config('discovery.directory_only') || config('discovery.official'), fn ($q) => $q->where('provider.name', 'not like', 'DEMO · %'));
        $rejected = "EXISTS (SELECT FROM review_actions a WHERE a.revision_id=r.id AND a.action IN ('reject','merge'))";
        $pending = (clone $rows)->where(fn ($q) => $q->whereNull('p.status')->orWhere('p.status', 'draft')->orWhereColumn('r.revision_number', '>', 'p.revision_number'))
            ->whereRaw('r.revision_number=(SELECT max(revision_number) FROM scholarship_revisions WHERE scholarship_id=r.scholarship_id)')
            ->whereRaw("NOT $rejected");

        return [$rows, $pending, $rejected];
    }

    public function index(Request $request)
    {
        $state = $request->query('state', 'pending');
        $application = $request->query('application', 'all');
        abort_unless(in_array($state, ['pending', 'published', 'rejected', 'archived', 'removed'], true)
            && in_array($application, ['all', 'open', 'upcoming', 'closed', 'unknown'], true), 422);
        if ($state === 'removed') {
            $state = 'archived';
        }
        [$sql, $bindings] = Catalog::availability();
        [$rows, $pending, $rejected] = $this->reviewQueues();
        $pendingCount = $pending->count();
        if ($state === 'pending') {
            $rows = $pending;
        } elseif ($state === 'rejected') {
            $rows->whereRaw($rejected);
        } else {
            $rows->whereColumn('r.revision_number', 'p.revision_number')->whereIn('p.status', $state === 'published' ? ['published'] : ['unpublished', 'archived']);
        }
        if ($application !== 'all') {
            $rows->whereRaw("($sql) = ?", [...$bindings, $application]);
        }
        $items = $rows->select('r.title', 'r.id', 'r.revision_number', 'p.status', 'provider.name')
            ->selectRaw("$sql AS availability", $bindings)
            ->orderByDesc('r.id')->simplePaginate(20)->appends(compact('state', 'application'));

        return response()->view('reviews', compact('items', 'state', 'application', 'pendingCount'))->header('Cache-Control', 'private, no-store');
    }

    public function previewBulk(Request $request)
    {
        abort_unless($request->user()->hasPermission('approve-trust-change'), 403);
        $data = $request->validate(['selected' => 'required|array|min:1|max:10', 'selected.*' => 'required|integer|min:1|distinct']);
        $reviews = [];
        foreach ($data['selected'] as $id) {
            $reviews[] = $this->evidence((int) $id);
        }

        return response()->view('bulk-review', ['reviews' => $reviews, 'checks' => self::CHECKS])->header('Cache-Control', 'private, no-store');
    }

    public function bulk(Request $request, Catalog $catalog, Announcements $events, Outbound $outbound)
    {
        abort_unless($request->user()->hasPermission('approve-trust-change'), 403);
        $data = $request->validate(['action' => 'required|in:publish,reject', 'confirm' => 'accepted', 'notes' => 'required|string|max:3000',
            'selected' => 'required|array|min:1|max:10', 'selected.*' => 'required|integer|min:1|distinct',
            'items' => 'required|array|max:10', 'items.*' => 'required|array:stamp,previous',
            'items.*.stamp' => 'required|string|size:64', 'items.*.previous' => 'required|integer|min:0']);
        sort($data['selected'], SORT_NUMERIC);
        DB::transaction(function () use ($request, $data, $catalog, $events, $outbound) {
            foreach ($data['selected'] as $id) {
                $input = $data['items'][(int) $id] ?? null;
                abort_unless($input, 422);
                $this->record($request, (int) $id, $input + ['action' => $data['action'], 'notes' => $data['notes']], $catalog, $events, $outbound);
            }
        }, 3);

        return redirect()->route('reviews')->with('status', 'Decisions recorded for '.count($data['selected']).' scholarships.');
    }

    private function evidence(int $id, bool $lock = false): array
    {
        $rev = DB::table('scholarship_revisions')->where('id', $id)->first();
        abort_unless($rev, 404);
        $s = DB::table('scholarships')->where('id', $rev->scholarship_id);
        if ($lock) {
            $s->lockForUpdate();
        }
        $cycle = $s->first();
        $q = DB::table('scholarship_revisions as r')->join('source_snapshots as e', 'e.id', '=', 'r.snapshot_id')
            ->join('scholarship_sources as src', 'src.id', '=', 'e.source_id')->join('scholarship_providers as p', 'p.id', '=', 'src.provider_id')
            ->where('r.id', $id);
        if ($lock) {
            $q->lockForUpdate();
        }
        $item = $q->first(['r.*', 'p.registry_key', 'e.passage', 'e.original_url', 'e.content_hash', 'e.observed_at', 'p.name', 'p.approval as provider_status', 'p.valid_until as provider_expiry', 'src.approval as source_status', 'src.valid_until as source_expiry']);
        abort_if((config('discovery.directory_only') || config('discovery.official')) && str_starts_with($item->name, 'DEMO · '), 404);
        if (config('discovery.official') && ! InitialCatalog::authorized($item->snapshot_id) && ! InitialCatalog::collected($item->snapshot_id)) {
            $call = OfficialCalls::eligible()[substr($item->registry_key, 9)] ?? null;
            abort_unless(str_starts_with($item->registry_key, 'official-') && $call && $call['url'] === $item->original_url, 404);
        }
        $state = DB::table('publication_state')->where('scholarship_id', $cycle->id)->first();
        $linkQuery = DB::table('scholarship_links')->where('revision_id', $id)->orderBy('id');
        if ($lock) {
            $linkQuery->lockForUpdate();
        }
        $links = $linkQuery->get();
        $approvals = DB::table('approved_application_destinations')->whereIn('link_id', $links->pluck('id'))->orderBy('link_id');
        if ($lock) {
            $approvals->lockForUpdate();
        }
        $approval = $approvals->get();
        $risks = DB::table('scholarship_risk_findings')->where('scholarship_id', $cycle->id)->orderBy('id')->get();
        $facts = [];
        foreach (['eligibility_rules', 'revision_requirements', 'revision_levels', 'revision_categories', 'revision_regions', 'scholarship_verification_records'] as $table) {
            $facts[$table] = DB::table($table)->where('revision_id', $id)->orderByRaw($table === 'scholarship_verification_records' ? '1' : '2')->get();
        }
        $peers = ReviewEvidence::peers($item, $cycle);
        $stamp = hash('sha256', json_encode([self::POLICY, $cycle, $item, $state, $links, $approval, $risks, $facts, $peers], JSON_THROW_ON_ERROR));
        $last = DB::table('review_actions')->where('revision_id', $id)->orderByDesc('id')->first();

        return compact('peers', 'item', 'state', 'cycle', 'links', 'risks', 'stamp', 'last', 'facts');
    }

    public function show(Request $request, int $id)
    {
        $data = $this->evidence($id);
        [$sql, $bindings] = Catalog::availability();
        $data['availability'] = DB::table('scholarship_revisions as r')->where('r.id', $id)->selectRaw("$sql AS availability", $bindings)->first()->availability;
        $data['decisions'] = DB::table('review_actions as a')->join('scholarship_revisions as r', 'r.id', '=', 'a.revision_id')
            ->where('r.scholarship_id', $data['cycle']->id)->orderByDesc('a.id')->limit(100)->get(['a.*', 'r.revision_number']);
        $data['terminal'] = DB::table('review_actions')->where('revision_id', $id)->whereIn('action', ['merge', 'reject'])->exists();
        $actions = array_keys(array_filter(self::GRANTS, fn ($grant) => $request->user()->hasPermission($grant)));
        if (config('discovery.official') && ! $request->user()->hasPermission('approve-trust-change')) {
            $actions = array_diff($actions, ['publish']);
        }
        $reasons = DB::table('scholarship_removal_reasons')->pluck('name', 'code');

        return response()->view('review', $data + compact('actions', 'reasons') + ['checks' => self::CHECKS])->header('Cache-Control', 'private, no-store');
    }

    public function approveLink(Request $request, int $id, ExactDestination $policy)
    {
        abort_unless($request->user()->hasPermission('approve-trust-change'), 403);
        $input = $request->validate(['redirect' => 'prohibited', 'link' => 'required|integer', 'stamp' => 'required|string|size:64', 'confirm' => 'accepted']);
        DB::transaction(function () use ($input, $id, $request, $policy) {
            $review = $this->evidence($id, true);
            abort_unless(hash_equals($review['stamp'], $input['stamp']), 409);
            $link = $review['links']->firstWhere('id', (int) $input['link']);
            abort_unless($link && ! in_array($link->health, ['suspicious', 'blocked'], true), 409);
            $item = $review['item'];
            abort_unless($item->provider_status === 'approved' && $item->source_status === 'approved' && $item->source_expiry && $item->provider_expiry && now()->lt($item->source_expiry) && now()->lt($item->provider_expiry), 409);
            $url = $link->original_url;
            abort_unless($policy->permits($url, strtolower((string) parse_url($url, PHP_URL_HOST)), $url), 422);
            abort_if($link->purpose === 'source' && $url !== $item->original_url, 409);
            abort_if($review['risks']->contains(fn ($risk) => ! $risk->resolved_at && $risk->severity === 'blocking'), 409);
            $now = now('UTC');
            DB::table('approved_application_destinations')->upsert([['link_id' => $link->id, 'exact_url' => $url, 'approved_by' => $request->user()->id, 'approved_at' => $now->toIso8601String(), 'expires_at' => $now->copy()->addDays(7)->toIso8601String(), 'revoked_at' => null]], ['link_id']);
            DB::table('scholarship_links')->where('id', $link->id)->update(['health' => 'unchecked', 'checked_at' => null, 'valid_until' => null, 'final_url' => null]);
            Operations::log('destination-approved', 'scholarship_links', $link->id);
        });

        app(MonitorApprovedLinks::class)->check((int) $input['link'], config('discovery.official'));

        return redirect()->route('review', $id)->with('decision', 'Approval recorded. Only current, successful technical checks enable links.');
    }

    public function decide(Request $request, int $id, Catalog $catalog, Announcements $events, Outbound $outbound)
    {
        $data = $request->validate(['action' => ['required', Rule::in(array_keys(self::GRANTS))], 'notes' => 'required|string|max:3000',
            'reason' => 'nullable|required_if:action,suspend,quarantine,remove,unpublish|string|exists:scholarship_removal_reasons,code',
            'stamp' => 'required|string|size:64', 'target' => 'required_if:action,merge|nullable|integer', 'distinct' => 'sometimes|accepted',
            'field' => 'required_if:action,correct|nullable|in:title,summary,description,benefits,instructions,eligibility,deadline_date,opens_on',
            'correction' => 'required_if:action,correct|nullable|string|max:3000', 'previous' => 'required|integer|min:0', 'confirm' => 'accepted']);
        $this->record($request, $id, $data, $catalog, $events, $outbound);

        return redirect()->route('review', $id)->with('decision', $data['action']);
    }

    private function record(Request $request, int $id, array $data, Catalog $catalog, Announcements $events, Outbound $outbound): void
    {
        $a = $data['action'];
        $actor = $request->user();
        abort_unless($actor->hasPermission(self::GRANTS[$a]), 403);
        if (config('discovery.official') && in_array($a, ['publish', 'restore'], true)) {
            abort_unless($actor->hasPermission('approve-trust-change'), 403);
        }
        if (in_array($a, ['publish', 'restore', 'request'], true)) {
            foreach (self::CHECKS as $check) {
                $request->validate(['checks.'.$check => 'accepted']);
            }
        }
        DB::transaction(function () use ($id, $data, $a, $actor, $catalog, $events, $outbound) {
            abort_if(in_array($a, ['publish', 'restore'], true) && Operations::paused('publication'), 409, 'Publication is paused.');
            $e = $this->evidence($id, true);
            $r = $e['item'];
            $state = $e['state'];
            $last = $e['last'];
            abort_unless(hash_equals($e['stamp'], $data['stamp']) && (int) $data['previous'] === ($last->id ?? 0), 409, 'The review changed. Reload the evidence.');
            $current = $state && $state->revision_number === $r->revision_number;
            $live = $current && $state->status === 'published';
            $restricted = $current && in_array($state->status, ['unpublished', 'archived'], true);
            $terminal = DB::table('review_actions')->where('revision_id', $id)->whereIn('action', ['merge', 'reject'])->exists();
            $latest = DB::table('scholarship_revisions')->where('scholarship_id', $r->scholarship_id)->max('revision_number');
            $takeDown = in_array($a, ['suspend', 'quarantine', 'remove', 'unpublish'], true);
            if ($takeDown) {
                abort_unless($live, 409);
            } elseif (in_array($a, ['request', 'restore'], true)) {
                abort_unless($restricted, 409);
            } elseif ($a === 'correct') {
                abort_if($terminal || $restricted || $latest !== $r->revision_number, 409);
            } else {
                abort_if($terminal || $latest !== $r->revision_number || $state && ($state->revision_number > $r->revision_number || $live || in_array($state->status, ['unpublished', 'archived'], true)), 409);
            }
            if ($a === 'restore') {
                abort_unless($last && $last->action === 'request' && $last->policy_version === self::POLICY
                    && hash_equals($last->evidence_stamp, $e['stamp']) && User::query()->find($last->actor_id)?->hasPermission('request-restoration'), 403);
            }
            if ($a === 'publish' && $e['peers']->isNotEmpty()) {
                abort_unless(isset($data['distinct']), 409, 'Resolve possible duplicates.');
                abort_if($e['peers']->contains('content_hash', $r->content_hash), 409, 'Exact evidence requires merging or investigation.');
            }
            $action = DB::table('review_actions')->insertGetId(['revision_id' => $id, 'actor_id' => $actor->id, 'action' => $a === 'correct' ? 'review' : $a, 'reason' => $data['reason'] ?? null,
                'notes' => $data['notes'], 'policy_version' => self::POLICY, 'evidence_stamp' => $e['stamp'], 'request_id' => $a === 'restore' ? $last->id : null]);
            if ($a === 'correct') {
                ReviewEvidence::correct($r, $action, $data['field'], $data['correction']);

                return;
            }
            if ($a === 'merge') {
                abort_unless($e['peers']->contains('id', (int) $data['target']), 409);
                DB::table('duplicate_decisions')->insert(['action_id' => $action, 'compared_revision_id' => $data['target'], 'disposition' => 'merged']);

                return;
            }
            if ($a === 'publish') {
                foreach ($e['peers'] as $peer) {
                    DB::table('duplicate_decisions')->insert(['action_id' => $action, 'compared_revision_id' => $peer->id, 'disposition' => 'distinct']);
                }
            }
            if ($takeDown) {
                DB::table('publication_state')->where('scholarship_id', $r->scholarship_id)->update(['status' => $a === 'remove' ? 'archived' : 'unpublished']);
                DB::table('scholarship_suppressions')->insert(['action_id' => $action]);
                $events->record($id, $a === 'remove' ? 'removal' : 'withdrawal', $action);

                return;
            }
            if ($a === 'review' || $a === 'request') {
                return;
            }
            $now = now('UTC');
            DB::table('scholarship_verification_records')->insert(['revision_id' => $id, 'reviewer_id' => $actor->id, 'method' => 'human',
                'status' => match ($a) {
                    'reject' => 'rejected','recheck' => 'recheck',default => 'verified'
                },
                'checked_at' => $now->toIso8601String(), 'expires_at' => $now->copy()->addDays(7)->toIso8601String()]);
            if (in_array($a, ['reject', 'recheck'], true)) {
                return;
            }
            $transcriber = DB::table('audit_logs')->where(['entity_type' => 'source_snapshots', 'entity_id' => $r->snapshot_id, 'action' => 'transcribed'])->first();
            if (config('discovery.official') && ! InitialCatalog::authorized($r->snapshot_id) && ! InitialCatalog::collected($r->snapshot_id)) {
                abort_unless($transcriber && $r->benefits && $r->eligibility && ($r->deadline_date || $r->deadline_at), 409);
            }
            if ($transcriber) {
                abort_unless($transcriber->actor_id, 403);
                $grant = DB::table('source_requests as req')->join('source_approvals as a', 'a.request_id', '=', 'req.id')
                    ->join('source_snapshots as snap', 'snap.source_id', '=', 'req.source_id')
                    ->where('snap.id', $r->snapshot_id)->orderByDesc('req.id')->first(['req.*', 'snap.passage', 'snap.original_url']);
                abort_unless($grant && $grant->method === 'transcription' && $grant->reviewed_url === $grant->original_url && $now->lt($grant->expires_at)
                    && $grant->id === (int) (json_decode($grant->passage, true)['proposal'] ?? 0), 409);
            }
            if ($a === 'restore') {
                DB::table('scholarship_suppressions')->whereNull('clearance_id')->whereIn('action_id', DB::table('review_actions')->where('revision_id', $id)->select('id'))->update(['clearance_id' => $action]);
            }
            DB::table('publication_state')->upsert([['scholarship_id' => $r->scholarship_id, 'revision_number' => $r->revision_number, 'status' => 'published', 'published_at' => $now->toIso8601String()]], ['scholarship_id']);
            $visible = $catalog->visible()->where('revision_id', $id)->first();
            abort_unless($visible && $outbound->approved($visible, 'source')?->url === $r->original_url, 409, 'Current source approval and evidence are required.');
            if ($visible->availability === 'open' && $e['links']->contains('purpose', 'application')) {
                abort_unless($outbound->approved($visible, 'application'), 409, 'Fresh application validation is required.');
            }
            $kind = $a === 'restore' || $state?->status === 'published' ? 'update' : 'publication';
            if ($state?->status === 'published') {
                $prior = DB::table('scholarship_revisions')->where('scholarship_id', $r->scholarship_id)->where('revision_number', $state->revision_number)->sole();
                $before = DB::table('revision_requirements')->where('revision_id', $prior->id)->orderBy('requirement')->pluck('requirement');
                $after = $e['facts']['revision_requirements']->pluck('requirement');
                if ($before->all() !== $after->all()) {
                    $kind = 'requirements';
                } elseif ($prior->deadline_date && $r->deadline_date > $prior->deadline_date) {
                    $kind = 'extension';
                } elseif ($prior->eligibility !== $r->eligibility) {
                    $kind = 'eligibility';
                } elseif ($prior->benefits !== $r->benefits) {
                    $kind = 'benefits';
                }
                DB::statement('INSERT INTO requirement_checks(user_id,revision_id,requirement,completed_at)
                    SELECT c.user_id,?,c.requirement,c.completed_at FROM requirement_checks c
                    JOIN revision_requirements n ON n.revision_id=? AND n.requirement=c.requirement
                    WHERE c.revision_id=? ON CONFLICT DO NOTHING', [$id, $id, $prior->id]);
            }
            if ($kind !== 'publication' || $visible->availability !== 'closed') {
                $events->record($id, $kind, $a === 'restore' ? $action : 1);
            }
        }, 3);
    }
}
