<?php

namespace Tests\Feature;

use App\AlertMail;
use App\Identity\StaffSecurity;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

final class StaffTest extends TestCase
{
    use DatabaseTransactions;

    public function test_staff_login_requires_a_fresh_second_factor_and_records_recovery(): void
    {
        self::assertSame('iskolink_test', DB::selectOne('select current_database() as db')->db);
        $data = ['email' => 'staff@example.test', 'password' => 'local test password only'];
        $user = User::factory()->create($data);
        $otp = new Google2FA;
        $secret = $otp->generateSecretKey(32);
        $code = $otp->getCurrentOtp($secret);
        $codes = app(StaffSecurity::class)->bootstrap($user, $secret, $code);
        $this->get('/admin')->assertRedirect('/login');
        $this->post('/admin/login', $data + ['factor' => $code])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/admin/login', $data + ['factor' => $codes[0]])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
        $this->assertDatabaseHas('staff_events', ['event' => 'recovery', 'actor_id' => $user->id]);
        config(['mail.alerts_enabled' => true, 'mail.default' => 'array']);
        $event = DB::table('staff_events')->where('target_id', $user->id)->where('event', 'recovery')->sole();
        // Earlier browser runs may already fill the worker's 25-message batch.
        // Isolate the fixture inside this rolled-back test transaction.
        DB::table('mail_deliveries')->where('staff_event_id', '<>', $event->id)->whereNull('finished_at')
            ->update(['next_attempt' => now('UTC')->addHour()->toIso8601String()]);
        DB::table('mail_deliveries')->where('staff_event_id', $event->id)->update(['next_attempt' => now('UTC')->subMinute()->toIso8601String()]);
        app(AlertMail::class)->run();
        $this->assertDatabaseHas('mail_deliveries', ['staff_event_id' => $event->id, 'outcome' => 'accepted']);
        $this->post('/logout');
        $this->post('/admin/login', $data + ['factor' => $codes[0]])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_last_operator_and_suspension_controls(): void
    {
        self::assertSame('iskolink_test', DB::selectOne('select current_database() as db')->db);
        $otp = new Google2FA;
        $secret = $otp->generateSecretKey(32);
        $actor = User::factory()->create();
        app(StaffSecurity::class)->bootstrap($actor, $secret, $otp->getCurrentOtp($secret));
        $student = User::factory()->create();
        $data = ['account' => $student->id, 'action' => 'suspend', 'confirm' => 1];
        $this->actingAs($actor)->withSession(['staff_id' => $actor->id, 'staff_verified_at' => time() - 301])
            ->post('/admin/accounts', $data)->assertForbidden();
        $this->withSession(['staff_verified_at' => time()])->post('/admin/accounts', array_replace($data, ['account' => $actor->id]))->assertSessionHasErrors('account');
        $this->post('/admin/accounts', $data)->assertRedirect('/admin');
        self::assertSame('active', $actor->refresh()->account_status);
        self::assertSame('suspended', $student->refresh()->account_status);
        $this->post('/admin/accounts', array_replace($data, ['action' => 'restore']))->assertRedirect('/admin');
        self::assertSame('active', $student->refresh()->account_status);
    }

    public function test_second_bootstrap_is_refused(): void
    {
        self::assertSame('iskolink_test', DB::selectOne('select current_database() as db')->db);
        $otp = new Google2FA;
        $secret = $otp->generateSecretKey(32);
        $service = app(StaffSecurity::class);
        $service->bootstrap(User::factory()->create(), $secret, $otp->getCurrentOtp($secret));
        $this->expectException(\DomainException::class);
        $service->bootstrap(User::factory()->create(), $secret, $otp->getCurrentOtp($secret));
    }
}
