<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Catalog\SavedSearches;
use App\Identity\StudentErasure;
use App\Identity\StudyConsent;
use App\Operations;
use App\VisitorPresence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class OperationsController extends Controller
{
    public function export(Request $request, SavedSearches $searches)
    {
        $request->validate(['current_password' => 'required|string|current_password']);
        $student = $request->user();
        $id = $student->id;
        $data = ['account' => $student->only('name', 'email'), 'searches' => $searches->configurations($id)->values()];
        foreach (['privacy_decisions', 'student_profiles', 'notification_preferences', 'saved_scholarships', 'saved_provider_pages', 'provider_page_follows', 'private_applications', 'private_requirements', 'tracked_applications', 'application_status_history', 'personal_items', 'provider_follows', 'application_reminders', 'requirement_checks', 'notifications', 'daily_deliveries', 'account_deletion_requests'] as $table) {
            $data[$table] = DB::table($table)->where('user_id', $id)->get();
        }

        $data['reports'] = DB::table('scholarship_reports')->where('reported_by', $id)->get();
        $data['outcomes'] = DB::table('deletion_outcomes')->whereIn('request_id', $data['account_deletion_requests']->pluck('id'))->get(['request_id', 'processed_at', 'outcome']);
        foreach (['notification_targets', 'digest_entries', 'mail_deliveries'] as $table) {
            $data[$table] = DB::table($table)->whereIn('notification_id', $data['notifications']->pluck('id'))->get();
        }

        return response()->json($data, 200, ['Cache-Control' => 'private, no-store', 'Content-Disposition' => 'attachment; filename="iskolink-data.json"', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function privacy(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|string|current_password', 'confirm' => 'accepted', 'action' => 'required|in:request,cancel,erase', 'request_id' => 'required_if:action,erase|integer|min:1', 'final_consent' => 'accepted_if:action,erase']);
        if ($data['action'] === 'erase') {
            app(StudentErasure::class)->complete($request->user(), $data['request_id'], $data['current_password']);
            $request->user()->setRememberToken(null);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Your account was erased.');
        }
        $user = $request->user()->id;
        DB::transaction(function () use ($user, $data) {
            DB::table('users')->where('id', $user)->lockForUpdate()->sole();
            $existing = DB::table('account_deletion_requests as d')->where('user_id', $user)->whereNotExists(fn ($q) => $q->from('deletion_outcomes')->whereColumn('request_id', 'd.id'))->first();
            if ($data['action'] === 'request' && ! $existing) {
                $id = DB::table('account_deletion_requests')->insertGetId(['user_id' => $user]);
                Operations::log('requested', 'account_deletion_requests', $id);
            }
            if ($data['action'] === 'cancel' && $existing) {
                DB::table('deletion_outcomes')->insert(['request_id' => $existing->id, 'actor_id' => $user, 'outcome' => 'cancelled']);
                Operations::log('cancelled', 'account_deletion_requests', $existing->id);
            }
        });

        return redirect()->route('privacy')->with('privacy_status', $data['action']);
    }

    public function privacyPage(Request $request)
    {
        $pending = DB::table('account_deletion_requests as d')->where('user_id', $request->user()->id)->whereNotExists(fn ($q) => $q->from('deletion_outcomes')->whereColumn('request_id', 'd.id'))->value('d.id');

        $matching = StudyConsent::profile($request->user()->id) !== null;
        $hasStudy = DB::table('student_profiles')->where('user_id', $request->user()->id)->exists();
        $reviewed = $pending && DB::table('audit_logs')->where(['entity_type' => 'account_deletion_requests', 'entity_id' => $pending, 'action' => 'reviewed'])->exists();

        return response()->view('privacy', compact('pending', 'matching', 'hasStudy', 'reviewed'))->header('Cache-Control', 'private, no-store');
    }

    public function visitors(Request $request)
    {
        abort_unless($request->user()->hasPermission('view-health'), 403);
        $updated = now('Asia/Manila');
        $today = $updated->copy()->startOfDay();
        $dates = collect(range(0, 6))->map(fn ($i) => $today->copy()->subDays($i));
        $counts = Cache::many($dates->flatMap(fn ($date) => [
            "traffic:{$date->toDateString()}:visits", "traffic:{$date->toDateString()}:views",
        ])->all());
        $days = $dates->map(function ($date) use ($counts) {
            $key = 'traffic:'.$date->toDateString();

            return ['date' => $date->format('D, M j'), 'visits' => $counts[$key.':visits'], 'views' => $counts[$key.':views']];
        });

        $active = VisitorPresence::count();

        $asOf = $updated->format('M j, Y · g:i:s A');
        $traffic = compact('days', 'active', 'asOf');
        $response = $request->routeIs('visitors.active')
            ? response()->json($traffic)
            : response()->view('visitors', $traffic);

        return $response->header('Cache-Control', 'private, no-store');
    }

    public function dashboard(Request $request, Catalog $catalog)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('investigate'), 403);
        $metrics = [];
        $audit = collect();
        $controls = [];
        if ($user->hasPermission('view-health')) {
            $metrics = ['Scheduler signal' => cache('operations:scheduler') ? 'Recent' : 'Missing',
                'Privacy review' => cache('privacy:last-review')['at'] ?? 'Missing',
                'Retention holds' => StudentErasure::holdCount() ?? 'Invalid configuration — erasure blocked',
                'Database queue signal' => config('queue.default') === 'database' ? (cache('operations:queue') ? 'Recent' : 'Missing') : 'Unavailable',
                ...(config('discovery.official') && ! config('discovery.directory_only') ? [
                    'Official provider pages' => count(config('provider_pages')),
                    'Verified listings' => $catalog->visible()->count(),
                    'Scholarship collection' => 'Admin review only',
                ] : (config('discovery.directory_only') ? [
                    'Official provider pages' => count(config('provider_pages')),
                    'Scholarship collection' => 'Disabled',
                ] : [
                    'Visible scholarships' => $catalog->visible()->count(),
                    'Approved unexpired sources' => DB::table('scholarship_sources')->where('approval', 'approved')->where('valid_until', '>', now('UTC')->toIso8601String())->count(),
                    'Paused after repeated failures' => DB::table('scan_schedule')->where('failures', '>=', 3)->count(),
                    'Last successful collection (UTC)' => DB::table('source_collection_runs')->whereIn('outcome', ['review', 'duplicate'])->selectRaw("to_char(max(completed_at) AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') as last")->first()->last ?? 'No successful runs',
                    'Failed scans' => DB::table('source_collection_runs')->where('outcome', 'failed')->count(),
                ])),
                'Pending dispatches' => DB::table('event_dispatch')->whereNull('completed_at')->count(),
                'Failed mail deliveries' => DB::table('mail_deliveries')->where('outcome', 'failed')->count(),
                'Overdue mail attempts' => DB::table('mail_deliveries')->whereNull('finished_at')->where('next_attempt', '<', now()->subMinutes(10))->count(),
                'Open blocking findings' => DB::table('scholarship_risk_findings')->where('severity', 'blocking')->whereNull('resolved_at')->count(),
                'Queue backlog' => DB::table('jobs')->count(), 'Failed jobs' => DB::table('failed_jobs')->count()];
        }
        if ($user->hasPermission('control-emergency')) {
            foreach (['collection', 'publication', 'outbound'] as $scope) {
                $controls[$scope] = Operations::paused($scope);
            }
        }
        if ($user->hasPermission('read-critical-audit')) {
            $audit = DB::table('audit_logs')->orderByDesc('id')->limit(30)->get();
        }

        return response()->view('operations', compact('metrics', 'controls', 'audit'))->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(['action' => 'required|in:pause,resume',
            'notes' => 'required|string|min:10|max:1500', 'confirm' => 'accepted',
            'scope' => 'required_if:action,pause,resume|in:collection,publication,outbound']);
        DB::transaction(function () use ($user, $data) {
            $a = $data['action'];
            if (in_array($a, ['pause', 'resume'], true)) {
                abort_unless($user->hasPermission('control-emergency'), 403);
                $scope = $data['scope'];
                DB::select('select pg_advisory_xact_lock(7318,hashtext(?))', [$scope]);
                $id = DB::table('operational_controls')->insertGetId(['scope' => $scope, 'paused' => $a === 'pause', 'actor_id' => $user->id, 'reason' => $data['notes']]);
                Operations::log($a, 'operational_controls', $id);
            }
        });

        return redirect()->route('operations')->with('status', 'Decision recorded.');
    }
}
