<?php

namespace App\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Announcements
{
    public const TYPES = ['publication' => 'New verified scholarship', 'opened' => 'Applications now open', 'extension' => 'Deadline extended',
        'eligibility' => 'Eligibility changed', 'requirements' => 'Requirements changed', 'benefits' => 'Benefits changed',
        'closure' => 'Applications closed', 'withdrawal' => 'Scholarship withdrawn', 'unsafe' => 'Unsafe link reported',
        'removal' => 'Scholarship removed', 'update' => 'Scholarship update'];

    private const SAFETY = ['unsafe', 'removal', 'withdrawal'];

    public function __construct(private Catalog $catalog) {}

    public function record(int $revision, string $kind, int $occurrence = 1): void
    {
        DB::transaction(function () use ($revision, $kind, $occurrence) {
            if (! isset(self::TYPES[$kind])) {
                throw new \DomainException('Unsupported event.');
            }
            if (! in_array($kind, self::SAFETY, true) && ! $this->catalog->visible()->where('revision_id', $revision)->exists()) {
                throw new \DomainException('Only current verified revisions may be announced.');
            }
            $key = ['revision_id' => $revision, 'kind' => $kind, 'occurrence' => $occurrence];
            if (DB::table('scholarship_events')->insertOrIgnore($key)) {
                DB::table('event_dispatch')->insert(['event_id' => DB::table('scholarship_events')->where($key)->value('id')]);
            }
        });
    }

    private function event(int $id): object
    {
        return DB::table('scholarship_events as e')->join('scholarship_revisions as r', 'r.id', '=', 'e.revision_id')
            ->where('e.id', $id)->first(['e.*', 'r.scholarship_id']);
    }

    public function process(?int $eventId = null): void
    {
        DB::transaction(function () use ($eventId) {
            $job = DB::table('event_dispatch')->when($eventId, fn ($q) => $q->where('event_id', $eventId))->whereNull('completed_at')->orderBy('event_id')->lock('FOR UPDATE SKIP LOCKED')->first();
            if (! $job) {
                return;
            }
            $event = $this->event($job->event_id);
            if (! isset(self::TYPES[$event->kind])) {
                DB::table('event_dispatch')->where('event_id', $job->event_id)->update(['completed_at' => now('UTC')->toIso8601String()]);

                return;
            }
            $audience = DB::table('saved_scholarships')->select('user_id')->where('scholarship_id', $event->scholarship_id)
                ->union(DB::table('tracked_applications')->select('user_id')->where('scholarship_id', $event->scholarship_id)->whereNull('removed_at'));
            $provider = DB::table('scholarships as s')->join('scholarship_programs as g', 'g.id', '=', 's.program_id')->join('scholarship_providers as p', 'p.id', '=', 'g.provider_id')->where('s.id', $event->scholarship_id)->first(['p.id', 'p.registry_key']);
            $audience->union(DB::table('provider_follows')->select('user_id')->where('provider_id', $provider->id));
            $directory = ['official-owwa-xi-edsp2' => 'owwa', 'official-owwa-edsp' => 'owwa', 'official-sm-college' => 'sm-college', 'official-dost-undergrad' => 'dost-sei'];
            if (isset($directory[$provider->registry_key])) {
                $audience->union(DB::table('provider_page_follows')->select('user_id')->where('page_key', $directory[$provider->registry_key]));
            }
            $users = DB::table('users')->where('id', '>', $job->last_user_id)->whereIn('id', $audience)->whereNotNull('email_verified_at')
                ->where('account_status', 'active')->where('created_at', '<=', $event->recorded_at)
                ->whereExists(fn ($q) => $q->from('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
                    ->whereColumn('role_user.user_id', 'users.id')->where('roles.name', 'student'))
                ->orderBy('id')->limit(50)->sharedLock()->pluck('id');
            $item = $this->catalog->visible()->where('revision_id', $event->revision_id)->first();
            foreach ($users as $user) {
                $this->deliver($event, $item, $user);
            }
            DB::table('event_dispatch')->where('event_id', $job->event_id)->update([
                'last_user_id' => $users->last() ?? $job->last_user_id, 'completed_at' => $users->count() < 50 ? now('UTC')->toIso8601String() : null]);
        }, 3);
    }

    private function deliver(object $event, ?object $item, int $user): void
    {
        $type = $event->kind;
        if (in_array($type, ['publication', 'opened'], true) && $item?->availability === 'closed') {
            return;
        }
        $key = ['user_id' => $user, 'scholarship_id' => $event->scholarship_id];
        $safety = in_array($type, self::SAFETY, true);
        $preferences = DB::table('notification_preferences')->where('user_id', $user)->first();
        if (! $safety && (! $item || ($preferences && ! $preferences->in_app_enabled))) {
            return;
        }
        if (! $safety && (! ($preferences->changes_enabled ?? true) || ($preferences->cadence ?? 'immediate') !== 'immediate')) {
            return;
        }
        if ($type === 'publication' && $item?->availability === 'closed') {
            return;
        }
        $id = (string) Str::uuid();
        $now = now('UTC')->toIso8601String();
        if (DB::table('notifications')->insertOrIgnore(['user_id' => $user, 'id' => $id, 'type' => $type, 'data' => '{}',
            'deduplication_key' => 'event:'.$event->id, 'created_at' => $now, 'updated_at' => $now])) {
            DB::table('notification_targets')->insert(['notification_id' => $id, 'scholarship_id' => $event->scholarship_id]);
        }
    }
}
