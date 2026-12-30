<?php

namespace App\Identity;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class StudyConsent
{
    public const VERSION = '2026-12-21.2';

    public const BETA_VERSION = '2026-12-30.beta';

    public static function record(int $id, string $decision, string $version = self::VERSION): void
    {
        DB::table('privacy_decisions')->insert(['user_id' => $id, 'decision' => $decision, 'version' => $version]);
    }

    public static function acknowledged(int $id): bool
    {
        return DB::table('privacy_decisions')->where(['user_id' => $id, 'decision' => 'adult_terms', 'version' => self::VERSION])->exists();
    }

    public static function revision(int $id): int
    {
        return (int) DB::table('privacy_decisions')->where(['user_id' => $id, 'decision' => 'study_withdrawn'])->max('id');
    }

    public static function profile(int $id): ?object
    {
        // The consent check and profile read share a single statement snapshot.
        return DB::table('student_profiles')->where('user_id', $id)
            ->whereExists(fn ($q) => $q->from('privacy_decisions')->where(['user_id' => $id, 'decision' => 'adult_terms', 'version' => self::VERSION]))
            ->whereRaw("(SELECT decision='study_granted' AND version=? FROM privacy_decisions WHERE user_id=? AND decision IN ('study_granted','study_withdrawn') ORDER BY id DESC LIMIT 1)", [self::VERSION, $id])->first();
    }

    public static function lockStudent(User $actor): void
    {
        $user = DB::table('users')->where('id', $actor->id)->lockForUpdate()->first();
        abort_unless($user && $user->account_status === 'active' && $user->email_verified_at && (int) $user->session_version === (int) $actor->session_version && $actor->hasPermission('manage-own-profile'), 403);
    }
}
