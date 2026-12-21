<?php

namespace App\Http\Controllers;

use App\Catalog\Announcements;
use App\Discovery\Collection;
use App\Discovery\OfficialCalls;
use App\Models\User;
use App\Trust\ExactDestination;
use App\Trust\IndependentApproval;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SourceController extends Controller
{
    private const POLICY = 'registry-v1';

    public function activity(Request $request)
    {
        abort_unless($request->user()->hasPermission('run-discovery'), 403);
        $items = DB::table('source_collection_runs as run')->join('source_requests as r', 'r.id', '=', 'run.request_id')
            ->leftJoin('snapshot_receipts as rec', 'rec.run_id', '=', 'run.id')->leftJoin('source_snapshots as snap', 'snap.id', '=', 'rec.snapshot_id')
            ->when(config('discovery.directory_only') || config('discovery.official'), fn ($q) => $q->where('r.reviewed_url', 'not like', 'https://%.example.test/%'))
            ->orderByDesc('run.id')->simplePaginate(20, ['run.*', 'r.reviewed_url', 'r.method', 'snap.passage']);

        return response()->view('activity', compact('items'))->header('Cache-Control', 'private, no-store');
    }

    public function replay(Request $request, int $id, Collection $collector)
    {
        abort_unless($request->user()->hasPermission('run-discovery'), 403);
        abort_if(config('discovery.directory_only'), 404);
        if (config('discovery.official')) {
            abort_unless(config('discovery.collection_enabled') && $request->boolean('fetch') && ! $request->hasAny(['proposal', 'page', 'evidence', 'transcription']), 404);
            $source = DB::table('scholarship_sources as s')->join('scholarship_providers as p', 'p.id', '=', 's.provider_id')
                ->where('s.id', $id)->where('p.registry_key', 'like', 'owner-%')->first(['s.official_url']);
            abort_unless($source && in_array($source->official_url, array_column(config('initial_scholarships', []), 'url'), true), 404);
        }
        abort_if($request->allFiles(), 422);
        $data = $request->validate(['confirm' => 'accepted', 'document' => 'prohibited', 'url' => 'prohibited', 'original_url' => 'prohibited', 'file' => 'prohibited', 'fetch' => 'sometimes|boolean',
            'proposal' => 'required_with:page,evidence,transcription|integer|min:1',
            'page' => 'required_with:proposal|string|max:60', 'evidence' => 'required_with:proposal|string|min:12|max:5000',
            'transcription' => 'required_with:proposal|string|min:12|max:12000']);
        $citation = isset($data['proposal']) ? $request->only('proposal', 'page', 'evidence', 'transcription') : null;

        return redirect()->route('activity')->with('status', $collector->replay($id, 'manual', $citation, $request->boolean('fetch')));
    }

    public function feed(Request $request, int $id, Collection $collector)
    {
        $data = $request->validate(['decision' => 'required|in:accept,reject,delete', 'confirm' => 'accepted']);
        $collector->reviewFeed($id, $data['decision']);

        return redirect()->route('sources')->with('status', 'Discovery decision recorded.');
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->hasPermission('manage-sources'), 403);
        $providers = DB::table('scholarship_providers')->when(config('discovery.directory_only') || config('discovery.official'), fn ($q) => $q->where('name', 'not like', 'DEMO · %'))->where('approval', 'approved')->where('valid_until', '>', now('UTC')->toIso8601String())->pluck('name', 'id');
        $registry = DB::table('scholarship_sources as s')->join('scholarship_providers as p', 'p.id', '=', 's.provider_id')
            ->leftJoin('source_requests as r', fn ($j) => $j->on('r.source_id', '=', 's.id')->whereRaw('r.id=(select max(id) from source_requests where source_id=s.id)'))
            ->leftJoin('source_approvals as a', 'a.request_id', '=', 'r.id')
            ->when(config('discovery.directory_only') || config('discovery.official'), fn ($q) => $q->where('p.name', 'not like', 'DEMO · %'))
            ->orderByDesc('s.id')->select(['s.id', 'p.registry_key', 's.official_url', 's.approval', 'p.name', 'p.approval as provider_status', 'r.id as proposal', 'r.requested_by', 'r.permission_evidence', 'r.expires_at', 'r.automatic', 'r.method', 'r.access_mode', 'r.interval_minutes', 'a.approved_at']);

        $ownerSources = config('discovery.official') ? (clone $registry)->where('p.registry_key', 'like', 'owner-%')
            ->simplePaginate(15, ['*'], 'registry') : null;
        $items = $registry->when(config('discovery.official'), fn ($q) => $q->where('p.registry_key', 'like', 'official-%')
            ->whereIn('s.official_url', array_column(OfficialCalls::eligible(), 'url')))->simplePaginate(15);

        $initialUrls = config('discovery.official') ? DB::table('scholarship_sources as src')
            ->join('scholarship_providers as p', 'p.id', '=', 'src.provider_id')->where('p.registry_key', 'like', 'owner-%')
            ->pluck('src.official_url')->all() : [];

        return response()->view('sources', compact('providers', 'items', 'ownerSources', 'initialUrls'))->header('Cache-Control', 'private, no-store');
    }

    public function official(Request $request, string $key, Collection $collector)
    {
        abort_unless(config('discovery.official') && ! config('discovery.directory_only'), 404);
        $actor = $request->user();
        abort_unless($actor->hasPermission('manage-sources') && $actor->hasPermission('run-discovery'), 403);
        $call = OfficialCalls::eligible()[$key] ?? null;
        abort_unless($call && $request->input('version') === OfficialCalls::version($call), 409);
        abort_if(DB::table('scholarship_sources as src')
            ->join('scholarship_providers as p', 'p.id', '=', 'src.provider_id')->where('p.registry_key', 'like', 'owner-%')
            ->where('src.official_url', $call['url'])->exists(), 409, 'Already imported. Review the existing scholarship.');
        $data = $request->validate(['action' => 'required|in:propose,submit', 'confirm' => 'accepted',
            'evidence' => 'required|string|min:25|max:2500', 'proposal' => 'required_if:action,submit|integer',
            'expires' => 'required_if:action,propose|date_format:Y-m-d|after:today', 'permission' => 'required_if:action,propose|accepted_if:action,propose']);
        if ($data['action'] === 'propose') {
            $expires = Carbon::parse($data['expires'], 'Asia/Manila')->startOfDay()->utc()->min(now('UTC')->addDays(30));
            abort_unless($expires->isFuture(), 422);
            OfficialCalls::propose($key, $call, $actor->id, $data['evidence'], $expires->toIso8601String());

            return redirect()->route('sources')->with('status', 'Review and confirm the source evidence.');
        }
        $grant = DB::table('source_requests as req')->join('scholarship_sources as src', 'src.id', '=', 'req.source_id')
            ->join('scholarship_providers as p', 'p.id', '=', 'src.provider_id')
            ->where('p.registry_key', 'official-'.$key)->where('src.official_url', $call['url'])->where('req.id', $data['proposal'])->first(['req.*']);
        abort_unless($grant && str_starts_with($grant->permission_evidence, OfficialCalls::version($call)."\n"), 409);
        $result = $collector->replay($grant->source_id, 'manual', OfficialCalls::citation($key, $call, $grant->id, $data['evidence']));

        return redirect()->route('sources')->with('status', 'Evidence processing result · '.$result);
    }

    public function change(Request $request, ExactDestination $urls, IndependentApproval $approval, Announcements $events)
    {
        abort_if(config('discovery.directory_only'), 404);
        $actor = $request->user();
        abort_unless($actor->hasPermission('manage-sources'), 403);
        $data = $request->validate(['action' => 'required|in:register,request,approve,suspend,provider', 'confirm' => 'accepted',
            'id' => 'required_unless:action,register|integer|min:1', 'provider' => 'required_if:action,register|integer|min:1',
            'url' => 'required_if:action,register|string|max:1500', 'evidence' => 'required_if:action,request,suspend,provider|string|min:12|max:3000',
            'method' => 'required_if:action,request|in:structured,html,rss,transcription', 'access_mode' => 'sometimes|in:fetch,replay', 'interval' => 'required_if:action,request|integer|min:60|max:43200',
            'expires' => 'sometimes|date_format:Y-m-d|after:today',
            'automatic' => 'prohibited', 'proposal' => 'required_if:action,approve|integer|min:1']);
        DB::transaction(function () use ($data, $actor, $urls, $approval, $events) {
            $a = $data['action'];
            $official = config('discovery.official');
            abort_if($official && ! in_array($a, ['request', 'approve', 'suspend', 'provider'], true), 403);
            $now = now('UTC')->toIso8601String();
            if ($a === 'register') {
                $url = $data['url'];
                abort_unless(DB::table('scholarship_providers')->where('id', $data['provider'])->where('approval', 'approved')->where('valid_until', '>', $now)->exists(), 409);
                if (! $urls->permits($url, strtolower((string) parse_url($url, PHP_URL_HOST)), $url)) {
                    throw ValidationException::withMessages(['url' => 'Enter an exact public HTTPS source URL.']);
                }
                DB::table('scholarship_sources')->insertOrIgnore(['provider_id' => $data['provider'], 'official_url' => $url, 'approval' => 'pending']);

                return;
            }
            $source = DB::table('scholarship_sources')->where('id', $data['id'])->lockForUpdate()->first();
            abort_unless($source, 404);
            $provider = DB::table('scholarship_providers')->where('id', $source->provider_id)->lockForUpdate()->first();
            $call = null;
            $owner = $official && str_starts_with($provider->registry_key, 'owner-');
            if ($owner && ! in_array($a, ['suspend', 'provider'], true)) {
                abort_unless(in_array($source->official_url, array_column(config('initial_scholarships', []), 'url'), true)
                    && $urls->permits($source->official_url, strtolower((string) parse_url($source->official_url, PHP_URL_HOST)), $source->official_url)
                    && $provider->approval === 'approved' && $source->approval === 'approved'
                    && $provider->valid_until && $source->valid_until && now()->lt($provider->valid_until) && now()->lt($source->valid_until), 409);
            } elseif ($official && ! $owner) {
                abort_if($a === 'request', 403);
                $call = OfficialCalls::eligible()[substr($provider->registry_key, 9)] ?? null;
                abort_unless(str_starts_with($provider->registry_key, 'official-') && $call && $call['url'] === $source->official_url, 409);
            }
            if (in_array($a, ['suspend', 'provider'], true)) {
                $wide = $a === 'provider';
                abort_if(($wide ? $provider : $source)->approval === 'revoked', 409);
                if (($wide ? $provider : $source)->approval === 'suspended') {
                    return;
                }
                $action = DB::table('trust_restrictions')->insertGetId([($wide ? 'provider_id' : 'source_id') => ($wide ? $provider : $source)->id, 'actor_id' => $actor->id, 'reason' => $data['evidence']]);
                DB::table($wide ? 'scholarship_providers' : 'scholarship_sources')->where('id', ($wide ? $provider : $source)->id)->update(['approval' => 'suspended']);
                $affected = DB::table('publication_state as pub')->join('scholarship_revisions as r', fn ($j) => $j->on('r.scholarship_id', '=', 'pub.scholarship_id')->on('r.revision_number', '=', 'pub.revision_number'))
                    ->join('source_snapshots as e', 'e.id', '=', 'r.snapshot_id')->join('scholarship_sources as src', 'src.id', '=', 'e.source_id')
                    ->where('pub.status', 'published')->where($wide ? 'src.provider_id' : 'src.id', $wide ? $provider->id : $source->id);
                foreach ($affected->pluck('r.id') as $id) {
                    $events->record($id, 'unsafe', $action);
                }

                return;
            }
            if ($official) {
                abort_unless(in_array($provider->approval, ['pending', 'approved'], true) && in_array($source->approval, ['pending', 'approved'], true), 409);
            } else {
                abort_unless($source->approval !== 'revoked' && $provider->approval === 'approved' && $provider->valid_until && now()->lt($provider->valid_until), 409);
            }
            if ($a === 'request') {
                abort_if($data['method'] === 'transcription' && ($data['access_mode'] ?? 'replay') !== 'replay', 422);
                $expires = now('UTC')->addDays(30)->min($provider->valid_until);
                if ($owner) {
                    abort_unless(($data['access_mode'] ?? '') === 'fetch' && isset($data['expires']) && mb_strlen($data['evidence']) >= 25, 422);
                    $expires = $expires->min($source->valid_until)->min(Carbon::parse($data['expires'], 'Asia/Manila')->startOfDay()->utc());
                    abort_unless($expires->isFuture(), 422);
                }
                DB::table('source_requests')->insert(['source_id' => $source->id, 'requested_by' => $actor->id, 'reviewed_url' => $source->official_url,
                    'access_mode' => $data['access_mode'] ?? 'replay', 'permission_evidence' => $data['evidence'], 'method' => $data['method'], 'adapter_version' => $data['method'].'-v1',
                    'interval_minutes' => $data['interval'], 'policy_version' => self::POLICY, 'automatic' => false,
                    'expires_at' => $expires->toIso8601String()]);

                return;
            }
            $proposal = DB::table('source_requests')->where('source_id', $source->id)->orderByDesc('id')->first();
            abort_unless($proposal && $proposal->id === (int) $data['proposal'] && $proposal->reviewed_url === $source->official_url && now()->lt($proposal->expires_at), 409);
            abort_unless(in_array($proposal->method, ['structured', 'html', 'rss', 'transcription'], true) && ! $proposal->automatic && $proposal->access_mode !== 'upload' && ($proposal->method !== 'transcription' || $proposal->access_mode === 'replay'), 409);
            $requester = User::query()->findOrFail($proposal->requested_by);
            abort_unless($approval->eligible($requester, $actor, $proposal->policy_version, self::POLICY) && $requester->hasPermission('manage-sources'), 403);
            abort_if(DB::table('trust_restrictions')->where('source_id', $source->id)->where('occurred_at', '>=', $proposal->requested_at)->exists() ||
                DB::table('source_approvals')->where('request_id', $proposal->id)->exists(), 409);
            if ($owner) {
                abort_unless($proposal->access_mode === 'fetch' && in_array($proposal->method, ['structured', 'html', 'rss'], true)
                    && $proposal->adapter_version === $proposal->method.'-v1' && mb_strlen($proposal->permission_evidence) >= 25, 409);
            } elseif ($official) {
                abort_unless($call && $proposal->method === 'transcription' && str_starts_with($proposal->permission_evidence, OfficialCalls::version($call)."\n"), 409);
                DB::table('scholarship_providers')->where('id', $provider->id)->update(['approval' => 'approved', 'valid_until' => $proposal->expires_at]);
            }
            DB::table('source_approvals')->insert(['request_id' => $proposal->id, 'approved_by' => $actor->id]);
            DB::table('scan_schedule')->where('source_id', $source->id)->where('failures', '>=', 3)->update(['failures' => 0]);
            if (! $owner) {
                DB::table('scholarship_sources')->where('id', $source->id)->update(['approval' => 'approved', 'valid_until' => $proposal->expires_at]);
            }
        }, 3);

        return redirect()->route('sources')->with('status', 'Source decision recorded.');
    }
}
