<?php

namespace App\Http\Controllers;

use App\Catalog\Announcements;
use App\Catalog\Catalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class InboxController extends Controller
{
    public function index(Request $request, Catalog $catalog)
    {
        $mine = DB::table('notifications as n')->where('n.user_id', $request->user()->id);
        abort_if($request->has('digest'), 404);
        $count = (clone $mine)->whereNull('n.read_at')->count();
        $types = Announcements::TYPES + ['activity' => 'Application reminder', 'deadline' => 'Deadline reminder', 'publication' => 'New scholarship', 'update' => 'Scholarship update', 'safety' => 'Safety notice'];
        $filter = $request->query('category');
        if ($filter !== null) {
            abort_unless(is_string($filter) && isset($types[$filter]), 422);
            $mine->where('n.type', $filter);
        }
        $items = $mine->leftJoin('notification_targets as target', 'target.notification_id', '=', 'n.id')
            ->leftJoinSub($catalog->visible(), 'entry', 'entry.id', '=', 'target.scholarship_id')
            ->orderByDesc('n.created_at')->orderByDesc('n.id')
            ->simplePaginate(15, ['n.id', 'n.deduplication_key', 'n.type', 'n.created_at', 'n.read_at', 'entry.title', 'entry.slug', 'entry.id as scholarship_id'])->appends(['category' => $filter]);

        return response()->view('inbox', compact('items', 'count', 'types', 'filter'))->header('Cache-Control', 'private, no-store');
    }

    public function mark(Request $request)
    {
        $input = $request->validate(['id' => 'required_unless:state,all|uuid', 'state' => 'required|in:read,unread,all']);
        $q = DB::table('notifications')->where('user_id', $request->user()->id);
        if ($input['state'] === 'all') {
            $q->whereNull('read_at');
        } else {
            $q->where('id', $input['id']);
        }
        $updated = $q->update(['read_at' => $input['state'] === 'unread' ? null : now('UTC')->toIso8601String()]);
        abort_if(! $updated && $input['state'] !== 'all', 404);

        return redirect()->route('inbox');
    }
}
