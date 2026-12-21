<?php

namespace Tests\Feature;

use App\Identity\StaffSecurity;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

final class InvitationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_staff_must_follow_single_use_signed_invite_and_confirm_totp(): void
    {
        self::assertSame('iskolink_test', DB::selectOne('select current_database() as db')->db);
        self::assertSame('array', config('mail.default'));
        $otp = new Google2FA;
        $secret = $otp->generateSecretKey(32);
        $actor = User::factory()->create();
        app(StaffSecurity::class)->bootstrap($actor, $secret, $otp->getCurrentOtp($secret));
        $this->actingAs($actor)->withSession(['staff_id' => $actor->id, 'staff_verified_at' => time()]);
        $email = 'review-operator@example.test';
        $this->post('/admin/invite', ['email' => $email, 'role' => 'reviewer', 'confirm' => 1])->assertSessionHas('status');
        $message = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        self::assertSame($email, $message->getTo()[0]->getAddress());
        $link = trim(explode("\n", $message->getTextBody())[1]);
        $this->post('/logout');
        $this->get($link.'x')->assertForbidden();
        $this->get($link)->assertOk();
        $id = DB::table('staff_invitations')->where('email', $email)->sole()->id;
        $key = session('enroll.'.$id);
        $password = 'independent testing passphrase';
        $form = ['name' => 'Reviewer', 'password' => $password, 'password_confirmation' => $password, 'role' => 'super_administrator'];
        $this->post($link, $form + ['factor' => 'invalid'])->assertSessionHasErrors('factor');
        $this->assertDatabaseMissing('users', ['email' => $email]);
        $code = $otp->getCurrentOtp($key);
        $this->post($link, $form + ['factor' => $code])->assertOk()->assertSee('Recovery codes');
        $user = User::query()->where('email', $email)->sole();
        self::assertTrue($user->hasRole('reviewer'));
        self::assertFalse($user->hasPermission('manage-staff'));
        $this->get($link)->assertGone();
        $this->travel(31)->minutes();
        $this->get($link)->assertForbidden();
        $this->travelBack();
        $this->post('/admin/login', compact('email', 'password') + ['factor' => $code])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
