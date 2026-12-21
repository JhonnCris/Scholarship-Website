<?php

namespace Tests\Feature;

use App\Catalog\Announcements;
use App\Http\Controllers\PlannerController;
use App\Identity\StudentErasure;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CatalogFixture;
use Tests\TestCase;

final class StudentToolsTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;

    private User $other;

    private array $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfMinute());
        $this->fixture = CatalogFixture::create('student-tools');
        $this->owner = User::factory()->create();
        $this->other = User::factory()->create();
        foreach ([$this->owner, $this->other] as $student) {
            DB::table('role_user')->insert(['user_id' => $student->id, 'role_id' => DB::table('roles')->where('name', 'student')->value('id')]);
        }
        $this->actingAs($this->owner)->post('/save/student-tools')->assertRedirect('/scholarships/student-tools');
        // Legacy records must remain private, exportable and covered by account erasure.
        DB::table('tracked_applications')->insert(['user_id' => $this->owner->id, 'scholarship_id' => $this->fixture['id']]);
    }

    public function test_export_requires_password_and_ignores_other_account_identifiers(): void
    {
        $this->post('/privacy/export', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->post('/privacy/export', ['current_password' => 'password', 'user_id' => $this->other->id])->assertOk()->assertJsonPath('account.email', $this->owner->email)->assertJsonPath('tracked_applications.0.user_id', $this->owner->id)->assertDontSee($this->other->email)->assertDontSee('password')->assertHeader('Content-Disposition', 'attachment; filename="iskolink-data.json"');
    }

    public function test_deferred_routes_are_absent(): void
    {
        foreach (['/searches', '/preferences', '/recommendations', '/notifications/count'] as $path) {
            $this->get($path)->assertNotFound();
        }
        foreach (['/searches', '/preferences', '/report/student-tools'] as $path) {
            $this->post($path)->assertNotFound();
        }
        $this->get('/notifications?digest=today')->assertNotFound();
    }

    public function test_announcement_replay_and_mandatory_removal(): void
    {
        $service = app(Announcements::class);
        $revision = $this->fixture['revision'];
        $service->record($revision, 'publication');
        $service->record($revision, 'publication');
        $event = DB::table('scholarship_events')->where('revision_id', $this->fixture['revision'])->where('kind', 'publication')->sole()->id;
        DB::table('event_dispatch')->where('event_id', $event)->update(['last_user_id' => $this->owner->id - 1]);
        $service->process($event);
        $service->process($event);
        $this->get('/notifications')->assertSee('New verified scholarship');
        DB::table('notification_preferences')->updateOrInsert(['user_id' => $this->owner->id], ['in_app_enabled' => false, 'cadence' => 'weekly']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $this->other->id]);
        $this->get('/notifications')->assertViewHas('count', 1);
        DB::table('publication_state')->where('scholarship_id', $this->fixture['id'])->update(['status' => 'unpublished']);
        $service->record($revision, 'removal');
        $event = DB::table('scholarship_events')->where('revision_id', $revision)->where('kind', 'removal')->sole()->id;
        DB::table('event_dispatch')->where('event_id', $event)->update(['last_user_id' => $this->owner->id - 1]);
        $service->process($event);
        $this->get('/notifications')->assertSee('Scholarship removed')->assertDontSee('/scholarships/student-tools', false);
        $this->get('/notifications')->assertViewHas('count', 2);
        $this->expectException(\DomainException::class);
        $service->record($revision, 'publication');
    }

    public function test_legacy_mutations_and_old_reminders_remain_disabled(): void
    {
        $id = $this->fixture['id'];
        $this->get('/tracker')->assertOk();
        $this->get("/tracker/$id/plan")->assertNotFound();
        $this->post("/tracker/$id/plan", ['action' => 'schedule'])->assertNotFound();
        $this->post('/track/student-tools')->assertNotFound();
        $this->post("/tracker/$id", ['status' => 'submitted'])->assertNotFound();
        self::assertArrayNotHasKey('isko:reminders', Artisan::all());
        foreach (['/', '/saved', '/profile', '/scholarships/student-tools'] as $url) {
            $this->get($url)->assertOk()->assertSee('/tracker', false)->assertDontSee('Track application')->assertDontSee('Open checklist');
        }
        $note = (string) Str::uuid();
        DB::table('notifications')->insert(['user_id' => $this->owner->id, 'id' => $note, 'type' => 'deadline', 'deduplication_key' => $note, 'data' => '{}']);
        $this->get('/notifications')->assertViewHas('count', 0)->assertDontSee('Deadline reminder');
        $this->post('/notifications', ['state' => 'all'])->assertRedirect();
        $this->assertDatabaseHas('notifications', ['id' => $note, 'read_at' => null]);
        $this->post("/saved/$id/remove", ['confirm' => 1])->assertRedirect();
        $service = app(Announcements::class);
        $service->record($this->fixture['revision'], 'publication');
        $event = DB::table('scholarship_events')->where('revision_id', $this->fixture['revision'])->sole();
        $service->process($event->id);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->owner->id, 'type' => 'publication']);
    }

    public function test_tracker_orders_private_records_and_observes_reminder_window(): void
    {
        $day = now('Asia/Manila')->startOfDay();
        $this->travelTo($day->copy()->utc());
        foreach (['Zulu' => 2, 'Alpha' => 4] as $title => $days) {
            $this->postJson('/tracker/private', ['token' => (string) Str::uuid(), 'title' => $title,
                'provider' => 'External fixture', 'deadline' => $day->copy()->addDays($days)->toDateString(),
                'reminder_days' => 1, 'status' => 'preparing'])->assertOk();
        }
        $path = '/tracker?q=External&sort=';
        $this->get($path.'deadline')->assertSeeInOrder(['Zulu', 'Alpha']);
        $this->get($path.'title')->assertSeeInOrder(['Alpha', 'Zulu']);
        $this->get('/notifications')->assertDontSee('Zulu');
        $this->travelTo($day->copy()->addDay()->utc());
        $this->get('/notifications')->assertSee('Zulu')->assertDontSee('Alpha');
        $this->travelTo($day->copy()->addDays(3)->utc());
        $this->get('/notifications')->assertSee('Alpha')->assertDontSee('Zulu');
    }

    public function test_private_record_checklist_visibility_reminder_and_stale_write(): void
    {
        $token = (string) Str::uuid();
        $personal = ['token' => $token, 'title' => 'Private test award', 'provider' => 'Outside school', 'status' => 'interested', 'reminder_days' => 1, 'notes' => 'Private test memo'];
        $this->postJson('/tracker/private', $personal)->assertUnprocessable();
        $personal['deadline'] = now('Asia/Manila')->addDay()->toDateString();
        $this->postJson('/tracker/private', $personal + ['source_url' => 'javascript:alert(1)'])->assertUnprocessable();
        foreach ([1, 2] as $repeat) {
            $this->postJson('/tracker/private', $personal)->assertOk();
        }
        $this->assertSame(1, DB::table('private_applications')->where('token', $token)->count());
        $this->get('/search')->assertDontSee($personal['title']);
        $this->get('/notifications')->assertSee($personal['title']);
        $this->get('/tracker?status=accepted')->assertDontSee($personal['title']);
        $stamp = fn () => $this->get('/tracker?sort=deadline&q=Outside')->assertOk()->viewData('items')->first()->stamp;
        $url = "/tracker/records/$token";
        $add = ['stamp' => $stamp(), 'action' => 'add', 'label' => 'Transcript'];
        $this->actingAs($this->other)->get('/tracker')->assertDontSee('Private test memo');
        $this->postJson($url, $add)->assertNotFound();
        $this->actingAs($this->owner)->postJson($url, $add)->assertOk();
        $this->postJson($url, $add)->assertConflict();
        $this->postJson($url, ['stamp' => $stamp(), 'action' => 'toggle', 'label' => 'Transcript', 'done' => 1])->assertOk();
        $this->postJson($url, ['stamp' => $stamp(), 'action' => 'rename', 'label' => 'Transcript', 'replacement' => 'Copy'])->assertOk();
        $this->get('/tracker')->assertSee('1 of 1 complete')->assertSee('Copy');
        $this->postJson($url, ['stamp' => $stamp(), 'action' => 'toggle', 'label' => 'Copy', 'done' => 0])->assertOk();
        $this->get('/tracker')->assertSee('0 of 1 complete');
        $this->postJson($url, ['stamp' => $stamp(), 'action' => 'delete', 'label' => 'Copy'])->assertOk();
        foreach (array_keys(PlannerController::STATES) as $state) {
            $this->postJson($url, ['stamp' => $stamp(), 'action' => 'edit', 'status' => $state] + $personal)->assertOk();
            $this->get('/tracker?status='.$state)->assertSee($personal['title']);
        }
        $this->get('/notifications')->assertDontSee($personal['title']);
        $this->postJson($url, ['stamp' => $stamp(), 'action' => 'remove'])->assertUnprocessable();
        $this->postJson($url, ['stamp' => $stamp(), 'action' => 'remove', 'confirm' => 1])->assertOk();
        $this->get('/tracker')->assertDontSee($personal['title']);
    }

    public function test_public_record_and_follow_boundaries(): void
    {
        $id = $this->fixture['id'];
        $this->postJson('/follow/student-tools', ['action' => 'follow'])->assertOk();
        $key = ['user_id' => $this->owner->id, 'provider_id' => $this->fixture['provider']];
        $this->assertDatabaseHas('provider_follows', $key);
        $this->postJson('/follow/student-tools', ['action' => 'unfollow'])->assertOk();
        $this->assertDatabaseMissing('provider_follows', $key);
        $stamp = fn () => $this->get('/tracker')->assertOk()->viewData('items')->first()->stamp;
        $url = "/tracker/records/$id";
        $this->postJson($url, ['stamp' => $stamp(), 'action' => 'requirement', 'label' => 'Bogus', 'done' => 1])->assertNotFound();
        $this->postJson($url, ['stamp' => $stamp(), 'action' => 'edit', 'status' => 'submitted', 'notes' => 'Test submitted'])->assertOk();
        $this->postJson($url, ['stamp' => $stamp(), 'action' => 'add', 'label' => 'Test copy'])->assertOk();
        $this->postJson($url, ['stamp' => $stamp(), 'action' => 'remove', 'confirm' => 1])->assertOk();
        $this->get('/tracker')->assertDontSee('Test submitted');
        $this->postJson('/tracker/listing/student-tools')->assertOk();
        $this->get('/tracker?status=submitted')->assertSee('Test submitted')->assertSee('Test copy');
    }

    private function reviewer(string $role = 'administrator'): User
    {
        $reviewer = User::factory()->create();
        DB::table('role_user')->insert(['user_id' => $reviewer->id, 'role_id' => DB::table('roles')->where('name', $role)->value('id')]);
        $this->actingAs($reviewer)->withSession(['staff_id' => $reviewer->id, 'staff_verified_at' => time()]);

        return $reviewer;
    }

    public function test_erasure_is_owner_only_and_respects_exceptional_holds(): void
    {
        $id = $this->owner->id;
        $ask = ['action' => 'request', 'current_password' => 'password', 'confirm' => 1, 'user_id' => $this->other->id];
        $this->post('/privacy', ['current_password' => 'incorrect'] + $ask)->assertSessionHasErrors('current_password');
        $this->assertDatabaseMissing('account_deletion_requests', ['user_id' => $id]);
        $this->post('/privacy', $ask)->assertRedirect();
        $this->post('/privacy', $ask)->assertRedirect();
        $request = DB::table('account_deletion_requests')->where('user_id', $id)->sole()->id;
        $erase = ['action' => 'erase', 'account' => $id, 'request_id' => $request, 'confirm' => 1, 'no_hold' => 1, 'backup_review' => 1];
        $this->post('/admin/accounts', $erase)->assertForbidden();
        $this->reviewer('reviewer');
        config(['app.erasure_enabled' => true]);
        $this->post('/admin/accounts', $erase)->assertForbidden();
        $this->reviewer();
        $this->post('/admin/accounts', $erase)->assertForbidden();
        $final = ['action' => 'erase', 'current_password' => 'password', 'request_id' => $request, 'final_consent' => 1, 'confirm' => 1];
        $this->actingAs($this->other)->post('/privacy', $final)->assertStatus(409);
        config(['app.retention_holds' => (string) $id]);
        $this->actingAs($this->owner)->post('/privacy', $final)->assertStatus(409);
        $this->get('/privacy')->assertSee('A retention hold');
        config(['app.retention_holds' => 'invalid']);
        self::assertTrue(StudentErasure::held($id));
        config(['app.retention_holds' => '']);
        $this->travel(61)->seconds();
        $this->post('/privacy', ['action' => 'cancel'] + $ask)->assertRedirect();
        $this->post('/privacy', $final)->assertStatus(409);
        self::assertSame($this->owner->email, $this->owner->fresh()->email);
    }

    public function test_erasure_requires_explicit_final_consent_and_never_runs_by_default(): void
    {
        $this->post('/privacy', ['action' => 'request', 'current_password' => 'password', 'confirm' => 1])->assertRedirect();
        $request = DB::table('account_deletion_requests')->where('user_id', $this->owner->id)->sole()->id;
        $final = ['action' => 'erase', 'request_id' => $request, 'current_password' => 'password', 'confirm' => 1];
        $this->post('/privacy', $final + ['final_consent' => 1])->assertForbidden();
        config(['app.erasure_enabled' => true]);
        $this->post('/privacy', $final)->assertSessionHasErrors('final_consent');
        $this->post('/privacy', ['current_password' => 'wrong', 'final_consent' => 1] + $final)->assertSessionHasErrors('current_password');
        $this->assertDatabaseHas('users', ['email' => $this->owner->email]);
    }

    public function test_erasure_is_atomic_with_dormant_records_and_immutable_audit(): void
    {
        self::assertSame('iskolink_test', DB::connection()->getDatabaseName());
        config(['app.erasure_enabled' => true]);
        $id = $this->owner->id;
        $email = $this->owner->email;
        $mine = ['user_id' => $id];
        $personal = $mine + ['token' => (string) Str::uuid()];
        DB::table('private_applications')->insert($personal + ['title' => 'Test private', 'provider' => 'Other', 'status' => 'interested']);
        DB::table('private_requirements')->insert($personal + ['label' => 'My test document']);
        DB::table('provider_page_follows')->insert($mine + ['page_key' => 'owwa']);
        DB::table('application_reminders')->insert($mine + ['scholarship_id' => $this->fixture['id'], 'reminder_type' => 'deadline', 'scheduled_at' => now()->addDay()]);
        DB::table('personal_items')->insert($mine + ['scholarship_id' => $this->fixture['id'], 'label' => $email]);
        $search = DB::table('saved_searches')->insertGetId($mine + ['name' => $email, 'sort' => 'newest', 'frequency' => 'off']);
        DB::table('saved_filter_status')->insert(['search_id' => $search, 'value' => 'open']);
        DB::table('provider_follows')->insert($mine + ['provider_id' => $this->fixture['provider']]);
        $report = DB::table('scholarship_reports')->insertGetId(['revision_id' => $this->fixture['revision'], 'reported_by' => $id, 'reason' => 'other', 'details' => $email]);
        DB::table('sessions')->insert($mine + ['id' => (string) Str::uuid(), 'payload' => $email, 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => $email, 'token' => 'synthetic']);
        $note = (string) Str::uuid();
        DB::table('notifications')->insert($mine + ['id' => $note, 'type' => 'daily', 'deduplication_key' => $note, 'data' => '{}']);
        DB::table('mail_deliveries')->insert(['notification_id' => $note]);
        $this->actingAs($this->other)->post('/privacy/export', ['current_password' => 'password', 'user_id' => $id])->assertOk()->assertDontSee($email, false);
        $this->actingAs($this->owner)->post('/privacy/export', ['current_password' => 'password'])->assertOk()->assertJsonPath('private_requirements.0.label', 'My test document')->assertJsonPath('private_applications.0.title', 'Test private')->assertJsonPath('provider_page_follows.0.page_key', 'owwa')->assertJsonPath('searches.0.name', $email)->assertJsonPath('reports.0.details', $email);
        $this->post('/privacy', ['current_password' => 'password', 'action' => 'request', 'confirm' => 1])->assertRedirect();
        $request = DB::table('account_deletion_requests')->where($mine)->sole()->id;
        $audit = DB::table('audit_logs')->where('actor_id', $id)->sole();
        $staff = $this->reviewer();
        DB::table('report_actions')->insert(['report_id' => $report, 'actor_id' => $staff->id, 'decision' => 'investigate', 'notes' => $email]);
        $this->actingAs($this->owner);
        $erase = ['action' => 'erase', 'current_password' => 'password', 'request_id' => $request, 'confirm' => 1, 'final_consent' => 1];
        // Abort at the very last write inside a nested transaction.
        DB::statement("ALTER TABLE audit_logs ADD CONSTRAINT synthetic_interruption CHECK(action <> 'anonymized') NOT VALID");
        try {
            app(StudentErasure::class)->complete($this->owner, $request, 'password');
            self::fail('Expected a simulated interruption');
        } catch (QueryException $e) {
            self::assertStringContainsString('synthetic_interruption', $e->getMessage());
        } finally {
            DB::statement('ALTER TABLE audit_logs DROP CONSTRAINT synthetic_interruption');
        }
        $this->assertDatabaseHas('users', ['email' => $email]);
        $this->assertDatabaseHas('personal_items', $mine);
        $this->assertDatabaseMissing('deletion_outcomes', ['request_id' => $request]);
        $this->post('/privacy', $erase)->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/privacy', $erase)->assertRedirect('/login');
        $this->actingAs($staff)->withSession(['staff_id' => $staff->id, 'staff_verified_at' => time()])->post('/admin/accounts', ['account' => $id, 'action' => 'restore', 'confirm' => 1])->assertStatus(409);
        $this->assertDatabaseHas('users', ['email' => $this->other->email]);
        foreach (['private_applications', 'private_requirements', 'provider_page_follows', 'personal_items', 'role_user', 'application_status_history', 'tracked_applications', 'application_reminders', 'provider_follows', 'student_profiles', 'notifications', 'sessions', 'saved_searches'] as $table) {
            $this->assertDatabaseMissing($table, $mine);
        }
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $email]);
        $this->assertDatabaseMissing('mail_deliveries', ['notification_id' => $note]);
        $this->assertDatabaseMissing('saved_filter_status', ['search_id' => $search]);
        $this->assertDatabaseMissing('report_actions', ['notes' => $email]);
        $this->assertDatabaseMissing('scholarship_reports', ['details' => $email]);
        $this->assertDatabaseMissing('users', ['email' => $email]);
        $this->assertDatabaseHas('users', ['id' => $id, 'account_status' => 'disabled', 'name' => 'Erased account', 'session_version' => 1, 'email_verified_at' => null]);
        $this->assertDatabaseHas('audit_logs', (array) $audit);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => 0, 'action' => 'anonymized', 'actor_id' => null]);
        $this->assertDatabaseHas('deletion_outcomes', ['request_id' => $request, 'outcome' => 'anonymized']);
        $this->actingAs($this->owner->fresh())->get('/profile')->assertRedirect('/login');
        $this->post('/login', ['email' => $email, 'password' => 'password'])->assertSessionHasErrors('email');
    }
}
