<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LibraryController extends Controller
{
    public function index(Request $request, Catalog $catalog)
    {
        if (config('discovery.directory_only')) {
            return app(ProviderPageController::class)->index($request, $catalog);
        }

        $page = (int) ($catalog->validate($request->only('page'))['page'] ?? 1);
        $items = DB::table('saved_scholarships as mine')
            ->joinSub($catalog->visible(), 'entry', 'entry.id', '=', 'mine.scholarship_id')
            ->where('mine.user_id', $request->user()->id)
            ->orderByDesc('mine.saved_at')->orderByDesc('mine.scholarship_id')
            ->simplePaginate(10, ['entry.id', 'entry.slug', 'entry.title', 'entry.provider', 'entry.deadline', 'entry.availability'], 'page', $page);

        $tracking = DB::table('tracked_applications')->where('user_id', $request->user()->id)->whereNull('removed_at')->whereIn('scholarship_id', array_column($items->items(), 'id'))->pluck('scholarship_id');

        return response()->view('library', compact('items', 'tracking'))->header('Cache-Control', 'private, no-store');
    }

    public function follow(Request $request, Catalog $catalog, string $slug)
    {
        $id = $catalog->forSlug($slug)->value('provider_id');
        abort_unless($id, 404);
        $request->validate(['action' => 'required|in:follow,unfollow']);
        $key = ['user_id' => $request->user()->id, 'provider_id' => $id];
        $follow = $request->input('action') === 'follow';
        if ($follow) {
            DB::table('provider_follows')->insertOrIgnore($key);
        } else {
            DB::table('provider_follows')->where($key)->delete();
        }

        return $request->expectsJson() ? response()->json(['message' => $follow ? 'Following provider.' : 'Provider unfollowed.']) : back();
    }

    public function add(Request $request, Catalog $catalog, string $slug)
    {
        $id = $catalog->forSlug($slug)->value('id');
        abort_unless($id, 404);
        DB::table('saved_scholarships')->insertOrIgnore(['user_id' => $request->user()->id, 'scholarship_id' => $id]);

        return $request->expectsJson() ? response()->json(['message' => 'Scholarship saved.']) : redirect()->route('details', $slug);
    }

    public function remove(Request $request, int $id)
    {
        abort_if(config('discovery.directory_only'), 404);
        $request->validate(['confirm' => 'accepted']);
        DB::table('saved_scholarships')->where('user_id', $request->user()->id)->where('scholarship_id', $id)->delete();

        return $request->expectsJson() ? response()->json(['message' => 'Scholarship removed from Saved.']) : redirect()->route('saved');
    }
}
