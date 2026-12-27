<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Catalog\Eligibility;
use App\Catalog\Outbound;
use App\Identity\StudyConsent;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class CatalogController extends Controller
{
    public function __construct(private Catalog $catalog, private Outbound $outbound) {}

    public function sitemap()
    {
        $urls = [route('home'), route('search')];
        foreach ($this->catalog->visible(true)->orderBy('slug')->pluck('slug') as $slug) {
            $urls[] = route('details', $slug);
        }
        $xml = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $url) {
            $xml .= '<url><loc>'.htmlspecialchars($url, ENT_XML1, 'UTF-8').'</loc></url>';
        }

        return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function indexData()
    {
        abort_if(config('discovery.directory_only'), 404);
        // No sessions, account fields, provider URLs or application links in this response.
        $build = function () {
            $query = $this->catalog->search([])->select([
                'slug', 'title', 'provider', 'provider_type', 'type_id', 'cycle', 'summary',
                'eligibility', 'availability', 'deadline', 'deadline_at', 'created_at', 'published_at', 'id',
            ]);
            foreach (array_keys(Catalog::FILTERS) as $key) {
                $query->selectRaw("(select string_agg(value_id::text, ',') from revision_$key where revision_id=listing.revision_id) as $key");
            }
            $rows = $query->limit(251)->get();
            abort_if($rows->count() > 250, 409);

            return ['at' => time(), 'rows' => $rows->map(fn ($row) => (array) $row)->all()];
        };
        if (config('discovery.cache_index')) {
            $cache = Cache::store('file');
            $key = config('cache.prefix').'public-catalog-v1';
            $payload = $cache->get($key);
            if ($payload === null) {
                $lock = fopen(storage_path('framework/cache/catalog-index.lock'), 'c');
                try {
                    if ($lock && flock($lock, LOCK_EX)) {
                        $payload = $cache->remember($key, 15, $build);
                    } else {
                        $payload = $build();
                    }
                } finally {
                    if ($lock) {
                        fclose($lock);
                    }
                }
            }
        } else {
            $payload = $build();
        }
        $ttl = max(0, 15 - (time() - $payload['at']));

        return response()->json($payload)->header('Cache-Control', "public, max-age=$ttl, s-maxage=$ttl, must-revalidate");
    }

    public function browse(Request $request)
    {
        if (config('discovery.directory_only')) {
            if ($request->boolean('matches')) {
                abort_unless($request->user()?->hasVerifiedEmail() && $request->user()->hasPermission('manage-own-profile'), 403);

                return redirect()->route('search');
            }

            return app(ProviderPageController::class)->index($request, $this->catalog);
        }
        $home = $request->routeIs('home');
        if ($request->boolean('matches')) {
            abort_unless($request->user()?->hasVerifiedEmail(), 403);

            return $this->matches($request, app(Eligibility::class));
        }
        $filters = $this->catalog->validate($request->query());
        if ($request->attributes->has('betaGuest')) {
            $options = $this->catalog->visible(true)->get(['title', 'provider', 'cycle']);
            $words = $options->flatMap(fn ($row) => [$row->title, $row->provider, $row->cycle])
                ->push('Scholarship', 'Scholarships')->unique()->values();
            $terms = preg_split('/\s+/u', $words->implode(' '), -1, PREG_SPLIT_NO_EMPTY);
            $suggestions = $words->concat($terms)->unique()->values()->all();
            foreach (['q', 'provider', 'cycle'] as $key) {
                $value = trim($filters[$key] ?? '');
                if ($value === '') {
                    continue;
                }
                $lookup = $key === 'q' ? preg_replace('/\s+scholarships?$/iu', '', $value) : $value;
                abort_unless($words->contains(fn ($text) => mb_stripos($text, $lookup) !== false), 422, 'Use a listed scholarship, cycle or provider.');
            }
            $request->attributes->set('betaWords', $suggestions);
        }
        $size = $home ? 3 : 10;
        $query = $this->catalog->search($filters);
        $page = (int) ($filters['page'] ?? 1);
        if ($home) {
            $items = null;
            if (($filters['sort'] ?? (config('discovery.official') ? 'priority' : 'newest')) === 'newest' && $page === 1) {
                $items = $this->catalog->search($filters, true)->simplePaginate($size);
            }
            if (! $items?->hasMorePages()) {
                $items = $query->simplePaginate($size);
            }
        } else {
            // Count only visible matches, in the same snapshot as the cards, without repeating trust joins.
            $rows = $query->selectRaw('listing.*, count(*) over () as result_count')->forPage($page, $size)->get();
            if ($rows->isEmpty() && $page > 1) {
                unset($filters['page']);

                return redirect()->route('search', $filters);
            }
            $items = new LengthAwarePaginator($rows, (int) ($rows->first()->result_count ?? 0), $size, $page, ['path' => $request->url()]);
        }
        $items->appends($filters);

        return view($home ? 'landing' : 'catalog', compact('filters', 'items') + ['options' => $this->catalog->options()]);
    }

    private function matches(Request $request, Eligibility $eligibility)
    {
        abort_unless($request->user()->hasPermission('manage-own-profile'), 403);
        $profile = $this->profile($request);
        if (! $profile) {
            return response()->view('catalog', ['matches' => true, 'matchingOff' => true])->header('Cache-Control', 'private, no-store');
        }
        $page = (int) ($this->catalog->validate($request->only('page'))['page'] ?? 1);
        $skip = ($page - 1) * 10;
        $items = [];
        $query = $this->catalog->search(['status' => ['open', 'upcoming'], 'sort' => 'deadline'])
            // NAS is exclusively for Grades 7 and 8, outside all available study profiles.
            ->where('slug', '<>', 'official-r61-20261221')
            ->whereNotNull('deadline')->where('deadline', '>=', now('Asia/Manila')->toDateString())
            ->where(fn ($q) => $q->whereNull('deadline_at')->orWhere('deadline_at', '>', now('UTC')->format('Y-m-d H:i:sP')));
        try {
            for ($batch = 1; ; $batch++) {
                $rows = (clone $query)->forPage($batch, 100)->get();
                if ($rows->isEmpty()) {
                    break;
                }
                $eligibility->assess($rows, $profile);
                foreach ($rows as $item) {
                    if ($item->match === 'no' || $skip-- > 0) {
                        continue;
                    }
                    $items[] = $item;
                    if (count($items) > 10) {
                        break 2;
                    }
                }
                if (count($rows) < 100) {
                    break;
                }
            }
        } catch (QueryException $exception) {
            report($exception);

            return response()->view('catalog', ['matches' => true, 'failed' => true], 503)->header('Cache-Control', 'private, no-store');
        }
        $incomplete = empty($profile['education_level_id']) || empty($profile['region_id']);

        return response()->view('catalog', compact('items', 'page', 'incomplete') + ['matches' => true])->header('Cache-Control', 'private, no-store');
    }

    private function profile(Request $request): array
    {
        return (array) StudyConsent::profile($request->user()->id);
    }

    public function details(Request $request, string $slug, Eligibility $eligibility)
    {
        // Read requirements with the visible revision in the same database snapshot.
        $item = $this->catalog->forSlug($slug)
            ->selectRaw('listing.*, (SELECT json_agg(requirement ORDER BY requirement)
                FROM revision_requirements WHERE revision_id = listing.revision_id) AS requirements_json')
            ->first();
        abort_unless($item, 404);
        $filters = $this->catalog->validate($request->query());
        $profile = [];
        if ($request->user()?->hasVerifiedEmail() && $request->user()->hasPermission('manage-own-profile')) {
            $profile = $this->profile($request);
        }
        $eligibility->assess([$item], $profile);
        $assessment = $item->match;
        $reasons = $item->reasons;
        $requirements = json_decode($item->requirements_json ?? '[]', true, 512, JSON_THROW_ON_ERROR);
        $links = [];
        foreach ($this->outbound->links($item) as $purpose => $link) {
            $links[$purpose] = ['host' => $link->host, 'id' => $link->id, 'version' => $link->version, 'checked' => $link->checked,
                'messenger' => (bool) preg_match('~^https://m\.me/[A-Za-z0-9_.-]+/?$~D', $link->url)];
        }

        $student = $request->user()?->hasVerifiedEmail() && $request->user()->hasPermission('manage-own-profile');
        $owner = ['user_id' => $request->user()?->id, 'scholarship_id' => $item->id];
        $saved = $student && DB::table('saved_scholarships')->where($owner)->exists();

        $following = $student && DB::table('provider_follows')->where(['user_id' => $request->user()->id, 'provider_id' => $item->provider_id])->exists();
        $tracked = $student && DB::table('tracked_applications')->where($owner)->whereNull('removed_at')->exists();

        return view('details', compact('following', 'tracked', 'saved', 'item', 'filters', 'assessment', 'reasons', 'requirements', 'links'));
    }

    public function leave(Request $request, string $slug, string $purpose, int $id)
    {
        $request->validate(['confirm' => 'accepted']);
        $item = $this->catalog->forSlug($slug)->first();
        abort_unless($item, 404);
        $link = $this->outbound->approved($item, $purpose);
        abort_unless($link && $request->input('version') === $link->version && $link->id === $id && $request->string('host')->toString() === $link->host, 409, 'Destination changed or unavailable. Return to the listing.');

        return redirect()->away($link->url, 303, ['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store']);
    }
}
