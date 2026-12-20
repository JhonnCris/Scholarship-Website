<?php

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
        throw new RuntimeException('Empty QA database required');
    }
    foreach (['student', 'admin', 'second'] as $name) {
        $pw = getenv('DEMO_'.strtoupper($name));
        if (strlen($pw) !== 32) {
            throw new RuntimeException('Missing initial QA password');
        }
        $id = User::forceCreate(['email_verified_at' => now()] + ['email' => $name.'@example.test', 'name' => 'Demo '.ucfirst($name), 'password' => $pw, 'created_at' => now()->subDay()])->id;

        DB::table('role_user')->insert(['user_id' => $id, 'role_id' => DB::table('roles')->where('name', $name === 'student' ? 'student' : 'administrator')->sole()->id]);
        if ($name !== 'student') {
            DB::table('staff_factors')->insert(['user_id' => $id, 'encrypted_secret' => Crypt::encryptString(getenv('QA_'.strtoupper($name).'_MFA')), 'enrolled_at' => now()]);
        }
    }
});
