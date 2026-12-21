<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\CatalogFixture;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::selectOne('select current_database() as db')->db !== 'iskolink_test') {
    throw new RuntimeException('Isolated testing only');
}
DB::transaction(function () {
    $nonce = bin2hex(random_bytes(8));
    $email = 'review-'.$nonce.'@example.test';
    $password = bin2hex(random_bytes(18));
    $factor = bin2hex(random_bytes(16));
    $user = User::factory()->create(['email' => $email, 'password' => $password]);
    DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', 'administrator')->sole()->id]);
    DB::table('staff_factors')->insert(['user_id' => $user->id, 'encrypted_secret' => Crypt::encryptString((new Google2FA)->generateSecretKey(32)), 'enrolled_at' => now()]);
    DB::table('staff_recovery_codes')->insert(['user_id' => $user->id, 'digest' => hash('sha256', $factor)]);
    $slug = 'review-'.$nonce;
    $revision = CatalogFixture::create($slug)['revision'];
    echo json_encode(compact('email', 'password', 'factor', 'revision', 'slug'), JSON_THROW_ON_ERROR);
});
