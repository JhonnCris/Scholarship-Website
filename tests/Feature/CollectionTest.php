<?php

namespace Tests\Feature;

use App\Discovery\AutomaticPublication;
use App\Discovery\Collection;
use App\Discovery\Decision;
use App\Discovery\PublicTransport;
use App\Models\User;
use App\Trust\ExactDestination;
use App\Trust\LinkMonitor;
use App\Trust\MonitorApprovedLinks;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\CatalogFixture;
use Tests\TestCase;

final class CollectionTest extends TestCase
{
    use DatabaseTransactions;

    private int $source;

    private function approve(string $method = 'structured'): void
    {
        $fixture = CatalogFixture::create('adapter');
        $this->source = $fixture['source'];
        self::assertSame('blocked', app(Collection::class)->replay($this->source));
        $request = DB::table('source_requests')->insertGetId(['source_id' => $this->source, 'requested_by' => User::factory()->create()->id,
            'reviewed_url' => 'https://provider.example.test', 'permission_evidence' => 'Synthetic test permit', 'method' => $method, 'interval_minutes' => 60,
            'adapter_version' => $method.'-v1', 'policy_version' => 'registry-v1', 'expires_at' => now()->addDay()]);
        DB::table('source_approvals')->insert(['request_id' => $request, 'approved_by' => User::factory()->create()->id]);
    }

    public function test_legacy_sitemap_permission_cannot_run(): void
    {
        $this->approve('sitemap');
        self::assertSame('blocked', app(Collection::class)->replay($this->source));
    }

    private function evidence(string $body): void
    {
        DB::table('source_snapshots')->insert(['source_id' => $this->source, 'passage' => $body, 'original_url' => 'https://provider.example.test',
            'observed_at' => now()->subSecond(), 'content_hash' => hash('sha256', $body)]);
    }

    public function test_legacy_document_permission_cannot_run(): void
    {
        $this->approve('document');
        self::assertSame('blocked', app(Collection::class)->replay($this->source));
    }

    public function test_ambiguous_deadline_rejected_and_missing_eligibility_stays_private(): void
    {
        $this->approve();
        $worker = app(Collection::class);
        $item = ['@type' => 'Scholarship', 'identifier' => 'pending', 'name' => 'Uncertain award', 'cycle' => '2032', 'description' => 'Synthetic fixture', 'deadline' => '03/04/2032'];
        $this->evidence(json_encode($item));
        self::assertSame('failed', $worker->replay($this->source));
        $this->assertDatabaseMissing('scholarship_revisions', ['title' => 'Uncertain award']);
        $item['deadline'] = '2032-04-03';
        $this->evidence(json_encode($item));
        self::assertSame('review', $worker->replay($this->source));
        $row = DB::table('scholarship_revisions')->where('title', 'Uncertain award')->sole();
        self::assertNull($row->eligibility);
        $this->assertDatabaseMissing('publication_state', ['scholarship_id' => $row->scholarship_id]);
    }

    public function test_revision_cycle_and_repeat_delivery(): void
    {
        $this->approve();
        $worker = app(Collection::class);
        $data = ['@type' => 'Scholarship', 'identifier' => 'STEM42', 'cycle' => '2027', 'description' => 'Synthetic test', 'name' => 'Science', 'requirements' => ['Enrollment']];
        $this->evidence(json_encode($data));
        self::assertSame('review', $worker->replay($this->source));
        self::assertSame('early', $worker->replay($this->source, 'scheduled'));
        self::assertSame('duplicate', $worker->replay($this->source));
        $candidate = DB::table('extracted_candidates')->join('scholarship_revisions', 'id', '=', 'revision_id')->where('title', 'Science')->sole();
        self::assertNull($candidate->deadline_date);
        $this->assertDatabaseMissing('publication_state', ['scholarship_id' => $candidate->scholarship_id]);
        $data['benefits'] = 'Tuition';
        $this->evidence(json_encode($data));
        self::assertSame('review', $worker->replay($this->source));
        $this->assertDatabaseHas('scholarship_revisions', ['scholarship_id' => $candidate->scholarship_id, 'revision_number' => 2]);
        $data['cycle'] = '2028';
        $this->evidence(json_encode($data));
        self::assertSame('review', $worker->replay($this->source));
        $this->assertDatabaseHas('scholarships', ['cycle' => '2028']);
        DB::table('scholarship_sources')->where('id', $this->source)->update(['approval' => 'suspended']);
        self::assertSame('blocked', $worker->replay($this->source));
    }

