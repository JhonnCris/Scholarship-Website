<?php

namespace App\Identity;

use App\Catalog\SavedSearches;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class StudentErasure
{
    public static function enabled(): bool
    {
        if (app()->environment('production')) {
            return config('app.release_enabled') === true && config('app.erasure_enabled') === true
                && ! config('database.monster_staging') && config('database.default') === 'pgsql';
        }

        return config('app.erasure_enabled') === true && app()->environment('testing')
            && in_array(DB::connection()->getDatabaseName(), ['iskolink_test', 'iskolink_erasure'], true);
    }

    private static function holds(): ?array
    {
        $raw = config('app.retention_holds');
        if ($raw === '') {
            return [];
        }
        if (! is_string($raw) || ! preg_match('/^[1-9][0-9]*(,[1-9][0-9]*)*$/D', $raw)) {
            return null;
        }

        return array_unique(explode(',', $raw));
    }

    public static function holdCount(): ?int
    {
        $holds = self::holds();

        return $holds === null ? null : count($holds);
    }

    public static function held(int $id): bool
    {
        $holds = self::holds();

        return $holds === null || in_array((string) $id, $holds, true);
    }

    public function complete(User $actor, int $request, string $password): void
    {
        $id = $actor->id;
        abort_unless(self::enabled() && Auth::id() === $id, 403);
        DB::transaction(function () use ($actor, $id, $request, $password) {
            $target = DB::table('users')->where('id', $id)->lockForUpdate()->first();
            abort_unless($target && $target->account_status === 'active' && $target->email_verified_at
                && $target->session_version === $actor->session_version && Hash::check($password, $target->password), 403);
            abort_if(self::held($id), 409, 'An exceptional retention hold applies.');
            $pending = DB::table('account_deletion_requests')->where(['id' => $request, 'user_id' => $id])->lockForUpdate()->first();
            abort_unless($pending && ! DB::table('deletion_outcomes')->where('request_id', $request)->exists(), 409);
            if (app()->environment('production')) {
                abort_unless(DB::table('audit_logs')->where(['entity_type' => 'account_deletion_requests',
                    'entity_id' => $request, 'action' => 'reviewed'])->where('actor_id', '<>', $id)->exists(), 409);
            }
            abort_unless($this->studentOnly($target), 409);
            StudyConsent::record($id, 'study_withdrawn');
            $this->erase($target);
            DB::table('deletion_outcomes')->insert(['request_id' => $request, 'actor_id' => $actor->id, 'outcome' => 'anonymized']);
            DB::table('audit_logs')->insert(['actor_id' => null, 'action' => 'anonymized', 'entity_type' => 'account_deletion_requests', 'entity_id' => 0, 'correlation' => (string) Str::uuid()]);
        }, 3);
    }

    // Provision-Invitations creates each synthetic slot once, with a maximum 14-day grant.
    public function expiredBeta(bool $apply): int
    {
        $db = config('database.connections.pgsql');
        $local = app()->environment('testing') && $db['host'] === '127.0.0.1' && $db['database'] === 'iskolink_test';
        $beta = app()->environment('integration') && config('database.monster_staging')
            && $db['host'] === 'db89573.public.databaseasp.net' && $db['database'] === 'db89573' && $db['sslmode'] === 'verify-full';
        abort_unless(app()->runningInConsole() && ($local || $beta) && ! $db['url']
            && config('database.default') === 'pgsql' && config('mail.default') === 'array'
            && DB::selectOne('select current_database() as name')->name === $db['database'], 403);

        return DB::transaction(function () use ($apply) {
            $count = 0;
            foreach (range(1, 5) as $number) {
                $slot = 'guest0'.$number;
                $target = DB::table('users')->where('email', BetaInvitation::email($slot))
                    ->where('name', 'Synthetic student 0'.$number)->whereNotNull('email_verified_at')
                    ->where('created_at', '<=', now()->subDays(14))->lockForUpdate()->first();
                if (! $target || self::held($target->id) || ! $this->studentOnly($target)
                    || DB::table('cache')->where('key', 'isko-beta-invite:'.$slot)->where('expiration', '>', time())->exists()) {
                    continue;
                }
                $count++;
                if ($apply) {
                    BetaInvitation::revoke($slot);
                    $this->erase($target);
                    DB::table('audit_logs')->insert(['actor_id' => null, 'action' => 'anonymized',
                        'entity_type' => 'expired_beta', 'entity_id' => $target->id, 'correlation' => (string) Str::uuid()]);
                }
            }

            return $count;
        }, 3);
    }

    private function studentOnly(object $target): bool
    {
        $id = $target->id;
        $roles = DB::table('role_user')->join('roles', 'roles.id', '=', 'role_id')->where('user_id', $id)->lockForUpdate()->pluck('name')->all();

        return $roles === ['student'] && ! DB::table('staff_factors')->where('user_id', $id)->exists()
            && ! DB::table('staff_invitations')->where('email', $target->email)->exists();
    }

    private function erase(object $target): void
    {
        $id = $target->id;
        $searches = DB::table('saved_searches')->where('user_id', $id)->select('id');
        foreach (SavedSearches::SETS as $set) {
            DB::table('saved_filter_'.$set)->whereIn('search_id', $searches)->delete();
        }
        $notifications = DB::table('notifications')->where('user_id', $id)->select('id');
        foreach (['notification_targets', 'digest_entries', 'mail_deliveries'] as $table) {
            DB::table($table)->whereIn('notification_id', $notifications)->delete();
        }
        $reports = DB::table('scholarship_reports')->where('reported_by', $id);
        DB::table('report_actions')->whereIn('report_id', (clone $reports)->select('id'))->update(['notes' => 'Content removed']);
        $reports->update(['details' => 'Content removed']);
        foreach (['sessions', 'daily_deliveries', 'notifications', 'saved_searches', 'provider_follows', 'personal_items',
            'requirement_checks', 'application_status_history', 'application_reminders', 'tracked_applications',
            'saved_scholarships', 'saved_provider_pages', 'provider_page_follows', 'private_requirements', 'private_applications', 'notification_preferences', 'student_profiles', 'role_user'] as $table) {
            DB::table($table)->where('user_id', $id)->delete();
        }
        DB::table('password_reset_tokens')->where('email', $target->email)->delete();
        // Immutable history references this key. Remove the identity and all login capability.
        DB::table('users')->where('id', $id)->update(['name' => 'Erased account', 'email' => Str::uuid().'@invalid.invalid',
            'account_status' => 'disabled', 'session_version' => DB::raw('session_version + 1'), 'password' => Hash::make(Str::random(64)),
            'email_verified_at' => null, 'remember_token' => null, 'last_login_at' => null, 'created_at' => null, 'updated_at' => null]);
    }
}
