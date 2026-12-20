<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class LibraryController extends Controller
{
    public const STATUSES = ['preparing' => 'Preparing application', 'submitted' => 'Submitted externally',
        'awaiting' => 'Awaiting decision', 'accepted' => 'Accepted', 'not_selected' => 'Not selected', 'withdrawn' => 'Withdrawn'];

    public function index(Request $request, Catalog $catalog)
    {
        $tracking = $request->routeIs('tracker');
        $table = $tracking ? 'tracked_applications' : 'saved_scholarships';
        $rows = DB::table("$table as mine")->where('mine.user_id', $request->user()->id)
            ->leftJoinSub($catalog->visible(), 'entry', 'entry.id', '=', 'mine.scholarship_id')
            ->select('mine.scholarship_id as id', 'entry.slug', 'entry.title', 'entry.provider', 'entry.deadline', 'entry.availability');
        if ($tracking) {
            $rows->selectSub(DB::table('application_status_history')->select('status')
                ->whereColumn('user_id', 'mine.user_id')->whereColumn('scholarship_id', 'mine.scholarship_id')
                ->orderByDesc('id')->limit(1), 'status');
        } else {
            $rows->whereNotNull('entry.id')->selectSub(DB::table('tracked_applications')->selectRaw('1')
                ->whereColumn('user_id', 'mine.user_id')->whereColumn('scholarship_id', 'mine.scholarship_id'), 'tracked');
        }
        $page = (int) ($catalog->validate($request->only('page'))['page'] ?? 1);
        $items = $rows->orderByDesc($tracking ? 'started_at' : 'saved_at')->orderByDesc('mine.scholarship_id')->simplePaginate(10, ['*'], 'page', $page);

        return response()->view('library', compact('items', 'tracking') + ['statuses' => self::STATUSES])->header('Cache-Control', 'private, no-store');
    }

    public function add(Request $request, Catalog $catalog, string $slug)
    {
        $tracking = $request->routeIs('track');
        $created = DB::transaction(function () use ($request, $catalog, $slug, $tracking) {
            $id = $catalog->forSlug($slug)->value('id');
            abort_unless($id, 404);
            $key = ['user_id' => $request->user()->id, 'scholarship_id' => $id];
            $inserted = DB::table($tracking ? 'tracked_applications' : 'saved_scholarships')->insertOrIgnore($key);
            if ($tracking && $inserted) {
                DB::table('application_status_history')->insert($key + ['status' => 'preparing']);
            }

            return $inserted;
        });

        return $tracking ? redirect()->route('tracker')->with('added', (bool) $created) : redirect()->route('details', $slug);
    }

    public function remove(Request $request, int $id)
    {
        $request->validate(['confirm' => 'accepted']);
        DB::table('saved_scholarships')->where('user_id', $request->user()->id)->where('scholarship_id', $id)->delete();

        return redirect()->route('saved');
    }

    public function update(Request $request, int $id)
    {
        $status = $request->validate(['status' => ['required', Rule::in(array_keys(self::STATUSES))]])['status'];
        $key = ['user_id' => $request->user()->id, 'scholarship_id' => $id];
        DB::transaction(function () use ($key, $status) {
            abort_unless(DB::table('tracked_applications')->where($key)->lockForUpdate()->first(), 404);
            if (DB::table('application_status_history')->where($key)->orderByDesc('id')->value('status') !== $status) {
                DB::table('application_status_history')->insert($key + ['status' => $status]);
            }
        });

        return redirect()->route('tracker');
    }
}
