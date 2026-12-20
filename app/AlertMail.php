<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class AlertMail
{
    public function run(): int
    {
        if (! config('mail.alerts_enabled') || ! in_array(config('mail.default'), ['array', 'smtp'], true)) {
            return 0;
        }
        $count = 0;
        for ($i = 0; $i < 25; $i++) {
            $result = DB::transaction(function () {
                $now = now('UTC');
                $row = DB::table('mail_deliveries')->whereNotNull('staff_event_id')->whereNull('finished_at')->where('next_attempt', '<=', $now->toIso8601String())->orderBy('next_attempt')->orderBy('id')->lock('FOR UPDATE SKIP LOCKED')->first();
                if (! $row) {
                    return null;
                }
                $user = DB::table('staff_events')->where('id', $row->staff_event_id)->value('target_id');
                $email = DB::table('users')->where('id', $user)->whereNotNull('email_verified_at')->where('account_status', 'active')->value('email');
                $outcome = 'skipped';
                $attempts = $row->attempts;
                if ($email) {
                    $attempts++;
                    try {
                        $sent = Mail::send('alert-email', [], function ($mail) use ($email) {
                            $mail->to($email)->subject('IskoLink staff account activity');
                        });
                        $outcome = $sent ? 'accepted' : 'skipped';
                    } catch (\Throwable) {
                        $outcome = $attempts >= 4 ? 'failed' : null;
                    }
                }
                DB::table('mail_deliveries')->where('id', $row->id)->update(['attempts' => $attempts, 'outcome' => $outcome,
                    'next_attempt' => $now->copy()->addMinutes(2 ** $attempts)->toIso8601String(), 'finished_at' => $outcome ? $now->toIso8601String() : null]);

                return (int) ($outcome === 'accepted');
            });
            if ($result === null) {
                break;
            }
            $count += $result;
        }

        return $count;
    }
}
