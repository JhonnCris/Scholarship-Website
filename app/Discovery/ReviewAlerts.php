<?php

namespace App\Discovery;

use App\Identity\StaffSecurity;
use Illuminate\Support\Facades\DB;

final class ReviewAlerts
{
    public const TYPE = 'discovery-review';

    public static function notify(int $revision): void
    {
        // Store only a revision reference. No source content, student target or mail delivery.
        $recipients = DB::table('users as u')->where('u.account_status', 'active')->whereNotNull('u.email_verified_at')
            ->whereExists(fn ($q) => $q->from('role_user as ru')
                ->join('roles as role', 'role.id', '=', 'ru.role_id')
                ->join('role_permission as rp', 'rp.role_id', '=', 'role.id')
                ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                ->whereColumn('ru.user_id', 'u.id')->whereIn('role.name', StaffSecurity::ROLES)->where('p.name', 'review'))
            ->selectRaw("gen_random_uuid(), u.id, ?, '{}'::jsonb, ?, now(), now()", [self::TYPE, self::TYPE.':'.$revision]);
        DB::table('notifications')->insertUsing(['id', 'user_id', 'type', 'data', 'deduplication_key', 'created_at', 'updated_at'], $recipients);
    }

    public static function pending(int $user)
    {
        return DB::table('notifications as n')->where('n.user_id', $user)->where('n.type', self::TYPE)
            ->join('scholarship_revisions as r', fn ($join) => $join->whereRaw('n.deduplication_key = ? || r.id::text', [self::TYPE.':']))
            ->whereNotExists(fn ($q) => $q->from('scholarship_revisions as newer')
                ->whereColumn('newer.scholarship_id', 'r.scholarship_id')->whereColumn('newer.revision_number', '>', 'r.revision_number'))
            ->whereNotExists(fn ($q) => $q->from('publication_state as pub')->whereColumn('pub.scholarship_id', 'r.scholarship_id')
                ->whereColumn('pub.revision_number', 'r.revision_number')->where('pub.status', '<>', 'draft'))
            ->whereNotExists(fn ($q) => $q->from('review_actions as a')->whereColumn('a.revision_id', 'r.id')->whereIn('a.action', ['reject', 'merge']))
            ->orderByDesc('r.id')->limit(5)->get(['r.id', 'r.title']);
    }
}