    public function test_controlled_fixture_requires_independent_exact_destinations(): void
    {
        $this->approve();
        DB::table('source_requests')->where('source_id', $this->source)->update(['automatic' => true]);
        $this->travel(5)->seconds();
        $this->evidence(json_encode(['@type' => 'Scholarship', 'identifier' => 'FEED1', 'cycle' => '2030', 'description' => 'Test only', 'name' => 'Eligible fixture',
            'instructions' => 'Apply at approved site', 'benefits' => 'Tuition', 'eligibility' => 'Students', 'open' => true,
            'deadline' => now('Asia/Manila')->addDays(14)->toDateString(), 'applicationUrl' => 'https://provider.example.test/apply']));
        app(Collection::class)->replay($this->source);
        $id = DB::table('scholarship_revisions')->where('title', 'Eligible fixture')->sole()->id;
        config(['discovery.validated_adapters' => ['structured-v1']]);
        $engine = app(AutomaticPublication::class);
        self::assertSame(Decision::Blocked, $engine->publish($id));
        foreach (DB::table('scholarship_links')->where('revision_id', $id)->get() as $link) {
            DB::table('scholarship_links')->where('id', $link->id)->update(['final_url' => $link->original_url, 'health' => 'operational', 'checked_at' => now(), 'valid_until' => now()->addDay()]);
            DB::table('approved_application_destinations')->insert(['link_id' => $link->id, 'exact_url' => $link->original_url, 'approved_by' => User::factory()->create()->id, 'approved_at' => now(), 'expires_at' => now()->addDay()]);
        }
        config(['discovery.mode' => 'controlled', 'discovery.automatic_publication' => true]);
        self::assertSame(Decision::Blocked, $engine->publish($id));
        $this->get('/search?q=Eligible%20fixture')->assertDontSee('View details');
    }

    public function test_link_timeout_and_unsafe_redirect(): void
    {
        $fixture = CatalogFixture::create('link-test');
        $url = 'https://provider.example.test/grant';
        $link = DB::table('scholarship_links')->insertGetId(['revision_id' => $fixture['revision'], 'purpose' => 'application', 'original_url' => $url]);
        DB::table('approved_application_destinations')->insert(['link_id' => $link, 'exact_url' => $url, 'approved_by' => User::factory()->create()->id, 'approved_at' => now(), 'expires_at' => now()->addDay()]);
        $monitor = app(LinkMonitor::class);
        self::assertSame('unavailable', $monitor->observe($link, null, null, 5000));
        self::assertSame('unavailable', $monitor->observe($link, 429, $url, 200));
        $this->get('/scholarships/link-test')->assertOk();
        self::assertSame('operational', $monitor->observe($link, 200, $url, 100));
        self::assertSame('suspicious', $monitor->observe($link, 200, $url, 100, ['https://other.example.test/redirect']));
        self::assertSame('blocked', $monitor->observe($link, 200, $url, 100));
        $this->get('/scholarships/link-test')->assertNotFound();
        $this->assertDatabaseHas('scholarship_events', ['revision_id' => $fixture['revision'], 'kind' => 'unsafe']);
    }

