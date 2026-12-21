<?php

namespace Tests\Feature;

use App\AlertMail;
use App\Discovery\Collection;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CatalogFixture;
use Tests\TestCase;

final class DocumentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_no_legacy_jobs_search_actions_or_student_mail_can_run(): void
    {
        self::assertArrayNotHasKey('isko:monitor-links', Artisan::all());
        foreach (['program=Science', 'coverage[]=1', 'editing=1'] as $filter) {
            $this->get('/search?'.$filter)->assertStatus(422);
        }
        $student = User::factory()->create();
        $id = (string) Str::uuid();
        DB::table('notifications')->insert(['user_id' => $student->id, 'id' => $id, 'type' => 'daily', 'deduplication_key' => $id, 'data' => '{}']);
        DB::table('mail_deliveries')->insert(['notification_id' => $id]);
        config(['mail.alerts_enabled' => true, 'mail.default' => 'array']);
        app(AlertMail::class)->run();
        $this->assertDatabaseHas('mail_deliveries', ['notification_id' => $id, 'attempts' => 0, 'finished_at' => null]);
        $this->actingAs($student)->post('/admin/collection/1', ['confirm' => 1])->assertForbidden();
        $this->post('/admin/scholarships')->assertNotFound();
    }

    public function test_transcription_rejects_substitution_expiry_and_conflicting_fields(): void
    {
        $source = CatalogFixture::create('cited')['source'];
        $actor = User::factory()->create();
        DB::table('role_user')->insert(['user_id' => $actor->id, 'role_id' => DB::table('roles')->where('name', 'administrator')->value('id')]);
        $this->actingAs($actor)->withSession(['staff_id' => $actor->id, 'staff_verified_at' => time()]);
        $grant = DB::table('source_requests')->insertGetId(['source_id' => $source, 'requested_by' => $actor->id,
            'reviewed_url' => 'https://provider.example.test', 'permission_evidence' => 'Synthetic authorization', 'method' => 'transcription', 'interval_minutes' => 60,
            'adapter_version' => 'transcription-v1', 'policy_version' => 'registry-v1', 'expires_at' => now()->addHour()]);
        DB::table('source_approvals')->insert(['request_id' => $grant, 'approved_by' => User::factory()->create()->id]);
        $data = ['proposal' => $grant, 'page' => '4', 'evidence' => 'Test evidence for students',
            'transcription' => "Title: Private test\nProgram ID: SAMPLE\nCycle: 2030\nDescription: Test only"];
        $this->post('/admin/collection/'.$source, $data + ['confirm' => 1, 'url' => 'https://other.example.test'])->assertSessionHasErrors('url');
        $worker = app(Collection::class);
        foreach (["\nApplication URL: http://127.0.0.1", "\nDeadline: 01/02/2030", "\nRequirement: Copy\nRequirement: Copy"] as $bad) {
            self::assertSame('failed', $worker->replay($source, 'manual', ['transcription' => $data['transcription'].$bad] + $data));
        }
        $this->assertDatabaseMissing('scholarship_revisions', ['title' => 'Private test']);
        $this->assertDatabaseMissing('source_collection_runs', ['request_id' => $grant]);
        self::assertSame('review', $worker->replay($source, 'manual', $data));
        $entry = DB::table('scholarship_revisions')->where('title', 'Private test')->sole();
        self::assertNull($entry->deadline_date);
        $this->assertDatabaseMissing('publication_state', ['scholarship_id' => $entry->scholarship_id]);
        $this->travel(2)->hours();
        self::assertSame('blocked', $worker->replay($source, 'manual', $data));
    }
}
