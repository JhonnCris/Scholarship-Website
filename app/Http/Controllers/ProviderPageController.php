<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Operations;
use App\Trust\ExactDestination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ProviderPageController extends Controller
{
    public function index(Request $request, Catalog $catalog)
    {
        abort_unless(config('discovery.directory_only'), 404);
        $home = $request->routeIs('home');
        $library = $request->routeIs('saved');
        $filters = $catalog->validate($request->only('type', 'q'));
        $pages = collect(config('provider_pages'));
        $types = collect($catalog->options()['type'])->intersect($pages->pluck('type'));
        $options = ['type' => $types->all()];
        $personal = $request->user()?->hasVerifiedEmail() && $request->user()->hasPermission('manage-own-profile');
        $saved = $personal ? DB::table('saved_provider_pages')->where('user_id', $request->user()->id)->pluck('page_key')->all() : [];
        $paused = Operations::paused('outbound');
        if ($library) {
            $pages = $pages->only($saved);
        }
        if (! $home && ! $library) {
            if (! empty($filters['type'])) {
                $pages = $pages->whereIn('type', $types->only($filters['type'])->all());
            }
            $words = preg_split('/\s+/u', mb_strtolower(trim($filters['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
            foreach ($words as $word) {
                $pages = $pages->filter(fn ($page) => str_contains(mb_strtolower(implode(' ', [$page['title'], $page['provider'], $page['keywords'], $page['type']])), $word));
            }
        }

        return response()->view($home ? 'landing' : 'directory', compact('pages', 'filters', 'options', 'saved', 'personal', 'paused', 'library'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function bookmark(Request $request, Catalog $catalog, string $key)
    {
        abort_unless(config('discovery.directory_only') && isset(config('provider_pages')[$key]), 404);
        $request->validate(['action' => 'required|in:save,remove']);
        $filters = $catalog->validate($request->only('type', 'q'));
        $owner = ['user_id' => $request->user()->id, 'page_key' => $key];
        if ($request->input('action') === 'save') {
            DB::table('saved_provider_pages')->insertOrIgnore($owner);
        } else {
            DB::table('saved_provider_pages')->where($owner)->delete();
        }

        return redirect()->route($request->boolean('library') ? 'saved' : 'search', $filters)
            ->with('status', $request->input('action') === 'save' ? 'Provider page saved.' : 'Removed from saved pages.');
    }

    public function leave(Request $request, string $key, ExactDestination $policy)
    {
        $url = config('provider_pages')[$key]['url'] ?? null;
        abort_unless(config('discovery.directory_only') && is_string($url), 404);
        $request->validate(['confirm' => 'accepted']);
        abort_unless(! Operations::paused('outbound') && $policy->permits($url, (string) parse_url($url, PHP_URL_HOST), $url)
            && $request->input('version') === hash('sha256', $url), 409, 'Provider link unavailable. Refresh the directory.');

        return redirect()->away($url, 303, ['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store']);
    }
}
