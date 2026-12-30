<?php

namespace App\Identity;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class PrivacyRecovery
{
    public static function review(): array
    {
        return [
            'retention_holds' => StudentErasure::holdCount(),
            'expired_resets' => DB::table('password_reset_tokens')->where('created_at', '<', now()->subMinutes(config('auth.passwords.users.expire')))->count(),
            'expired_sessions' => DB::table('sessions')->where('last_activity', '<', now()->subMinutes((int) config('session.lifetime'))->timestamp)->count(),
            'inactive' => DB::table('users')->where('account_status', 'active')->whereRaw('COALESCE(last_login_at,created_at) <= ?', [now()->subMonthsNoOverflow(12)])->count(),
            'security_review' => DB::table('staff_events')->where('occurred_at', '<=', now()->subDays(90))->count(),
            'pending_30_days' => DB::table('account_deletion_requests as d')->where('requested_at', '<=', now()->subDays(30))->whereNotExists(fn ($q) => $q->from('deletion_outcomes')->whereColumn('request_id', 'd.id'))->count(),
            'unconfirmed' => DB::table('role_user')->join('roles', 'role_id', '=', 'roles.id')->where('name', 'student')->whereNotExists(fn ($q) => $q->from('privacy_decisions as p')->whereColumn('p.user_id', 'role_user.user_id')->where('decision', 'adult_terms')->whereIn('version', [StudyConsent::VERSION, StudyConsent::BETA_VERSION]))->count(),
        ];
    }

    // An off-host custodian must pin the most recent digest for this database lineage.
    public static function seal(): string
    {
        $quarantine = DB::table('account_deletion_requests as d')->join('deletion_outcomes as o', 'o.request_id', '=', 'd.id')->where('o.outcome', 'anonymized')->selectRaw('user_id, true as erased');
        $quarantine->union(DB::table('audit_logs')->where(['action' => 'anonymized', 'entity_type' => 'expired_beta'])
            ->selectRaw('entity_id as user_id, true as erased'));
        // Include all withdrawals. A later grant never reauthorizes an old restored profile.
        $records = DB::table('privacy_decisions')->where('decision', 'study_withdrawn')->selectRaw('user_id, false as erased')->union($quarantine)->get();

        return Crypt::encryptString(json_encode(['v' => 1, 'records' => $records], JSON_THROW_ON_ERROR));
    }

    public static function apply(string $sealed, string $digest): void
    {
        if (! hash_equals(hash('sha256', $sealed), $digest)) {
            throw new RuntimeException('Recovery evidence mismatch');
        }
        $manifest = json_decode(Crypt::decryptString($sealed), true, flags: JSON_THROW_ON_ERROR);
        if ($manifest['v'] !== 1 || ! is_array($manifest['records'])) {
            throw new RuntimeException('Unsupported recovery evidence');
        }
        DB::transaction(function () use ($manifest) {
            foreach ($manifest['records'] as $row) {
                $id = $row['user_id'];
                $user = DB::table('users')->where('id', $id)->lockForUpdate()->first();
                if (! $user) {
                    continue;
                }
                if (DB::table('student_profiles')->where('user_id', $id)->delete()) {
                    StudyConsent::record($id, 'study_withdrawn');
                }
                if ($row['erased']) {
                    DB::table('users')->where('id', $id)->update(['account_status' => 'disabled', 'session_version' => DB::raw('session_version+1'), 'remember_token' => null]);
                    DB::table('sessions')->where('user_id', $id)->delete();
                    DB::table('password_reset_tokens')->where('email', $user->email)->delete();
                }
            }
        });
    }
}
