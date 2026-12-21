<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\CatalogFixture;
use Tests\TestCase;

final class AccountTest extends TestCase
{
    use DatabaseTransactions;

    private const FORM = ['first_name' => 'Test', 'last_name' => 'Student', 'email' => 'Student@example.test', 'adult' => '1', 'terms' => 1,
        'password' => 'long local test phrase', 'password_confirmation' => 'long local test phrase'];

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('iskolink_test', DB::selectOne('select current_database() as db')->db);
        Notification::fake();
    }

    public function test_registration_requires_first_and_last_names_and_preserves_optional_parts(): void
    {
        $this->post('/register', ['first_name' => '', 'last_name' => ''] + self::FORM)
            ->assertSessionHasErrors(['first_name', 'last_name']);
        $this->post('/register', ['first_name' => str_repeat('A', 99)] + self::FORM)
            ->assertSessionHasErrors('first_name');
        $this->post('/register', ['middle_name' => 'José', 'suffix' => 'III'] + self::FORM)
            ->assertRedirect('/email/verify');
        self::assertSame('Test José Student III', auth()->user()->name);
        self::assertFalse(auth()->user()->hasVerifiedEmail());
    }

    public function test_recommendations_require_verified_student(): void
    {
        $this->get('/search?matches=1')->assertForbidden();
        $user = $this->student();
        $this->actingAs($user)->get('/search?matches=1')->assertOk()->assertSee('Recommended scholarships');
        $user->email_verified_at = null;
        $user->save();
        $this->get('/search?matches=1')->assertForbidden();
    }

    public function test_recommendations_match_education_and_region_and_recheck_visibility(): void
    {
        $user = $this->student();
        $fixture = CatalogFixture::create('profile-criteria');
        $revision = $fixture['revision'];
        // Older concurrency fixtures can otherwise fill the first deadline-sorted page.
        DB::table('scholarship_revisions')->where('id', $revision)->update(['deadline_date' => now('Asia/Manila')->toDateString()]);
        $level = DB::table('education_levels')->where('name', 'Undergraduate')->value('id');
        $region = DB::table('regions')->min('id');
        foreach ([[1, null, 'and', null, null], [2, 1, 'eq', 'education_level_id', $level], [3, 1, 'eq', 'region_id', $region]] as [$node,$parent,$operation,$field,$operand]) {
            DB::table('eligibility_rules')->insert(compact('node', 'parent', 'operation', 'field', 'operand') + ['revision_id' => $revision, 'original' => 'Synthetic criteria']);
        }
        $path = '/scholarships/profile-criteria';
        $this->actingAs($user)->get('/search?matches=1')->assertDontSee($path, false)->assertSee('Personalized matching is off');
        $this->post('/study', ['study_consent' => 1, 'adult' => '1', 'terms' => 1, 'revision' => 0])->assertSessionHasNoErrors();
        $this->get('/search?matches=1')->assertSee($path, false)->assertSee('Insufficient information');
        $this->post('/study', ['study_consent' => '1', 'adult' => '1', 'terms' => 1, 'revision' => 0, 'region_id' => $region, 'education_level_id' => $level])->assertSessionHasNoErrors();
        $this->get('/search?matches=1')->assertSee('Recorded criteria met')->assertSee($path, false);
        $rule = DB::table('eligibility_rules')->where('revision_id', $revision);
        foreach ([2 => $level, 3 => $region] as $n => $value) {
            (clone $rule)->where('node', $n)->update(['operand' => '999999']);
            $this->get('/search?matches=1')->assertDontSee($path, false);
            (clone $rule)->where('node', $n)->update(['operand' => $value]);
        }
        $row = DB::table('scholarship_revisions')->where('id', $revision);
        $row->update(['deadline_date' => now('Asia/Manila')->subDay()->toDateString()]);
        $this->get('/search?matches=1')->assertDontSee($path, false);
        $row->update(['deadline_date' => now('Asia/Manila')->addDay()->toDateString()]);
        DB::table('scholarship_verification_records')->insert(['revision_id' => $revision, 'method' => 'automatic', 'status' => 'rejected', 'checked_at' => now(), 'expires_at' => now()->addDay()]);
        $this->get('/search?matches=1')->assertDontSee($path, false);
        $this->get('/search?matches=1&page=-1')->assertStatus(422);
    }

    public function test_study_choices_and_recommendations_respect_level_year_and_program(): void
    {
        $user = $this->student();
        $levels = DB::table('education_levels')->pluck('id', 'name');
        $valid = CatalogFixture::create('third-year');
        $high = CatalogFixture::create('senior-only');
        DB::table('scholarship_revisions')->whereIn('id', [$valid['revision'], $high['revision']])
            ->update(['deadline_date' => now('Asia/Manila')->toDateString()]);
        DB::table('revision_levels')->where('revision_id', $high['revision'])->update(['value_id' => $levels['Senior high school']]);
        foreach ([[1, null, 'and', null, null], [2, 1, 'eq', 'academic_program', 'BS-IT'], [3, 1, 'gte', 'year_level', '3']] as [$node,$parent,$operation,$field,$operand]) {
            DB::table('eligibility_rules')->insert(compact('node', 'parent', 'operation', 'field', 'operand') + ['revision_id' => $valid['revision'], 'original' => 'Test program and year']);
        }
        $this->actingAs($user)->post('/study', ['study_consent' => '1', 'adult' => '1', 'terms' => 1, 'revision' => 0, 'academic_program' => '__other__'])->assertSessionHasErrors('other_program');
        $this->post('/study', ['study_consent' => '1', 'adult' => '1', 'terms' => 1, 'revision' => 0, 'academic_program' => '__other__', 'other_program' => 'Marine engineering'])->assertRedirect('/profile');
        $this->get('/study')->assertSee('Marine engineering')->assertSee('Davao Region (XI)');
        $this->post('/study', ['study_consent' => '1', 'adult' => '1', 'terms' => 1, 'revision' => 0, 'academic_program' => 'Information Technology', 'year_level' => '3', 'education_level_id' => $levels['Undergraduate']])->assertRedirect('/profile');
        $this->get('/profile')->assertSee('Third year')->assertSee('Information Technology (BSIT)')->assertSee('Explore');
        $this->get('/search?matches=1')->assertSee('/scholarships/third-year', false)->assertDontSee('/scholarships/senior-only', false);
        $this->get('/scholarships/senior-only')->assertSee('Condition not satisfied')->assertSee('Senior high school');
        $this->get('/scholarships/third-year')->assertSee('Potential match');
        $this->post('/study', ['study_consent' => '1', 'adult' => '1', 'terms' => 1, 'revision' => 0, 'year_level' => '2']);
        $this->get('/search?matches=1')->assertDontSee('/scholarships/third-year', false);
        $this->get('/scholarships/third-year')->assertSee('Condition not satisfied');
        $this->post('/study', ['study_consent' => '1', 'adult' => '1', 'terms' => 1, 'revision' => 0, 'year_level' => '3', 'education_level_id' => null]);
        $this->get('/search?matches=1')->assertDontSee('/scholarships/senior-only', false);
    }

    public function test_recommendation_empty_and_failure_views(): void
    {
        $this->actingAs($this->student())->post('/study', ['revision' => 0, 'terms' => 1, 'adult' => '1', 'study_consent' => 1])->assertSessionHasNoErrors();
        $this->get('/search?matches=1&page=10000')->assertOk()->assertSee('No potential matches');
        $this->view('recommendations', ['failed' => true])->assertSee('temporarily unavailable')->assertSee('Try again')->assertDontSee('No potential matches');
    }

    public function test_saved_scholarships_are_private_and_legacy_endpoints_are_retired(): void
    {
        $id = CatalogFixture::create('library-test')['id'];
        $this->get('/saved')->assertRedirect();
        $owner = $this->student();
        $other = User::factory()->create();
        DB::table('role_user')->insert(['user_id' => $other->id, 'role_id' => DB::table('roles')->where('name', 'student')->value('id')]);
        $this->actingAs($owner);
        foreach ([1, 2] as $attempt) {
            $this->post('/save/library-test')->assertRedirect('/scholarships/library-test');
            $this->post('/track/library-test')->assertNotFound();
        }
        $this->get('/saved')->assertSee('/scholarships/library-test', false);
        $this->post("/tracker/$id", ['status' => 'submitted'])->assertNotFound();
        $this->actingAs($other)->get('/saved')->assertDontSee('library-test');
        $this->post("/tracker/$id", ['status' => 'accepted'])->assertNotFound();
        $this->post("/saved/$id/remove", ['confirm' => 1]);
        $this->actingAs($owner)->get('/saved')->assertSee('library-test');
        $this->post("/saved/$id/remove", ['confirm' => 1])->assertRedirect('/saved');
        $this->get('/saved')->assertSee('No saved scholarships');
        DB::table('publication_state')->where('scholarship_id', $id)->update(['status' => 'unpublished']);
        $this->get('/tracker')->assertOk();
        $this->post('/save/library-test')->assertNotFound();
        self::assertSame([], DB::table('application_status_history')->where('user_id', $owner->id)->orderBy('id')->pluck('status')->all());
    }

    public function test_privacy_request_requires_password_and_can_be_cancelled(): void
    {
        $owner = $this->student();
        $this->actingAs($owner)->get('/privacy')->assertOk();
        $payload = ['current_password' => self::FORM['password'], 'confirm' => 1];
        $this->post('/privacy', ['action' => 'request', 'current_password' => 'wrong', 'confirm' => 1])->assertSessionHasErrors('current_password');
        foreach ([1, 2] as $i) {
            $this->post('/privacy', $payload + ['action' => 'request'])->assertRedirect('/privacy');
        }
        $id = DB::table('account_deletion_requests')->where('user_id', $owner->id)->sole()->id;
        $this->get('/privacy')->assertSee('A deletion request is pending');
        $this->post('/privacy', $payload + ['action' => 'cancel'])->assertRedirect();
        $this->assertDatabaseHas('deletion_outcomes', ['request_id' => $id, 'outcome' => 'cancelled']);
        $this->assertAuthenticatedAs($owner);
    }

    private function student(): User
    {
        $user = User::factory()->create(['email' => 'student@example.test', 'password' => self::FORM['password']]);
        DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', 'student')->value('id')]);

        return $user;
    }

    public function test_consent_expired_verification_and_resend_limit(): void
    {
        $this->post('/register', ['adult' => '1', 'terms' => 0] + self::FORM)->assertSessionHasErrors('terms');
        $this->assertDatabaseMissing('users', ['email' => 'student@example.test']);
        $this->post('/register', self::FORM)->assertRedirect('/email/verify');
        $user = auth()->user();
        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($expired)->assertForbidden();
        $this->get('/tracker')->assertRedirect('/email/verify');
        foreach (range(1, 3) as $attempt) {
            $this->post('/email/verification-notification')->assertRedirect('/email/verify');
        }
        $this->post('/email/verification-notification')->assertStatus(429);
        self::assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_registration_and_signed_email_verification(): void
    {
        $this->post('/register', self::FORM + ['role' => 'super_administrator', 'account_status' => 'disabled'])->assertRedirect('/email/verify');
        $user = User::where('email', 'student@example.test')->sole();
        self::assertTrue($user->hasRole('student'));
        self::assertFalse($user->hasRole('super_administrator'));
        self::assertTrue(Hash::check(self::FORM['password'], $user->password));
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->get('/study')->assertRedirect('/email/verify');
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(10), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($url.'x')->assertForbidden();
        $this->get($url)->assertRedirect('/study');
        self::assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_invalid_and_duplicate_registration(): void
    {
        $this->student();
        $this->post('/register', [])->assertSessionHasErrors('adult');
        $this->post('/register', ['adult' => '1'])->assertSessionHasErrors('email');
        $this->post('/register', self::FORM)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_sign_in_and_out(): void
    {
        $user = $this->student();
        $this->post('/login', ['email' => $user->email, 'password' => 'no'])->assertSessionHasErrors('email');
        $this->post('/login', self::FORM)->assertRedirect('/profile');
        $this->assertAuthenticatedAs($user);
        $this->get('/profile')->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/profile')->assertRedirect('/login');
    }

    public function test_rate_limit(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [])->assertSessionHasErrors('email');
        }
        $this->post('/login', [])->assertStatus(429);
    }

    public function test_staff_cannot_use_student_login(): void
    {
        $user = $this->student();
        DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', 'reviewer')->value('id')]);
        $this->post('/login', self::FORM)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($user)->get('/study')->assertForbidden();
    }

    public function test_reset_token_is_single_use_and_expires(): void
    {
        $user = $this->student();
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('inbox');
        $notification = Notification::sent($user, ResetPassword::class)->sole();
        $payload = ['email' => $user->email, 'token' => $notification->token, 'password' => 'different long passphrase', 'password_confirmation' => 'different long passphrase'];
        $this->post('/reset-password', $payload)->assertRedirect('/login');
        self::assertTrue(Hash::check($payload['password'], $user->refresh()->password));
        $this->post('/reset-password', $payload)->assertSessionHasErrors('email');
        $payload['token'] = Password::createToken($user);
        $this->travel(61)->minutes();
        $this->post('/reset-password', $payload)->assertSessionHasErrors('email');
    }

    public function test_optional_study_fields_are_owner_scoped(): void
    {
        $user = $this->student();
        $other = User::factory()->create();
        $this->actingAs($user)->get('/study')->assertOk();
        $this->get('/profile')->assertOk();
        $this->assertDatabaseMissing('student_profiles', ['user_id' => $user->id]);
        $this->post('/study', ['study_consent' => '1', 'adult' => '1', 'terms' => 1, 'revision' => 0, 'academic_program' => 'IT', 'user_id' => $other->id])->assertRedirect('/profile');
        $this->assertDatabaseHas('student_profiles', ['user_id' => $user->id, 'academic_program' => 'IT']);
        $this->assertDatabaseMissing('student_profiles', ['user_id' => $other->id]);
    }
}
