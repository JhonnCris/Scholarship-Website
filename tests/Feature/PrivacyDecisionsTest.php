<?php

namespace Tests\Feature;

use App\Identity\BetaInvitation;
use App\Identity\PrivacyRecovery;
use App\Identity\StudentErasure;
use App\Identity\StudyConsent;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PrivacyDecisionsTest extends TestCase
{
    use DatabaseTransactions;

    private function member(string $role = 'student'): User
    {
        $u = User::factory()->create();
        DB::table('role_user')->insert(['user_id' => $u->id, 'role_id' => DB::table('roles')->where('name', $role)->value('id')]);

        return $u;
    }

    public function test_staging_contact_is_configurable_and_escaped(): void
    {
        config(['discovery.operator' => 'Test <Operator>', 'discovery.privacy_email' => 'privacy@example.test']);
        $this->get('/privacy-notice')->assertOk()->assertSee('Test <Operator>')->assertSee('mailto:privacy@example.test', false);
        config(['discovery.privacy_email' => 'invalid?bcc=private']);
        $this->get('/terms')->assertDontSee('invalid?bcc=private');
    }

    public function test_two_database_sessions_serialize_on_the_student_row(): void
    {
        $u = $this->member();
        StudyConsent::lockStudent($u);
        config(['database.connections.privacy_test' => config('database.connections.pgsql')]);
        $other = DB::connection('privacy_test');
        try {
            $other->transaction(function () use ($other, $u) {
                $other->statement("SET LOCAL lock_timeout = '200ms'");
                // The uncommitted factory user is invisible. Check the actual lock on a committed student instead.
                $id = DB::table('users')->where('id', '<>', $u->id)->where('account_status', 'active')->whereNotNull('email_verified_at')->whereIn('id', DB::table('role_user')->join('roles', 'roles.id', '=', 'role_id')->where('name', 'student')->select('user_id'))->value('id');
                self::assertNotNull($id);
                StudyConsent::lockStudent(User::findOrFail($id));
                $other->table('users')->where('id', $id)->lockForUpdate()->sole();
                self::fail('A competing writer acquired the lock');
            });
        } catch (QueryException $failure) {
            self::assertSame('55P03', $failure->getCode());
        } finally {
            DB::purge('privacy_test');
        }
    }

    public function test_age_gate_and_no_personal_flash(): void
    {
        $this->get('/search')->assertOk();
        $this->post('/register', ['first_name' => 'Unconfirmed', 'email' => 'minor@example.test'])->assertSessionHasErrors('adult')->assertSessionMissing('_old_input.first_name');
        foreach (['0', true, ['1']] as $bad) {
            $this->postJson('/register', ['adult' => $bad])->assertUnprocessable()->assertJsonValidationErrors('adult');
        }
        $this->assertDatabaseMissing('users', ['email' => 'minor@example.test']);
    }

    public function test_legacy_and_withdrawal_enforced_for_html_json_and_stale_forms(): void
    {
        $u = $this->member();
        $this->actingAs($u);
        DB::table('student_profiles')->insert(['user_id' => $u->id, 'academic_program' => 'Legacy private']);
        $this->get('/study')->assertDontSee('Legacy private');
        $this->get('/search?matches=1')->assertSee('Personalized matching is off');
        $this->post('/study', ['academic_program' => 'Private'])->assertSessionHasErrors('study_consent')->assertSessionMissing('_old_input.academic_program');
        $form = ['study_consent' => 1, 'revision' => 0, 'year_level' => '3'];
        $this->postJson('/study', $form)->assertJsonValidationErrors('adult');
        $this->post('/study', $form + ['adult' => '1', 'terms' => 1])->assertRedirect('/profile');
        self::assertNull(StudyConsent::profile($u->id)->academic_program);
        $this->assertDatabaseHas('privacy_decisions', ['user_id' => $u->id, 'decision' => 'study_granted', 'version' => StudyConsent::VERSION]);
        $this->postJson('/privacy/withdraw', ['user_id' => 999])->assertRedirect('/privacy');
        $this->postJson('/study', $form)->assertStatus(409);
        $this->get('/search?matches=1')->assertSee('Personalized matching is off');
        $this->get('/search')->assertOk();
        $this->assertDatabaseMissing('student_profiles', ['user_id' => $u->id]);
        $this->post('/study', ['revision' => StudyConsent::revision($u->id)] + $form)->assertRedirect('/profile');
        self::assertNotNull(StudyConsent::profile($u->id));
    }

    public function test_retention_review_and_admin_review_cannot_execute_deletion(): void
    {
        $u = $this->member();
        $staff = $this->member('super_administrator');
        $request = DB::table('account_deletion_requests')->insertGetId(['user_id' => $u->id, 'requested_at' => now()]);
        $url = "/admin/deletion/$request/review";
        $this->actingAs($u)->post($url)->assertForbidden();
        $this->actingAs($staff)->withSession(['staff_id' => $staff->id, 'staff_verified_at' => time() - 301])->post($url)->assertForbidden();
        $this->withSession(['staff_verified_at' => time()])->post($url)->assertRedirect();
        $this->post($url)->assertRedirect();
        self::assertSame(1, DB::table('audit_logs')->where(['entity_id' => $request, 'action' => 'reviewed', 'entity_type' => 'account_deletion_requests'])->count());
        $this->assertDatabaseMissing('deletion_outcomes', ['request_id' => $request]);
        $this->actingAs($u)->get('/privacy')->assertSee('Staff reviewed your request');
        DB::table('staff_events')->insert(['target_id' => $u->id, 'event' => 'login', 'occurred_at' => now()]);
        $start = PrivacyRecovery::review();
        $this->travel(31)->days();
        self::assertGreaterThan($start['pending_30_days'], PrivacyRecovery::review()['pending_30_days']);
        $this->travel(61)->days();
        self::assertGreaterThan($start['security_review'], PrivacyRecovery::review()['security_review']);
        $this->travel(12)->months();
        self::assertGreaterThan($start['inactive'], PrivacyRecovery::review()['inactive']);
        $this->artisan('privacy:review')->assertSuccessful();
        self::assertSame('active', $u->fresh()->account_status);
    }

    public function test_review_counts_expired_credentials_without_disclosing_or_deleting_them(): void
    {
        config(['app.retention_holds' => '42,42,54']);
        $start = PrivacyRecovery::review();
        self::assertSame(2, $start['retention_holds']);
        DB::table('password_reset_tokens')->insert(['email' => 'review@example.test', 'token' => 'synthetic',
            'created_at' => now()->subMinutes(config('auth.passwords.users.expire') + 1)]);
        DB::table('sessions')->insert(['id' => 'review-session', 'payload' => 'synthetic',
            'last_activity' => now()->subMinutes(config('session.lifetime') + 1)->timestamp]);
        $this->artisan('privacy:review')->assertSuccessful();
        $review = cache('privacy:last-review')['counts'];
        self::assertSame($start['expired_resets'] + 1, $review['expired_resets']);
        self::assertSame($start['expired_sessions'] + 1, $review['expired_sessions']);
        self::assertStringNotContainsString('review@example.test', json_encode($review));
        $this->assertDatabaseHas('sessions', ['id' => 'review-session']);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'review@example.test']);
        config(['app.retention_holds' => 'invalid']);
        self::assertNull(StudentErasure::holdCount());
        self::assertTrue(StudentErasure::held(42));
    }

    public function test_expired_beta_requires_exact_slot_age_no_grant_and_no_hold(): void
    {
        $guest = $this->member();
        $guest->forceFill(['email' => 'isko-guest01@example.test', 'name' => 'Synthetic student 01'])->save();
        $other = $this->member();
        DB::table('student_profiles')->insert(['user_id' => $guest->id, 'year_level' => 3]);
        $this->artisan('privacy:expired-beta --apply')->expectsOutput('Cleared: 0')->assertSuccessful();
        DB::table('users')->whereIn('id', [$other->id, $guest->id])->update(['created_at' => now()->subDays(15)]);
        BetaInvitation::issue('guest01', hash('sha256', random_bytes(32)), time() + 300);
        $this->artisan('privacy:expired-beta --apply')->expectsOutput('Cleared: 0')->assertSuccessful();
        DB::table('cache')->where('key', 'isko-beta-invite:guest01')->update(['expiration' => time() - 1]);
        config(['app.retention_holds' => (string) $guest->id]);
        $this->artisan('privacy:expired-beta --apply')->expectsOutput('Cleared: 0')->assertSuccessful();
        config(['app.retention_holds' => '']);
        $this->artisan('privacy:expired-beta')->expectsOutput('Eligible: 1')->assertSuccessful();
        self::assertSame($guest->email, $guest->fresh()->email);
        DB::beginTransaction();
        $this->artisan('privacy:expired-beta --apply')->expectsOutput('Cleared: 1')->assertSuccessful();
        $this->assertDatabaseMissing('student_profiles', ['user_id' => $guest->id]);
        $this->assertDatabaseMissing('users', ['email' => $guest->email]);
        $this->assertDatabaseMissing('cache', ['key' => 'isko-beta-invite:guest01']);
        self::assertSame($other->email, $other->fresh()->email);
        $this->artisan('privacy:expired-beta --apply')->expectsOutput('Cleared: 0')->assertSuccessful();
        $sealed = PrivacyRecovery::seal();
        DB::rollBack();
        PrivacyRecovery::apply($sealed, hash('sha256', $sealed));
        self::assertSame('disabled', $guest->fresh()->account_status);
    }

    public function test_recovery_quarantines_restored_identity_and_denies_stale_study(): void
    {
        $u = $this->member();
        $other = $this->member();
        foreach ([$u, $other] as $member) {
            StudyConsent::record($member->id, 'adult_terms');
            StudyConsent::record($member->id, 'study_granted');
            DB::table('student_profiles')->insert(['user_id' => $member->id, 'year_level' => 3]);
        }
        DB::beginTransaction();
        StudyConsent::record($other->id, 'study_withdrawn');
        $request = DB::table('account_deletion_requests')->insertGetId(['user_id' => $u->id]);
        DB::table('deletion_outcomes')->insert(['request_id' => $request, 'actor_id' => $u->id, 'outcome' => 'anonymized']);
        $sealed = PrivacyRecovery::seal();
        DB::rollBack();
        DB::table('users')->where('id', $u->id)->update(['account_status' => 'disabled']);
        DB::table('password_reset_tokens')->insert(['email' => $u->email, 'token' => 'synthetic']);
        self::assertNotNull(StudyConsent::profile($other->id));
        PrivacyRecovery::apply($sealed, hash('sha256', $sealed));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $u->email]);
        self::assertSame('disabled', $u->fresh()->account_status);
        self::assertSame('active', $other->fresh()->account_status);
        self::assertNull(StudyConsent::profile($other->id));
        $this->expectException(\RuntimeException::class);
        PrivacyRecovery::apply($sealed, 'bad');
    }
}
