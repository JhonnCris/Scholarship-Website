<?php

use App\Catalog\Announcements;
use App\Discovery\Collection;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;


require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$database = DB::selectOne('select current_database() db')->db;
if (PHP_SAPI !== 'cli' || ! app()->environment('staging') || ! preg_match('/^iskolink_qa(_[a-z0-9]+)?$/D', $database)
    || config('mail.default') !== 'array' || config('discovery.collection_enabled') || config('app.erasure_enabled')
    || config('discovery.automatic_publication') || config('app.debug')) {
    throw new RuntimeException('Dedicated QA environment required');
}
foreach (['QA_ADMIN_MFA', 'QA_SECOND_MFA'] as $key) {
    if (! preg_match('/^[A-Z2-7]{32}$/D', getenv($key))) {
        throw new RuntimeException('Missing QA authenticator');
    }
}
DB::transaction(function () {
    DB::statement('select pg_advisory_xact_lock(55472)');
    if (DB::table('users')->where('email', 'student@example.test')->exists()) {
        return;
    }
    if (DB::table('users')->exists() || DB::table('scholarships')->exists()) {
        throw new RuntimeException('Empty demo required');
    }
    foreach (['student', 'admin', 'second'] as $name) {
        $pw = getenv('DEMO_'.strtoupper($name));
        if (strlen($pw) !== 32) {
            throw new RuntimeException('Missing initial QA password');
        }
        $id = User::forceCreate(['email_verified_at' => now()] + ['email' => $name.'@example.test', 'name' => 'Demo '.ucfirst($name), 'password' => $pw, 'created_at' => now()->subDay()])->id;
        $ids[$name] = $id;
        DB::table('role_user')->insert(['user_id' => $id, 'role_id' => DB::table('roles')->where('name', $name === 'student' ? 'student' : 'administrator')->sole()->id]);
        if ($name !== 'student') {
            DB::table('staff_factors')->insert(['user_id' => $id, 'encrypted_secret' => Crypt::encryptString(getenv('QA_'.strtoupper($name).'_MFA')), 'enrolled_at' => now()]);
        }
    }
    $student = ['user_id' => $ids['student']];
    $level = fn ($name) => DB::table('education_levels')->where('name', $name)->sole()->id;
    DB::table('student_profiles')->insert($student + ['education_level_id' => $level('Undergraduate'), 'academic_program' => 'Physics', 'region_id' => DB::table('regions')->where('name', 'XI')->sole()->id]);
    $valid = ['approval' => 'approved', 'valid_until' => now()->addDays(30)];
    foreach (['Government agency' => 'Davao City Study Office', 'Educational institution' => 'Tala University', 'Foundation' => 'Bayanihan Foundation'] as $type => $label) {
        $key = strtolower(explode(' ', $label)[0]);
        $provider = DB::table('scholarship_providers')->insertGetId($valid + ['name' => 'DEMO · '.$label, 'registry_key' => $key, 'provider_type_id' => DB::table('provider_types')->where('name', $type)->sole()->id]);
        $method = $key === 'tala' ? 'transcription' : 'structured';
        $url = 'https://'.$key.'.example.test/'.($method === 'structured' ? 'awards' : 'grant.pdf');
        $source = DB::table('scholarship_sources')->insertGetId($valid + ['provider_id' => $provider, 'official_url' => $url]);
        $req = DB::table('source_requests')->insertGetId(['source_id' => $source, 'requested_by' => $ids['admin'], 'reviewed_url' => $url, 'access_mode' => 'replay', 'permission_evidence' => 'Offline DEMO fixtures only', 'method' => $method, 'adapter_version' => $method.'-v1', 'interval_minutes' => 60, 'policy_version' => 'registry-v1', 'automatic' => false, 'expires_at' => $valid['valid_until']]);
        DB::table('source_approvals')->insert(['request_id' => $req, 'approved_by' => $ids['second']]);
        $program = DB::table('scholarship_programs')->insertGetId(['provider_id' => $provider, 'program_key' => 'science']);
        foreach ([2, 10, 22, 35, -2] as $i => $days) {
            $cycle = 'Term '.($i + 1);
            $title = 'DEMO · '.$label.' STEM grant '.$cycle;
            $sid = DB::table('scholarships')->insertGetId(['program_id' => $program, 'cycle' => $cycle, 'slug' => $key.'-'.$i]);
            $date = now('Asia/Manila')->addDays($days)->toDateString();
            $eligibility = ['Undergraduate', 'Senior high school', 'Graduate', null, 'Undergraduate'][$i];
            $body = json_encode(['@type' => 'Scholarship', 'identifier' => 'science', 'cycle' => $cycle, 'name' => $title, 'description' => 'Synthetic walkthrough only', 'eligibility' => $eligibility, 'deadline' => $date, 'benefits' => 'PHP 8,000 tuition support', 'requirements' => ['Enrollment certificate', 'Grades']], JSON_THROW_ON_ERROR);
            $snap = DB::table('source_snapshots')->insertGetId(['source_id' => $source, 'original_url' => $url, 'passage' => $body, 'content_hash' => hash('sha256', $body), 'observed_at' => now()->subDay()]);
            $rev = DB::table('scholarship_revisions')->insertGetId(['scholarship_id' => $sid, 'revision_number' => 1, 'snapshot_id' => $snap, 'title' => $title, 'summary' => 'PHP 8,000 tuition support for STEM students.', 'description' => 'Synthetic walkthrough only', 'benefits' => 'PHP 8,000 tuition support', 'eligibility' => $eligibility, 'reason' => 'DEMO', 'created_at' => now()->subHour(), 'confirmed_open' => $days > 0, 'deadline_date' => $date]);
            if ($eligibility) {
                DB::table('eligibility_rules')->insert(['revision_id' => $rev, 'node' => 1, 'operation' => 'eq', 'field' => 'education_level_id', 'operand' => (string) $level($eligibility), 'original' => 'Open to '.$eligibility.' students']);
                DB::table('revision_levels')->insert(['revision_id' => $rev, 'value_id' => $level($eligibility)]);
            }
            foreach (['Enrollment certificate', 'Grades'] as $task) {
                DB::table('revision_requirements')->insert(['revision_id' => $rev, 'requirement' => $task]);
            }
            DB::table('publication_state')->insert(['scholarship_id' => $sid, 'revision_number' => 1, 'status' => 'published', 'published_at' => now()->subMinute()]);
            DB::table('scholarship_verification_records')->insert(['revision_id' => $rev, 'method' => 'human', 'reviewer_id' => $ids['second'], 'status' => 'verified', 'checked_at' => now()->subHour(), 'expires_at' => now()->addDays(6)]);
            if ($key === 'davao' && $i === 0) {
                $mine = $student + ['scholarship_id' => $sid];
                DB::table('saved_scholarships')->insert($mine);
                DB::table('tracked_applications')->insert($mine);
                DB::table('application_status_history')->insert($mine + ['status' => 'preparing']);
                DB::table('requirement_checks')->insert($student + ['revision_id' => $rev, 'requirement' => 'Grades']);
                foreach (['requirements', 'extension', 'publication'] as $index => $type) {
                    app(Announcements::class)->record($rev, $type);
                    app(Announcements::class)->process();
                    DB::table('notifications')->where('type', $type)->update(['created_at' => now()->subMinutes(5 + 20 * $index)]);
                }
            }
            if ($key === 'bayanihan' && $i === 4) {
                DB::table('saved_scholarships')->insert($student + ['scholarship_id' => $sid]);
                DB::table('publication_state')->where('scholarship_id', $sid)->update(['status' => 'unpublished']);
                app(Announcements::class)->record($rev, 'withdrawal');
                app(Announcements::class)->process();
                DB::table('notifications')->where('type', 'withdrawal')->update(['read_at' => now(), 'created_at' => now()->subDay()]);
            }
        }
        if ($method !== 'structured') {
            continue;
        }
        $body = json_encode(['@type' => 'Scholarship', 'name' => 'DEMO · Technology bursary', 'identifier' => 'tech', 'cycle' => 'Next term', 'benefits' => 'Tuition', 'description' => 'Synthetic review only', 'eligibility' => 'Undergraduate', 'open' => true, 'deadline' => now()->addDays(12)->toDateString()], JSON_THROW_ON_ERROR);
        DB::table('source_snapshots')->insert(['source_id' => $source, 'original_url' => $url, 'passage' => $body, 'content_hash' => hash('sha256', $body), 'observed_at' => now()->subMinute()]);
        foreach (['review', 'duplicate'] as $expected) {
            if (app(Collection::class)->replay($source) !== $expected) {
                throw new RuntimeException('Fixture replay mismatch');
            }
        }
    }
});
echo 'Local DEMO · '.DB::table('scholarships')->count()." cycles\n";
