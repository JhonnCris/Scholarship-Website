<?php

namespace Tests\Feature;

use App\Identity\PrivacyRecovery;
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
        self::assertNotNull(StudyConsent::profile($other->id));
        PrivacyRecovery::apply($sealed, hash('sha256', $sealed));
        self::assertSame('disabled', $u->fresh()->account_status);
        self::assertSame('active', $other->fresh()->account_status);
        self::assertNull(StudyConsent::profile($other->id));
        $this->expectException(\RuntimeException::class);
        PrivacyRecovery::apply($sealed, 'bad');
    }
}
