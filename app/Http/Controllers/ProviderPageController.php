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
        abort_unless((config('discovery.directory_only') || config('discovery.official')), 404);
        $home = $request->routeIs('home');
        $library = $request->routeIs('saved', 'providers.saved');
        $input = $request->only('type', 'q');
        if (($input['type'] ?? null) === [null] || ($input['type'] ?? null) === ['']) {
            unset($input['type']);
        }
        $filters = $catalog->validate($input);
        $pages = collect(config('provider_pages'));
        $types = collect($catalog->options()['type'])->intersect($pages->pluck('type'));
        $options = ['type' => $types->all()];
        $personal = $request->user()?->hasVerifiedEmail() && $request->user()->hasPermission('manage-own-profile');
        $saved = $personal ? DB::table('saved_provider_pages')->where('user_id', $request->user()->id)->pluck('page_key')->all() : [];
        $following = $personal ? DB::table('provider_page_follows')->where('user_id', $request->user()->id)->pluck('page_key')->all() : [];
        $paused = Operations::paused('outbound');
        if ($library) {
            $pages = $pages->only(array_merge($saved, $following));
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

        return response()->view($home ? 'landing' : 'directory', compact('following', 'pages', 'filters', 'options', 'saved', 'personal', 'paused', 'library'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function bookmark(Request $request, Catalog $catalog, string $key)
    {
        abort_unless((config('discovery.directory_only') || config('discovery.official')) && isset(config('provider_pages')[$key]), 404);
        $request->validate(['action' => 'required|in:save,remove,follow,unfollow']);
        $filters = $catalog->validate($request->only('type', 'q'));
        $owner = ['user_id' => $request->user()->id, 'page_key' => $key];
        $action = $request->input('action');
        $table = in_array($action, ['follow', 'unfollow']) ? 'provider_page_follows' : 'saved_provider_pages';
        if (in_array($action, ['save', 'follow'])) {
            DB::table($table)->insertOrIgnore($owner);
        } else {
            DB::table($table)->where($owner)->delete();
        }
        $message = match ($action) {
            'save' => 'Provider page saved.','remove' => 'Removed from saved pages.','follow' => 'Following provider.','unfollow' => 'Provider unfollowed.'
        };
        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        $target = config('discovery.directory_only') ? ['saved', 'search'] : ['providers.saved', 'providers'];

        return redirect()->route($target[$request->boolean('library') ? 0 : 1], $filters)
            ->with('status', $message);
    }

    public function leave(Request $request, string $key, ExactDestination $policy)
    {
        $url = config('provider_pages')[$key]['url'] ?? null;
        abort_unless((config('discovery.directory_only') || config('discovery.official')) && is_string($url), 404);
        $request->validate(['confirm' => 'accepted']);
        abort_unless(! Operations::paused('outbound') && $policy->permits($url, (string) parse_url($url, PHP_URL_HOST), $url)
            && $request->input('version') === hash('sha256', $url), 409, 'Provider link unavailable. Refresh the directory.');

        return redirect()->away($url, 303, ['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store']);
    }
}
