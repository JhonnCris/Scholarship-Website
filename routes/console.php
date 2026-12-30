<?php

use App\AlertMail;
use App\Catalog\Announcements;
use App\Discovery\Collection;
use App\Discovery\FeedInbox;
use App\Identity\PrivacyRecovery;
use App\Identity\StaffSecurity;
use App\Identity\StudentErasure;
use App\Models\User;
use App\WorkerHeartbeat;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use PragmaRX\Google2FA\Google2FA;

Schedule::call([WorkerHeartbeat::class, 'tick'])->name('operations-heartbeat')->everyMinute();
Artisan::command('isko:alert-mail', function (AlertMail $worker) {
    $this->info('Accepted '.$worker->run());
});
Schedule::command('isko:alert-mail')->everyMinute()->withoutOverlapping(10);

Artisan::command('isko:bootstrap-admin', function (StaffSecurity $security, Google2FA $otp) {
    if (! $this->input->isInteractive() || ! $this->confirm('Have you independently verified the operator and their email ownership?')) {
        return 1;
    }
    $name = $this->ask('Operator name');
    $email = strtolower(trim((string) $this->ask('Verified email')));
    $password = $this->secret('Password (15–72 characters)');
    $password_confirmation = $this->secret('Repeat password');
    $validator = Validator::make(compact('name', 'email', 'password', 'password_confirmation'), [
        'name' => 'required|string|max:100', 'email' => 'required|email|max:254|unique:users,email',
        'password' => 'required|string|min:15|max:72|confirmed',
    ]);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }
    $secret = $otp->generateSecretKey(32);
    $this->warn('Private terminal only. Enter this key into an authenticator and clear the terminal afterwards.');
    $this->line($secret);
    $code = (string) $this->secret('Confirm the six-digit code');
    try {
        $codes = DB::transaction(function () use ($name, $email, $password, $security, $secret, $code) {
            $user = User::query()->create(compact('name', 'email', 'password'));
            $user->markEmailAsVerified();

            return $security->bootstrap($user, $secret, $code);
        });
    } catch (DomainException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->warn('Store these one-use recovery codes securely. They will not be shown again.');
    foreach ($codes as $recovery) {
        $this->line($recovery);
    }

    return 0;
})->purpose('Provision the first verified operator from a trusted interactive terminal');

Artisan::command('isko:announcements', function (Announcements $events) {
    $events->process();
});
Schedule::command('isko:announcements')->everyMinute()->withoutOverlapping(5);
Artisan::command('isko:scan-stored', function (Collection $collector) {
    if (! config('discovery.collection_enabled')) {
        $this->info('Collection disabled');

        return;
    }
    $sources = DB::table('scholarship_sources as s')->leftJoin('scan_schedule as c', 'c.source_id', '=', 's.id')
        ->join('scholarship_providers as p', 'p.id', '=', 's.provider_id')
        ->where('p.approval', 'approved')->where('p.valid_until', '>', now('UTC')->toIso8601String())
        ->where('s.valid_until', '>', now('UTC')->toIso8601String())
        ->where('s.approval', 'approved')->whereExists(fn ($q) => $q->from('source_requests as r')->join('source_approvals as a', 'a.request_id', '=', 'r.id')->whereColumn('r.source_id', 's.id')->where('r.access_mode', 'fetch')->whereIn('r.method', ['structured', 'html', 'rss'])
        ->whereRaw('r.id = (SELECT max(newer.id) FROM source_requests newer JOIN source_approvals granted ON granted.request_id = newer.id WHERE newer.source_id = s.id)')->where('r.expires_at', '>', now('UTC')->toIso8601String()))
        ->where(fn ($q) => $q->whereNull('c.next_scan')->orWhere(fn ($q) => $q->where('c.failures', '<', 3)->where('c.next_scan', '<=', now('UTC')->toIso8601String())))
        ->orderByRaw('c.next_scan NULLS FIRST,s.id')->limit(20)->pluck('s.id');
    $counts = [];
    foreach ($sources as $id) {
        $outcome = $collector->replay($id, 'scheduled', null, true);
        $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;
    }
    $this->info('Due sources '.$sources->count().' outcomes '.json_encode($counts, JSON_THROW_ON_ERROR));

    return isset($counts['failed']) ? 1 : 0;
});
Schedule::command('isko:scan-stored')->everyMinute()->withoutOverlapping(10);

Artisan::command('isko:feeds', function (FeedInbox $feeds) {
    $failed = false;
    foreach (array_keys(FeedInbox::SOURCES) as $key) {
        try {
            $count = $feeds->scan($key);
            $this->line($key.' '.($count === null ? 'skipped' : 'new '.$count));
        } catch (Throwable $error) {
            $this->line($key.' failed '.class_basename($error));
            $failed = true;
        }
    }

    return $failed ? 1 : 0;
});
Schedule::command('isko:feeds')->hourly()->withoutOverlapping(20);

Artisan::command('privacy:expired-beta {--apply}', function (StudentErasure $erasure) {
    $apply = (bool) $this->option('apply');
    $this->line(($apply ? 'Cleared: ' : 'Eligible: ').$erasure->expiredBeta($apply));
});

Artisan::command('privacy:review', function () {
    $counts = PrivacyRecovery::review();
    cache()->put('privacy:last-review', ['at' => now()->toIso8601String(), 'counts' => $counts], now()->addDays(2));
    $this->line(json_encode($counts, JSON_THROW_ON_ERROR));
});
Schedule::command('privacy:review')->dailyAt('01:00')->withoutOverlapping(30);

Artisan::command('privacy:reconcile {mode} {--digest=}', function () {
    if ($this->argument('mode') === 'seal') {
        if (stream_isatty(STDOUT)) {
            return 1;
        }
        $this->line(PrivacyRecovery::seal());

        return 0;
    }
    if ($this->argument('mode') !== 'apply' || ! app()->environment('testing') || ! preg_match('/^iskolink_restore_[a-f0-9]{12,32}$/D', DB::connection()->getDatabaseName()) || config('database.connections.pgsql.host') !== '127.0.0.1' || config('database.connections.pgsql.url')) {
        return 1;
    }
    $sealed = trim(stream_get_contents(STDIN));
    PrivacyRecovery::apply($sealed, (string) $this->option('digest'));
    $this->info('Restrictions applied. Keep the clone isolated pending review.');

    return 0;
});