    public function test_rss_fetch_authorization_and_backoff(): void
    {
        $this->approve('rss');
        $url = 'https://provider.example.test';
        $fake = $this->mock(PublicTransport::class);
        $feed = "<rss><channel><item><title>Local scholarship</title><description>Program ID: STEM\nCycle: 2031\nDescription: Scholarship test\nRequirement: Transcript\nDeadline: 2031-01-10</description></item></channel></rss>";
        $fake->shouldReceive('get')->twice()->with($url, $url, 1048576)->andReturn(['status' => 429, 'retry' => '10800'], ['status' => 200, 'body' => $feed]);
        $runner = app(Collection::class);
        self::assertSame('blocked', $runner->replay($this->source, 'scheduled', null, true));
        config(['discovery.collection_enabled' => true]);
        self::assertSame('blocked', $runner->replay($this->source, 'scheduled', null, true));
        DB::table('source_requests')->where('source_id', $this->source)->update(['access_mode' => 'fetch']);
        self::assertSame('failed', $runner->replay($this->source, 'scheduled', null, true));
        $this->travel(2)->hours();
        self::assertSame('early', $runner->replay($this->source, 'scheduled', null, true));
        $this->travel(2)->hours();
        self::assertSame('review', $runner->replay($this->source, 'scheduled', null, true));
        $this->assertDatabaseHas('scholarship_revisions', ['title' => 'Local scholarship', 'deadline_date' => '2031-01-10']);
    }

    public function test_network_address_policy(): void
    {
        $client = new class(app(ExactDestination::class)) extends PublicTransport
        {
            public array $addresses = [];

            protected function addresses(string $host): array
            {
                return $this->addresses;
            }

            protected function request(string $url, string $host, string $ip, int $limit): array
            {
                return ['pinned' => $ip];
            }
        };
        $url = 'https://provider.example.test/page';
        foreach (['127.0.0.1', '10.1.2.3', '169.254.169.254', '::1', '192.168.0.1', '100.64.1.1'] as $ip) {
            $client->addresses = ['8.8.8.8', $ip];
            try {
                $client->get($url, $url);
                self::fail('Unsafe address');
            } catch (\DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $client->addresses = ['8.8.8.8'];
        self::assertSame('8.8.8.8', $client->get($url, $url)['pinned']);
        $this->expectException(\DomainException::class);
        $client->get($url.'?different', $url);
    }

    public function test_html_and_parser_breaker(): void
    {
        $this->approve('html');
        $worker = app(Collection::class);
        $this->evidence('<html><script type="application/ld+json">{"@type":"Scholarship","name":"Fixture","identifier":"grant","cycle":"2027","description":"Local only"}</script></html>');
        self::assertSame('review', $worker->replay($this->source));
        $this->evidence('<html><script type="application/ld+json">not valid</script></html>');
        for ($i = 0; $i < 3; $i++) {
            self::assertSame('failed', $worker->replay($this->source));
        }
        self::assertSame('paused', $worker->replay($this->source));
        self::assertSame(4, DB::table('snapshot_receipts')->join('source_snapshots', 'id', '=', 'snapshot_id')->where('source_id', $this->source)->count());
    }

    public function test_manual_check_is_bounded_to_exact_permission_and_fails_closed_on_outage_or_redirect(): void
    {
        $fixture = CatalogFixture::create('metadata-only');
        $url = 'https://provider.example.test/apply';
        $link = DB::table('scholarship_links')->insertGetId(['revision_id' => $fixture['revision'], 'purpose' => 'application', 'original_url' => $url]);
        DB::table('approved_application_destinations')->insert(['link_id' => $link, 'exact_url' => $url, 'approved_by' => User::factory()->create()->id, 'approved_at' => now()->subMinute(), 'expires_at' => now()->addDay()]);
        $mock = $this->mock(PublicTransport::class);
        $check = app(MonitorApprovedLinks::class);
        config(['discovery.collection_enabled' => true, 'discovery.monitor_urls' => []]);
        self::assertSame(0, $check->check($link));
        config(['discovery.monitor_urls' => [$url]]);
        $mock->shouldReceive('get')->once()->with($url, $url, 0)->andThrow(new \RuntimeException);
        $mock->shouldReceive('get')->once()->with($url, $url, 0)->andReturn(['status' => 302, 'location' => 'https://other.example.test/']);
        self::assertSame(1, $check->check($link));
        $this->assertDatabaseHas('scholarship_links', ['id' => $link, 'health' => 'unavailable', 'valid_until' => null]);
        self::assertSame(0, $check->check($link));
        $this->travel(20)->minutes();
        self::assertSame(1, $check->check($link));
        $this->assertDatabaseHas('scholarship_links', ['id' => $link, 'health' => 'suspicious', 'valid_until' => null]);
        $this->get('/scholarships/metadata-only')->assertNotFound();
    }
}
