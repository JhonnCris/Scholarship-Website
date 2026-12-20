<?php

namespace App\Catalog;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Reminders
{
    public function pending()
    {
        return DB::table('application_reminders')->where('reminder_type', 'deadline')->whereNull('sent_at')->whereNull('cancelled_at');
    }

    public function allowed(?object $item, Carbon $time, string $type): bool
    {
        if ($type !== 'deadline' || ! $item || ! in_array($item->availability, ['open', 'upcoming'], true)) {
            return false;
        }
        if (! $item->deadline) {
            return false;
        }

        return $item->deadline_at ? $time->lt(Carbon::parse($item->deadline_at)) : $time->copy()->tz('Asia/Manila')->toDateString() <= $item->deadline;
    }

    public function run(): int
    {
        $count = 0;
        for ($i = 0; $i < 100; $i++) {
            $result = DB::transaction(function () {
                $r = $this->pending()->where('scheduled_at', '<=', now('UTC')->toIso8601String())->orderBy('scheduled_at')->orderBy('id')->lock('FOR UPDATE SKIP LOCKED')->first();
                if (! $r) {
                    return null;
                }
                $row = DB::table('application_reminders')->where('id', $r->id);
                $item = app(Catalog::class)->visible()->where('id', $r->scholarship_id)->first();
                $pref = DB::table('notification_preferences')->where('user_id', $r->user_id)->first();
                $flag = 'deadline_alerts_enabled';
                $eligible = DB::table('users')->where('id', $r->user_id)->whereNotNull('email_verified_at')->where('account_status', 'active')->exists();
                $now = now('UTC')->toIso8601String();
                if (! $eligible || ($pref && (! $pref->in_app_enabled || ! $pref->$flag)) || ! $this->allowed($item, now(), $r->reminder_type)) {
                    $row->update(['cancelled_at' => $now, 'reason' => 'Unavailable or disabled']);

                    return 0;
                }
                $id = (string) Str::uuid();
                $inserted = DB::table('notifications')->insertOrIgnore(['id' => $id, 'user_id' => $r->user_id, 'type' => $r->reminder_type, 'data' => '{}', 'deduplication_key' => 'reminder:'.$r->id, 'created_at' => $now, 'updated_at' => $now]);
                if ($inserted) {

                    DB::table('notification_targets')->insert(['notification_id' => $id, 'scholarship_id' => $r->scholarship_id]);
                }
                $row->update(['sent_at' => $now]);

                return $inserted;
            }, 3);
            if ($result === null) {
                break;
            }
            $count += $result;
        }

        return $count;
    }
}
