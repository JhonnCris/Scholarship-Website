<?php

namespace Tests\Feature;

use App\Catalog\Catalog;
use App\Discovery\PublicTransport;
use App\Models\User;
use App\Operations;
use App\WorkerHeartbeat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\CatalogFixture;
use Tests\TestCase;

final class ReviewTest extends TestCase
{
    use DatabaseTransactions;

    private string $path;

    private array $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = CatalogFixture::create('control-sample');
        $this->path = '/admin/reviews/'.$this->fixture['revision'];
    }

    public function test_delayed_probe_cannot_hide_stopped_scheduler_or_queue(): void
    {
        config(['queue.default' => 'database', 'cache.default' => 'array']);
        Queue::fake();
        WorkerHeartbeat::tick();
        WorkerHeartbeat::tick();
        Queue::assertPushed(WorkerHeartbeat::class, 1);
        $job = new WorkerHeartbeat(now()->timestamp);
        $job->handle();
        self::assertTrue(cache('operations:scheduler'));
        self::assertTrue(cache('operations:queue'));
        $this->travel(181)->seconds();
        $job->handle();
        self::assertNull(cache('operations:scheduler'));
        self::assertNull(cache('operations:queue'));
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create();
        DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', $role)->value('id')]);
        $this->actingAs($user)->withSession(['staff_id' => $user->id, 'staff_verified_at' => time()]);

        return $user;
    }

    public function test_authorized_feed_to_student_publication_and_replay(): void
    {
        $this->staff('administrator');
        $url = 'https://provider.example.test/feed';
        $this->post('/admin/sources', ['action' => 'register', 'provider' => $this->fixture['provider'], 'url' => $url, 'confirm' => 1])->assertRedirect();
        $source = DB::table('scholarship_sources')->where('official_url', $url)->where('provider_id', $this->fixture['provider'])->sole()->id;
        $this->post('/admin/sources', ['id' => $source, 'action' => 'request', 'evidence' => 'Fixture authorization for exact endpoint', 'method' => 'structured', 'access_mode' => 'fetch', 'interval' => 60, 'confirm' => 1])->assertRedirect();
        $proposal = DB::table('source_requests')->where('source_id', $source)->sole()->id;
        $this->staff('administrator');
        $this->post('/admin/sources', ['action' => 'approve', 'id' => $source, 'proposal' => $proposal, 'confirm' => 1])->assertRedirect();
        $apply = 'https://provider.example.test/apply';
        config(['discovery.collection_enabled' => true, 'discovery.monitor_urls' => [$url, $apply]]);
        $mock = $this->mock(PublicTransport::class);
        $mock->shouldReceive('get')->times(3)->andReturn(['status' => 200, 'body' => json_encode(['@type' => 'Scholarship', 'identifier' => 'local', 'cycle' => '2031', 'name' => 'Local test award', 'description' => 'Study', 'benefits' => 'Tuition', 'eligibility' => 'Students', 'open' => true, 'deadline' => now()->addDays(10)->toDateString(), 'applicationUrl' => $apply])], ['status' => 200, 'body' => 'Fixture'], ['status' => 200, 'body' => 'Application']);
        $this->post('/admin/collection/'.$source, ['fetch' => 1, 'confirm' => 1])->assertRedirect();
        $id = DB::table('scholarship_revisions')->where('title', 'Local test award')->sole()->id;
        $this->path = '/admin/reviews/'.$id;
        $this->get('/search?q=Local%20test%20award')->assertDontSee('View details');
        $cycle = DB::table('scholarship_revisions')->where('id', $id)->value('scholarship_id');
        $this->post($this->path, $this->form('publish'))->assertStatus(409);
        $this->assertDatabaseMissing('publication_state', ['scholarship_id' => $cycle]);
        $this->assertDatabaseMissing('review_actions', ['revision_id' => $id]);
        $this->assertDatabaseMissing('scholarship_verification_records', ['revision_id' => $id]);
        $this->assertDatabaseMissing('scholarship_events', ['revision_id' => $id]);
        foreach (DB::table('scholarship_links')->where('revision_id', $id)->get() as $link) {
            $this->post($this->path.'/destination', ['link' => $link->id, 'confirm' => 1, 'stamp' => $this->form('publish')['stamp']])->assertRedirect();
        }
        $this->staff('super_administrator');
        $metrics = $this->get('/admin/operations')->assertOk()->viewData('metrics');
        $last = DB::selectOne("select to_char(completed_at at time zone 'UTC','YYYY-MM-DD HH24:MI') as stamp from source_collection_runs where outcome in ('duplicate','review') order by completed_at desc nulls last limit 1");
        self::assertSame($last->stamp, $metrics['Last successful collection (UTC)']);
        self::assertSame(DB::selectOne("select count(*) n from scholarship_sources where approval='approved' and valid_until > now()")->n, $metrics['Approved unexpired sources']);
        $this->staff('reviewer');
        $payload = $this->form('publish');
        $reviewer = auth()->user();
        $this->staff('super_administrator');
        $pause = ['scope' => 'publication', 'notes' => 'Synthetic publication hold', 'confirm' => 1];
        $this->post('/admin/operations', ['action' => 'pause'] + $pause)->assertRedirect();
        $this->post($this->path, $payload)->assertStatus(409);
        $this->post('/admin/operations', ['action' => 'resume'] + $pause)->assertRedirect();
        $this->actingAs($reviewer)->withSession(['staff_id' => $reviewer->id, 'staff_verified_at' => time()]);
        $this->post($this->path, $payload)->assertRedirect();
        $this->post($this->path, $payload)->assertStatus(409);
        $this->post('/logout');
        $this->get('/search?q=Local%20test%20award')->assertSee('View details')->assertDontSee('Internal evidence only');
        $this->staff('administrator');
        $this->post($this->path, $this->form('quarantine'))->assertRedirect();
        $this->get('/search?q=Local%20test%20award')->assertDontSee('View details');
        $this->assertDatabaseMissing('publication_state', ['scholarship_id' => $cycle, 'status' => 'published']);
    }

    public function test_reporting_and_incident_controls(): void
    {
        $student = $this->staff('student');
        $this->post('/report/control-sample')->assertNotFound();
        foreach ([null, 'bad', 'x@example.test?bcc=leak@example.test'] as $contact) {
            config(['discovery.safety_contact' => $contact]);
            $this->get('/scholarships/control-sample')->assertOk()->assertDontSee('mailto:', false);
        }
        config(['discovery.safety_contact' => 'safety@example.test']);
        $this->get('/scholarships/control-sample')->assertSee('mailto:safety@example.test?subject=IskoLink', false);
        $this->get('/admin/operations')->assertForbidden();
        $this->staff('reviewer');
        $this->get('/admin/operations')->assertOk();
        $form = ['notes' => 'Verified source mismatch', 'confirm' => 1];
        $this->post('/admin/operations', $form + ['scope' => 'outbound', 'action' => 'pause'])->assertForbidden();
        $this->staff('super_administrator');
        $this->get('/admin/operations')->assertOk()->assertSee('Scheduler signal')->assertViewHas('metrics', fn ($metrics) => $metrics['Visible scholarships'] === app(Catalog::class)->visible()->count() && $metrics['Queue backlog'] === DB::table('jobs')->count());
        foreach (['pause', 'resume'] as $a) {
            $this->post('/admin/operations', $form + ['scope' => 'outbound', 'action' => $a])->assertRedirect();
            self::assertSame($a === 'pause', Operations::paused('outbound'));
        }
        foreach (['open', 'contain', 'recover', 'close', 'investigate', 'recheck', 'resolve'] as $action) {
            $this->post('/admin/operations', $form + ['action' => $action])->assertSessionHasErrors('action');
        }
    }

    private function form(string $action): array
    {
        $view = $this->get($this->path)->assertOk();

        return ['action' => $action, 'reason' => 'unsafe', 'notes' => 'Internal evidence only', 'stamp' => $view->viewData('stamp'),
            'previous' => $view->viewData('last')->id ?? 0, 'confirm' => 1, 'checks' => array_fill_keys($view->viewData('checks'), 1)];
    }

    public function test_exact_correction_preserves_public_revision_and_requires_new_checks(): void
    {
        $this->staff('reviewer');
        $input = $this->form('correct') + ['field' => 'description', 'correction' => 'Unproven information'];
        $this->post($this->path, $input)->assertSessionHasErrors('correction');
        $input['correction'] = 'Synthetic test evidence';
        $this->post($this->path, $input)->assertRedirect();
        $next = DB::table('scholarship_revisions')->where('scholarship_id', $this->fixture['id'])->where('revision_number', 2)->sole();
        $this->get('/scholarships/control-sample')->assertDontSee('Synthetic test evidence');
        $this->path = '/admin/reviews/'.$next->id;
        $publish = $this->form('publish');
        $this->post($this->path, array_replace($publish, ['checks' => []]))->assertSessionHasErrors('checks.provider');
        $this->post($this->path, $publish)->assertStatus(409);
        $this->assertDatabaseMissing('review_actions', ['revision_id' => $next->id, 'action' => 'publish']);
        $this->post($this->path, $this->form('recheck'))->assertRedirect();
        $this->post($this->path, $this->form('reject'))->assertRedirect();
        $this->post($this->path, $this->form('publish'))->assertStatus(409);
        $this->get('/scholarships/control-sample')->assertOk();
    }

    public function test_duplicate_merge_preserves_source_and_does_not_merge_new_cycle(): void
    {
        $this->staff('administrator');
        $original = DB::table('scholarship_revisions')->where('id', $this->fixture['revision'])->first();
        $provider = $this->fixture['provider'];
        foreach (['2026-2027', '2027-2028'] as $cycle) {
            $program = DB::table('scholarship_programs')->insertGetId(['provider_id' => $provider, 'program_key' => 'peer-'.$cycle]);
            $scholarship = DB::table('scholarships')->insertGetId(['program_id' => $program, 'slug' => 'peer-'.$cycle, 'cycle' => $cycle]);
            $copy = (array) $original;
            unset($copy['id']);
            $copy['scholarship_id'] = $scholarship;
            $rev = DB::table('scholarship_revisions')->insertGetId($copy);
            $this->path = '/admin/reviews/'.$rev;
            $peers = $this->get($this->path)->viewData('peers');
            if ($cycle === '2027-2028') {
                self::assertCount(0, $peers);

                continue;
            }
            self::assertCount(1, $peers);
            $this->post($this->path, $this->form('publish') + ['distinct' => 1])->assertStatus(409);
            $this->post($this->path, $this->form('merge') + ['target' => $original->id])->assertRedirect();
            $this->assertDatabaseHas('duplicate_decisions', ['compared_revision_id' => $original->id, 'disposition' => 'merged']);
            $this->assertDatabaseHas('scholarship_revisions', ['id' => $rev, 'snapshot_id' => $original->snapshot_id]);
        }
    }

    public function test_source_request_requires_current_proposal_and_suspension_hides_listings(): void
    {
        $this->staff('reviewer');
        $this->get('/admin/sources')->assertForbidden();
        $this->staff('administrator');
        $this->get('/admin/sources')->assertOk();
        $register = ['action' => 'register', 'provider' => $this->fixture['provider'], 'confirm' => 1];
        $this->post('/admin/sources', $register + ['url' => 'http://localhost'])->assertSessionHasErrors('url');
        $this->post('/admin/sources', $register + ['url' => 'https://provider.example.test/feed'])->assertRedirect();
        $id = DB::table('scholarship_sources')->where('provider_id', $this->fixture['provider'])->where('approval', 'pending')->sole()->id;
        $base = ['id' => $id, 'confirm' => 1];
        $this->post('/admin/sources', $base + ['action' => 'request', 'evidence' => 'Synthetic evidence of scope', 'method' => 'structured', 'interval' => 120])->assertRedirect();
        $approval = $base + ['action' => 'approve', 'proposal' => DB::table('source_requests')->where('source_id', $id)->value('id')];
        $this->post('/admin/sources', ['proposal' => $approval['proposal'] + 1] + $approval)->assertStatus(409);
        $this->post('/admin/sources', $approval)->assertRedirect();
        $this->assertDatabaseHas('scholarship_sources', ['id' => $id, 'approval' => 'approved']);
        $this->post('/admin/sources', ['id' => $this->fixture['source'], 'confirm' => 1, 'action' => 'suspend', 'evidence' => 'Testing emergency suspension'])->assertRedirect();
        $this->get('/scholarships/control-sample')->assertNotFound();
    }

    public function test_removal_suppression_and_independent_restoration(): void
    {
        $this->get($this->path)->assertRedirect();
        $this->staff('student');
        $this->get($this->path)->assertForbidden();
        $this->staff('reviewer');
        $form = $this->form('remove');
        $this->post($this->path, $form)->assertForbidden();
        $actor = $this->staff('administrator');
        $this->get('/admin/reviews?state=published')->assertSee('Science and technology');
        $this->post($this->path, array_replace($form, ['reason' => '', 'notes' => '']))->assertSessionHasErrors(['reason', 'notes']);
        $this->withSession(['staff_verified_at' => time() - 301])->post($this->path, $form)->assertForbidden();
        $this->withSession(['staff_verified_at' => time()])->post($this->path, $form)->assertRedirect();
        $this->post($this->path, $form)->assertStatus(409);
        $this->get('/scholarships/control-sample')->assertNotFound();
        $this->get('/search')->assertDontSee('control-sample');
        $state = DB::table('publication_state')->where('scholarship_id', $this->fixture['id']);
        $state->update(['status' => 'published']);
        $this->get('/scholarships/control-sample')->assertNotFound();
        $state->update(['status' => 'archived']);
        $this->post($this->path, $this->form('request'))->assertRedirect();
        $this->post($this->path, $this->form('restore'))->assertStatus(409);
        $this->staff('administrator');
        $this->post($this->path, $this->form('restore'))->assertStatus(409);
        self::assertSame('archived', $state->value('status'));
        foreach (['source', 'application'] as $purpose) {
            $url = 'https://provider.example.test/'.($purpose === 'source' ? 'grants' : $purpose);
            $link = DB::table('scholarship_links')->insertGetId(['revision_id' => $this->fixture['revision'], 'purpose' => $purpose, 'original_url' => $url, 'final_url' => $url, 'health' => 'operational', 'checked_at' => now(), 'valid_until' => now()->addDay()]);
            DB::table('approved_application_destinations')->insert(['link_id' => $link, 'exact_url' => $url, 'approved_by' => $actor->id, 'approved_at' => now(), 'expires_at' => now()->addDay()]);
        }
        $this->post($this->path, $this->form('restore'))->assertForbidden();
        $this->post($this->path, $this->form('request'))->assertRedirect();
        $approver = $this->staff('administrator');
        $this->post($this->path, $this->form('restore'))->assertRedirect();
        $actions = DB::table('review_actions')->where('revision_id', $this->fixture['revision'])->orderBy('id')->get();
        self::assertSame(['remove', 'request', 'request', 'restore'], $actions->pluck('action')->all());
        self::assertSame($actor->id, $actions->first()->actor_id);
        self::assertSame($approver->id, $actions->last()->actor_id);
        self::assertSame($actions[2]->id, $actions->last()->request_id);
        self::assertNotSame($actions[2]->actor_id, $approver->id);
        self::assertSame($actions[2]->evidence_stamp, $actions->last()->evidence_stamp);
        $this->assertDatabaseHas('scholarship_suppressions', ['action_id' => $actions->first()->id, 'clearance_id' => $actions->last()->id]);
        self::assertStringNotContainsString($actor->email, $actions->toJson());
        self::assertStringNotContainsString($approver->password, $actions->toJson());
        $this->get('/scholarships/control-sample')->assertOk()->assertDontSee('Internal evidence only');
    }

    public function test_authorized_pdf_citation_has_evidence_and_needs_current_source_destination(): void
    {
        $this->staff('administrator');
        $source = $this->fixture['source'];
        $route = '/admin/collection/'.$source;
        $proposal = ['action' => 'request', 'id' => $source, 'evidence' => 'Synthetic permission for transcription', 'method' => 'transcription', 'interval' => 60, 'confirm' => 1];
        $this->post('/admin/sources', ['method' => 'document'] + $proposal)->assertSessionHasErrors('method');
        $this->post('/admin/sources', ['automatic' => 1] + $proposal)->assertSessionHasErrors('automatic');
        $this->post('/admin/sources', ['access_mode' => 'fetch'] + $proposal)->assertStatus(422);
        $this->post('/admin/sources', $proposal)->assertRedirect();
        $grant = DB::table('source_requests')->where('source_id', $source)->sole()->id;
        $this->staff('administrator');
        $this->post('/admin/sources', ['action' => 'approve', 'id' => $source, 'proposal' => $grant, 'confirm' => 1])->assertRedirect();
        $this->get('/admin/sources')->assertSee('PDF page reference');
        $data = ['proposal' => $grant, 'page' => 'Page 4', 'evidence' => 'Tuition award for enrolled students', 'confirm' => 1,
            'transcription' => "Title: Test PDF award\nProgram ID: TEST-PDF\nCycle: 2030\nDescription: Synthetic test only\nBenefits: Tuition\nEligibility: Students\nDeadline: 2030-01-31\nOpen: yes\nRequirement: Enrolment"];
        $this->post($route, ['confirm' => 1, 'document' => UploadedFile::fake()->create('test.pdf', 1)])->assertStatus(422);
        $this->post($route, ['proposal' => $grant + 1] + $data)->assertSessionHas('status', 'blocked');
        $this->post($route, ['page' => ''] + $data)->assertSessionHasErrors('page');
        $this->post($route, $data)->assertSessionHas('status', 'review');
        $this->post($route, $data)->assertSessionHas('status', 'duplicate');
        $this->get('/admin/collection')->assertOk()->assertSee('transcription')->assertSee('Page 4');
        $record = DB::table('scholarship_revisions')->where('title', 'Test PDF award')->sole();
        $this->path = '/admin/reviews/'.$record->id;
        $this->get($this->path)->assertOk()->assertSee('Page 4')->assertSee($data['evidence']);
        $this->post($this->path, $this->form('publish'))->assertStatus(409);
        $this->assertDatabaseMissing('publication_state', ['scholarship_id' => $record->scholarship_id]);
        $link = DB::table('scholarship_links')->where('revision_id', $record->id)->sole();
        config(['discovery.collection_enabled' => true, 'discovery.monitor_urls' => [$link->original_url]]);
        $this->mock(PublicTransport::class)->shouldReceive('get')->once()->with($link->original_url, $link->original_url, 0)->andReturn(['status' => 200, 'body' => '']);
        $this->post($this->path.'/destination', ['link' => $link->id, 'confirm' => 1, 'stamp' => $this->form('publish')['stamp']])->assertRedirect();
        $this->staff('reviewer');
        $this->post($this->path, $this->form('publish'))->assertRedirect();
        $this->assertDatabaseHas('publication_state', ['scholarship_id' => $record->scholarship_id, 'status' => 'published']);
    }
}
