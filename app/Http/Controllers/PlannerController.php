<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Catalog\Reminders;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PlannerController extends Controller
{
    public function __construct(private Catalog $catalog, private Reminders $reminders) {}

    private function key(Request $request, int $id): array
    {
        $key = ['user_id' => $request->user()->id, 'scholarship_id' => $id];
        $q = DB::table('tracked_applications')->where($key);
        if ($request->isMethod('post')) {
            $q->lockForUpdate();
        }
        abort_unless($q->first(), 404);

        return $key;
    }

    public function show(Request $request, int $id)
    {
        $key = $this->key($request, $id);
        $item = $this->catalog->visible()->where('id', $id)->first();
        $official = $item ? DB::table('revision_requirements as r')->where('r.revision_id', $item->revision_id)
            ->leftJoin('requirement_checks as c', fn ($j) => $j->on('r.revision_id', '=', 'c.revision_id')->on('r.requirement', '=', 'c.requirement')->where('c.user_id', $key['user_id']))
            ->orderBy('r.requirement')->get(['r.requirement as label', 'c.completed_at']) : collect();
        if ($item && $item->revision_number > 1) {
            $previous = DB::table('revision_requirements as previous')->join('scholarship_revisions as rev', 'rev.id', '=', 'previous.revision_id')->where('rev.scholarship_id', $id)->where('rev.revision_number', $item->revision_number - 1)->pluck('previous.requirement');
            foreach ($official as $entry) {
                $entry->changed = ! $previous->containsStrict($entry->label);
            }
        }
        $pending = $this->reminders->pending()->where($key)->get();
        $all = $official;

        return response()->view('planner', compact('id', 'item', 'official', 'pending', 'all'))->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $id)
    {
        $data = $request->validate(['action' => 'required|in:official,schedule,cancel',
            'label' => 'required_if:action,official|string', 'done' => 'required_if:action,official|boolean',
            'revision' => 'required_if:action,official|integer', 'type' => 'required_if:action,schedule|in:deadline',
            'when' => 'required_if:action,schedule|date_format:Y-m-d\TH:i', 'reminder' => 'required_if:action,cancel|integer']);
        DB::transaction(function () use ($data, $request, $id) {
            $key = $this->key($request, $id);
            $a = $data['action'];
            $now = now('UTC')->toIso8601String();
            if ($a === 'cancel') {
                $this->reminders->pending()->where($key)->where('id', $data['reminder'])->update(['cancelled_at' => $now, 'reason' => 'Cancelled']);

                return;
            }
            $item = $this->catalog->visible()->where('id', $id)->first();
            abort_unless($item, 404);
            if ($a === 'schedule') {
                $time = Carbon::parse($data['when'], 'Asia/Manila');
                if (! $time->isFuture() || ! $this->reminders->allowed($item, $time, $data['type'])) {
                    throw ValidationException::withMessages(['when' => 'Choose a future time before the current deadline.']);
                }
                $key += ['reminder_type' => $data['type']];
                $instant = $time->utc()->toIso8601String();
                $this->reminders->pending()->where($key)->where('scheduled_at', '<>', $instant)->update(['cancelled_at' => $now, 'reason' => 'Replaced']);
                DB::table('application_reminders')->upsert([$key + ['scheduled_at' => $instant, 'cancelled_at' => null, 'reason' => null]], array_merge(array_keys($key), ['scheduled_at']), ['cancelled_at', 'reason']);

                return;
            }
            if ($a === 'official') {
                abort_unless($item->revision_id === $request->integer('revision'), 409);
                $check = ['revision_id' => $item->revision_id, 'requirement' => $data['label']];
                abort_unless(DB::table('revision_requirements')->where($check)->exists(), 404);
                $check += ['user_id' => $key['user_id']];
                if ($data['done']) {
                    DB::table('requirement_checks')->insertOrIgnore($check);
                } else {
                    DB::table('requirement_checks')->where($check)->delete();
                }

                return;
            }
        });

        return redirect()->route('planner', $id)->with('scheduled', $data['action'] === 'schedule');
    }
}
