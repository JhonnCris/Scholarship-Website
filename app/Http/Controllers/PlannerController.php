<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Trust\ExactDestination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PlannerController extends Controller
{
    public const STATES = ['interested' => 'Interested', 'preparing' => 'Preparing requirements', 'submitted' => 'Submitted',
        'awaiting' => 'Under review', 'accepted' => 'Accepted', 'not_selected' => 'Rejected', 'withdrawn' => 'Withdrawn'];

    private function fields(Request $request, bool $private): array
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(self::STATES))],
            'applied_on' => 'nullable|date_format:Y-m-d|before_or_equal:'.now('Asia/Manila')->toDateString(),
            'notes' => 'nullable|string|max:2000', 'reminder_days' => 'nullable|integer|in:0,1,3,7',
        ] + ($private ? ['title' => 'required|string|max:180', 'provider' => 'required|string|max:150',
            'deadline' => 'nullable|date_format:Y-m-d', 'source_url' => 'nullable|string|max:1000'] : []));
        if ($url = $data['source_url'] ?? null) {
            if (! app(ExactDestination::class)->permits($url, strtolower((string) parse_url($url, PHP_URL_HOST)), $url)) {
                throw ValidationException::withMessages(['source_url' => 'Enter an exact HTTPS page address or leave it blank.']);
            }
        }
        if ($private && isset($data['reminder_days']) && empty($data['deadline'])) {
            throw ValidationException::withMessages(['deadline' => 'Set a deadline before choosing a reminder.']);
        }

        return $data;
    }

    public function create(Request $request)
    {
        $key = $request->validate(['token' => 'required|uuid']);
        DB::table('private_applications')->insertOrIgnore(['user_id' => $request->user()->id] + $key + $this->fields($request, true));

        return $this->done($request, 'Private scholarship added.');
    }

    public function track(Request $request, Catalog $catalog, string $slug)
    {
        $item = $catalog->forSlug($slug)->first();
        abort_unless($item && in_array($item->availability, ['open', 'upcoming']), 404);
        $key = ['user_id' => $request->user()->id, 'scholarship_id' => $item->id];
        DB::transaction(function () use ($key) {
            DB::table('tracked_applications')->insertOrIgnore($key);
            DB::table('tracked_applications')->where($key)->whereNotNull('removed_at')->update(['removed_at' => null, 'updated_at' => DB::raw('clock_timestamp()')]);
        });

        return $this->done($request, 'Added to your personal tracker.');
    }

    private function records(int $user, Catalog $catalog)
    {
        $last = DB::table('application_status_history as h')->select('status')->whereColumn('h.user_id', 't.user_id')
            ->whereColumn('h.scholarship_id', 't.scholarship_id')->orderByDesc('id')->limit(1);
        $public = DB::table('tracked_applications as t')->joinSub($catalog->visible(), 's', 's.id', '=', 't.scholarship_id')
            ->where('t.user_id', $user)->whereNull('t.removed_at')
            ->select('t.*', 's.title', 's.slug', 's.provider', 's.deadline', 's.availability', 's.revision_id')
            ->selectSub($last, 'status')->get();
        $personal = DB::table('private_applications')->where('user_id', $user)->get();

        return $public->concat($personal)->map(function ($row) {
            $row->private = isset($row->token);
            $row->key = $row->token ?? (string) $row->scholarship_id;
            $row->status ??= 'interested';
            $row->updated_at ??= $row->started_at;
            $row->stamp = hash('sha256', $row->updated_at.'|'.($row->revision_id ?? ''));
            $row->active = in_array($row->status, ['interested', 'preparing'], true)
                && ($row->private || $row->availability === 'open') && $row->deadline && $row->deadline >= now('Asia/Manila')->toDateString();

            return $row;
        });
    }

    public function reminders(int $user, Catalog $catalog)
    {
        return $this->records($user, $catalog)->filter(fn ($r) => $r->active && $r->reminder_days !== null
            && $r->deadline <= now('Asia/Manila')->addDays($r->reminder_days)->toDateString())->sortBy('deadline');
    }

    public function index(Request $request, Catalog $catalog)
    {
        $user = $request->user()->id;
        $filters = $request->validate(['status' => ['nullable', Rule::in(array_keys(self::STATES))],
            'sort' => 'nullable|in:updated,deadline,title,status,applied_on', 'q' => 'nullable|string|max:120', 'record' => 'nullable|string|max:36', 'page' => 'nullable|integer|min:1|max:10000']);
        $all = $this->records($user, $catalog);
        $counts = $all->countBy('status');
        $counts['all'] = $all->count();
        $counts['soon'] = $all->filter(fn ($r) => $r->active && $r->deadline <= now('Asia/Manila')->addDays(7)->toDateString())->count();
        $sort = $filters['sort'] ?? 'updated';
        $term = mb_strtolower($filters['q'] ?? '');
        $results = $all->filter(fn ($r) => (empty($filters['status']) || $r->status === $filters['status'])
            && str_contains(mb_strtolower($r->title.' '.$r->provider), $term))
            ->sortBy(fn ($r) => $sort === 'status' ? self::STATES[$r->status] : mb_strtolower($r->$sort ?? '~~~~'), $sort === 'title' ? SORT_NATURAL : SORT_STRING, $sort === 'updated');
        $page = (int) ($filters['page'] ?? 1);
        if (isset($filters['record']) && ! isset($filters['page'])) {
            $index = $results->values()->search(fn ($record) => $record->key === $filters['record']);
            if ($index !== false) {
                $page = 1 + intdiv($index, 25);
            }
        }
        $items = $results->forPage($page, 25);
        $more = $results->count() > $page * 25;
        $custom = DB::table('personal_items')->where('user_id', $user)->whereIn('scholarship_id', $items->pluck('scholarship_id')->filter())->orderBy('label')->get()->groupBy('scholarship_id');
        $personal = DB::table('private_requirements')->where('user_id', $user)->whereIn('token', $items->pluck('token')->filter())->orderBy('label')->get()->groupBy('token');
        $requirements = DB::table('revision_requirements as r')->leftJoin('requirement_checks as c', fn ($j) => $j->on('c.revision_id', '=', 'r.revision_id')
            ->on('c.requirement', '=', 'r.requirement')->where('c.user_id', '=', $user))->whereIn('r.revision_id', $items->pluck('revision_id')->filter())
            ->orderBy('r.requirement')->get(['r.revision_id', 'r.requirement as label', 'c.completed_at'])->groupBy('revision_id');
        foreach ($items as $item) {
            $item->own = ($item->private ? $personal : $custom)->get($item->key, collect());
            $item->required = $requirements->get($item->revision_id ?? 0, collect());
            $item->total = $item->own->count() + $item->required->count();
            $item->completed = $item->own->concat($item->required)->whereNotNull('completed_at')->count();
        }
        $states = self::STATES;

        return response()->view('planner', compact('items', 'counts', 'filters', 'page', 'more', 'states'))->header('Cache-Control', 'private, no-store');
    }

    public function change(Request $request, string $key, Catalog $catalog)
    {
        $private = Str::isUuid($key);
        abort_unless($private || (ctype_digit($key) && strlen($key) <= 18), 404);
        $user = $request->user()->id;
        $owner = ['user_id' => $user, ($private ? 'token' : 'scholarship_id') => $key];
        $request->validate(['action' => 'required|in:edit,remove,add,rename,delete,toggle,requirement', 'stamp' => 'required|string|size:64']);
        $action = $request->input('action');
        DB::transaction(function () use ($private, $owner, $action, $request, $catalog, $key, $user) {
            $query = DB::table($private ? 'private_applications' : 'tracked_applications')->where($owner);
            if (! $private) {
                $query->whereNull('removed_at');
            }
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless($row, 404);
            $listing = $private ? null : $catalog->visible()->where('id', $key)->first();
            abort_unless($private || $listing, 404);
            abort_unless(hash_equals(hash('sha256', ($row->updated_at ?? $row->started_at).'|'.($listing->revision_id ?? '')), $request->input('stamp')), 409);
            $changes = ['updated_at' => DB::raw('clock_timestamp()')];
            if ($action === 'remove') {
                $request->validate(['confirm' => 'accepted']);
                if ($private) {
                    $query->delete();

                    return;
                }
                $changes += ['removed_at' => DB::raw('clock_timestamp()'), 'reminder_days' => null];
            } elseif ($action === 'edit') {
                $data = $this->fields($request, $private);
                if (! $private) {
                    $last = DB::table('application_status_history')->where($owner)->orderByDesc('id')->value('status') ?? 'interested';
                    if ($last !== $data['status']) {
                        DB::table('application_status_history')->insert($owner + ['status' => $data['status']]);
                    }
                    unset($data['status']);
                }
                $changes += $data;
            } elseif ($action === 'requirement') {
                abort_if($private, 404);
                $request->validate(['label' => 'required|string', 'done' => 'required|boolean']);
                $match = ['revision_id' => $listing->revision_id, 'requirement' => $request->input('label')];
                abort_unless(DB::table('revision_requirements')->where($match)->exists(), 404);
                $match += ['user_id' => $user];
                if ($request->boolean('done')) {
                    DB::table('requirement_checks')->insertOrIgnore($match);
                } else {
                    DB::table('requirement_checks')->where($match)->delete();
                }
            } else {
                $data = $request->validate(['label' => 'required|string|max:120', 'replacement' => 'nullable|required_if:action,rename|string|max:120', 'done' => 'required_if:action,toggle|boolean']);
                $table = $private ? 'private_requirements' : 'personal_items';
                $task = DB::table($table)->where($owner + ['label' => $data['label']]);
                if ($action !== 'add') {
                    abort_unless($task->exists(), 404);
                }
                if (in_array($action, ['add', 'rename']) && DB::table($table)->where($owner + ['label' => $data['replacement'] ?? $data['label']])->exists()) {
                    throw ValidationException::withMessages(['label' => 'That requirement already exists.']);
                }
                match ($action) {
                    'add' => DB::table($table)->insert($owner + ['label' => $data['label']]),
                    'delete' => $task->delete(),
                    'rename' => $task->update(['label' => $data['replacement']]),
                    'toggle' => $task->update(['completed_at' => $request->boolean('done') ? DB::raw('clock_timestamp()') : null]),
                };
            }
            $query->update($changes);
        }, 3);

        return $this->done($request, match ($action) {
            'edit' => 'Application saved.','remove' => 'Removed from tracker.',default => 'Checklist updated.'
        });
    }

    private function done(Request $request, string $message)
    {
        return $request->expectsJson() ? response()->json(['message' => $message]) : redirect()->route('tracker')->with('status', $message);
    }
}
