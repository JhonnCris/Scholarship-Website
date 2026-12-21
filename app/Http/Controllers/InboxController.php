<?php

namespace App\Http\Controllers;

use App\Catalog\Announcements;
use App\Catalog\Catalog;
use App\Discovery\ReviewAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class InboxController extends Controller
{
    private function notices(Request $request)
    {
        $query = DB::table('notifications as n')->where('n.user_id', $request->user()->id)->whereNotIn('n.type', ['activity', 'deadline', ReviewAlerts::TYPE]);
        if (config('discovery.directory_only') || config('discovery.official')) {
            $query->whereNotExists(fn ($q) => $q->from('notification_targets as target')
                ->join('scholarships as s', 's.id', '=', 'target.scholarship_id')
                ->join('scholarship_programs as g', 'g.id', '=', 's.program_id')
                ->join('scholarship_providers as p', 'p.id', '=', 'g.provider_id')
                ->whereColumn('target.notification_id', 'n.id')->where('p.name', 'like', 'DEMO · %'));
        }

        return $query;
    }

    public function index(Request $request, Catalog $catalog)
    {
        $mine = $this->notices($request);
        abort_if($request->has('digest'), 404);
        $count = (clone $mine)->whereNull('n.read_at')->count();
        $types = Announcements::TYPES + ['publication' => 'New scholarship', 'update' => 'Scholarship update', 'safety' => 'Safety notice'];
        $filter = $request->query('category');
        if ($filter !== null) {
            abort_unless(is_string($filter) && isset($types[$filter]), 422);
            $mine->where('n.type', $filter);
        }
        $items = $mine->leftJoin('notification_targets as target', 'target.notification_id', '=', 'n.id')
            ->leftJoinSub($catalog->visible(), 'entry', 'entry.id', '=', 'target.scholarship_id')
            ->orderByDesc('n.created_at')->orderByDesc('n.id')
            ->simplePaginate(15, ['n.id', 'n.deduplication_key', 'n.type', 'n.created_at', 'n.read_at', 'entry.title', 'entry.slug', 'entry.id as scholarship_id'])->appends(['category' => $filter]);

        $reminders = app(PlannerController::class)->reminders($request->user()->id, $catalog);

        $settings = DB::table('notification_preferences')->where('user_id', $request->user()->id)->first();
        $updates = ! $settings || ($settings->in_app_enabled && $settings->changes_enabled && $settings->cadence === 'immediate');

        return response()->view('inbox', compact('reminders', 'items', 'count', 'types', 'filter', 'updates'))->header('Cache-Control', 'private, no-store');
    }

    public function preferences(Request $request)
    {
        $request->validate(['updates' => 'required|boolean']);
        $enabled = $request->boolean('updates');
        $values = ['changes_enabled' => $enabled, 'updated_at' => now()];
        if ($enabled) {
            $values += ['in_app_enabled' => true, 'cadence' => 'immediate'];
        }
        DB::table('notification_preferences')->updateOrInsert(['user_id' => $request->user()->id], $values);

        return redirect()->route('inbox')->with('preference_status', 'Notification preferences saved.');
    }

    public function mark(Request $request)
    {
        $input = $request->validate(['id' => 'required_unless:state,all|uuid', 'state' => 'required|in:read,unread,all']);
        $q = $this->notices($request);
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
