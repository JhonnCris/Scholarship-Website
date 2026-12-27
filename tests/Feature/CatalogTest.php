<?php

namespace Tests\Feature;

use App\Catalog\Catalog;
use App\Catalog\Outbound;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\CatalogFixture;
use Tests\TestCase;

final class CatalogTest extends TestCase
{
    use DatabaseTransactions;

    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        $this->data = CatalogFixture::create('catalog-test');
    }

    public function test_public_index_is_stateless_and_warm_cache_matches_cold(): void
    {
        config(['discovery.cache_index' => true, 'cache.prefix' => 'index-test-'.bin2hex(random_bytes(6))]);
        $cold = $this->getJson('/catalog-index.json')->assertOk()->assertHeaderMissing('Set-Cookie');
        $cold->assertJsonFragment(['slug' => 'catalog-test']);
        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.route('details', 'catalog-test').'</loc>', false);
        $this->getJson('/catalog-index.json')->assertExactJson($cold->json());
        foreach ($cold->json('rows') as $row) {
            self::assertSame([], array_intersect(['evidence_url', 'instructions', 'reviewer_id', 'email'], array_keys($row)));
        }
        DB::table('publication_state')->where('scholarship_id', $this->data['id'])->update(['status' => 'unpublished']);
        $this->get('/scholarships/catalog-test')->assertNotFound();
        $this->travel(16)->seconds();
        $this->getJson('/catalog-index.json')->assertOk()->assertJsonMissing(['slug' => 'catalog-test']);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/scholarships/catalog-test');
    }

    public function test_visibility_search_and_withdrawal(): void
    {
        $this->get('/')->assertOk()->assertSee('Latest opportunities');
        $region = DB::table('regions')->where('name', 'XI')->value('id');
        $this->get('/search?q=STEM&status[]=open&regions[]='.$region.'&sort=relevance')->assertOk()->assertSee('/scholarships/catalog-test', false);
        $this->get('/search?program=Medicine')->assertStatus(422);
        $this->get('/search?status[]=bogus')->assertStatus(422);
        $this->get('/scholarships/catalog-test')->assertOk()->assertSee('Automatically verified');
        DB::table('publication_state')->where('scholarship_id', $this->data['id'])->update(['status' => 'unpublished']);
        $this->get('/scholarships/catalog-test')->assertNotFound();
        $this->get('/search')->assertDontSee('/scholarships/catalog-test', false);
    }

    public function test_manila_midnight_and_unknown_deadline(): void
    {
        $today = now('Asia/Manila');
        $r = DB::table('scholarship_revisions')->where('id', $this->data['revision']);
        $q = app(Catalog::class)->visible()->where('id', $this->data['id']);
        $r->update(['deadline_date' => null]);
        self::assertSame('unknown', $q->first()->availability);
        $r->update(['deadline_date' => $today->toDateString()]);
        self::assertSame('open', $q->first()->availability);
        $this->travelTo($today->copy()->addDay()->startOfDay()->utc());
        self::assertSame('closed', app(Catalog::class)->visible()->where('id', $this->data['id'])->first()->availability);
    }

    public function test_provider_email_needs_human_review_matching_source_and_current_approval(): void
    {
        $url = 'https://provider.example.test/grants';
        $reviewer = User::factory()->create()->id;
        $revision = $this->data['revision'];
        $instruction = 'Email: grants@provider.example.test';
        $record = DB::table('scholarship_revisions')->where('id', $revision);
        $record->update(['instructions' => $instruction]);
        $id = DB::table('scholarship_links')->insertGetId(['revision_id' => $revision, 'purpose' => 'source', 'original_url' => $url, 'final_url' => $url, 'health' => 'operational', 'checked_at' => now(), 'valid_until' => now()->addDay()]);
        DB::table('approved_application_destinations')->insert(['link_id' => $id, 'exact_url' => $url, 'approved_by' => $reviewer, 'approved_at' => now(), 'expires_at' => now()->addDay()]);
        $path = '/scholarships/catalog-test';
        $this->get($path)->assertDontSee('Email provider');
        DB::table('scholarship_verification_records')->insert(['revision_id' => $revision, 'method' => 'human', 'reviewer_id' => $reviewer, 'status' => 'verified', 'checked_at' => now(), 'expires_at' => now()->addDay()]);
        $this->get($path)->assertDontSee('Email provider');
        $source = DB::table('source_snapshots')->where('id', $this->data['snap']);
        $source->update(['passage' => $instruction]);
        $this->get($path)->assertSee('Email provider')->assertSee('Before you apply');
        $link = app(Outbound::class)->approved(app(Catalog::class)->forSlug('catalog-test')->first(), 'contact');
        $payload = ['confirm' => 1, 'host' => $link->host, 'version' => $link->version];
        $leave = '/leave/catalog-test/contact/'.$id;
        $this->post($leave, $payload)->assertStatus(303)->assertHeader('Location', 'mailto:grants@provider.example.test');
        foreach (['Email: wrong@other.example.test', $instruction.'?bcc=extra@example.test', 'Email: changed@provider.example.test'] as $new) {
            $record->update(['instructions' => $new]);
            $source->update(['passage' => $new]);
            $this->post($leave, $payload)->assertStatus(409);
        }
        $record->update(['instructions' => $instruction]);
        $source->update(['passage' => $instruction]);
        DB::table('approved_application_destinations')->where('link_id', $id)->update(['revoked_at' => now()]);
        $this->post($leave, $payload)->assertStatus(409);
        $this->get($path)->assertDontSee('Email provider');
    }

    public function test_messenger_only_uses_a_checked_and_approved_destination(): void
    {
        $url = 'https://m.me/synthetic.provider';
        $id = DB::table('scholarship_links')->insertGetId(['revision_id' => $this->data['revision'], 'purpose' => 'application', 'original_url' => $url, 'final_url' => $url, 'health' => 'operational', 'checked_at' => now(), 'valid_until' => now()->addDay()]);
        $this->get('/scholarships/catalog-test')->assertDontSee('Message provider on Messenger');
        DB::table('approved_application_destinations')->insert(['link_id' => $id, 'exact_url' => $url, 'approved_by' => User::factory()->create()->id, 'approved_at' => now(), 'expires_at' => now()->addDay()]);
        $this->get('/scholarships/catalog-test')->assertSee('Message provider on Messenger')->assertDontSee($url);
        DB::table('scholarship_links')->where('id', $id)->update(['checked_at' => now()->subHours(7)]);
        $this->get('/scholarships/catalog-test')->assertDontSee('Message provider on Messenger');
    }

    public function test_approved_destination_is_checked_again(): void
    {
        $url = 'https://apply.example.test/program';
        $id = DB::table('scholarship_links')->insertGetId(['revision_id' => $this->data['revision'], 'purpose' => 'application', 'original_url' => $url, 'final_url' => $url, 'health' => 'operational', 'checked_at' => now(), 'valid_until' => now()->addDay()]);
        DB::table('approved_application_destinations')->insert(['link_id' => $id, 'exact_url' => $url, 'approved_by' => User::factory()->create()->id, 'approved_at' => now(), 'expires_at' => now()->addDay()]);
        $path = '/leave/catalog-test/application/'.$id;
        $input = ['confirm' => 1, 'host' => 'apply.example.test', 'url' => 'https://other.example.test'];
        $this->get('/scholarships/catalog-test')->assertSee('apply.example.test')->assertDontSee($url);
        $this->post($path, $input)->assertStatus(409);
        $input['version'] = app(Outbound::class)->approved(app(Catalog::class)->visible()->where('slug', 'catalog-test')->first(), 'application')->version;
        $this->post($path, $input)->assertRedirect($url);
        DB::table('scholarship_links')->where('id', $id)->update(['checked_at' => now()->subHours(6)]);
        $this->post($path, $input)->assertStatus(409);
        DB::table('scholarship_risk_findings')->insert(['scholarship_id' => $this->data['id'], 'severity' => 'blocking', 'reason' => 'test', 'detected_at' => now()]);
        $this->post($path, $input)->assertNotFound();
        $this->get('/scholarships/catalog-test')->assertNotFound();
    }
}
