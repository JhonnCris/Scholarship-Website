<?php

namespace Tests\Feature;

use App\Discovery\Collection;
use App\Discovery\FeedInbox;
use App\Discovery\InitialCatalog;
use App\Discovery\PublicTransport;
use App\Discovery\ReviewAlerts;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\CatalogFixture;
use Tests\TestCase;

final class DiscoveryQueueTest extends TestCase
{
    use DatabaseTransactions;

    public function test_public_syndication_is_private_until_staff_review(): void
    {
        config(['discovery.official' => true, 'discovery.directory_only' => false, 'discovery.collection_enabled' => true]);
        $student = User::factory()->create();
        $admin = User::factory()->create();
        foreach (['administrator' => $admin, 'student' => $student] as $role => $user) {
            DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', $role)->sole()->id]);
        }
        $body = '<rss><channel>';
        foreach (['Deadline: March 5, 2031', 'Deadline: April 3, 2001', 'Pay PHP 500', 'Other example'] as $n => $description) {
            $body .= "<item><title>Applications open for Sample Scholarship $n</title><link>https://www.addu.edu.ph/grant-$n/</link><description>$description</description></item>";
        }
        $body .= '<item><title>Scholarship applications</title><link>https://untrusted.example.test/</link></item><item><title>Concert</title></item></channel></rss>';
        $transport = $this->mock(PublicTransport::class);
        $transport->shouldReceive('get')->twice()->with(FeedInbox::SOURCES['addu'][0], FeedInbox::SOURCES['addu'][0])
            ->andReturn(['status' => 200, 'body' => $body]);
        $feeds = app(FeedInbox::class);
        self::assertSame(4, $feeds->scan('addu'));
        self::assertNull($feeds->scan('addu'));
        Cache::store('database')->forget('syndication:addu');
        self::assertSame(0, $feeds->scan('addu'));
        $ids = FeedInbox::pending()->orderBy('snap.id')->pluck('snap.id');
        self::assertCount(4, $ids);
        $this->get('/search')->assertDontSee('Sample Scholarship');
        $this->getJson('/admin/scholarship-notifications')->assertUnauthorized();
        $this->actingAs($student)->get('/search')->assertOk()->assertDontSee('Back to admin');
        $this->getJson('/admin/scholarship-notifications')->assertForbidden();
        $this->actingAs($student)->post('/admin/sources/feed/'.$ids[0], ['confirm' => 1, 'decision' => 'accept'])->assertForbidden();
        $this->actingAs($admin)->withSession(['staff_id' => $admin->id, 'staff_verified_at' => time()]);
        $this->get('/admin')->assertOk()->assertSee('new scholarship announcements');
        $before = $this->getJson('/admin/scholarship-notifications')->assertOk()->assertJsonPath('discoveries', 4)->json('pending');
        $this->get('/admin/sources')->assertOk()->assertSee('Import blocked')->assertSee('2031-03-05');
        foreach ([1, 2] as $index) {
            $this->post('/admin/sources/feed/'.$ids[$index], ['confirm' => 1, 'decision' => 'accept'])->assertStatus(409);
        }
        foreach (['accept', 'delete', 'reject', 'reject'] as $index => $action) {
            $this->post('/admin/sources/feed/'.$ids[$index], ['confirm' => 1, 'decision' => $action])->assertRedirect('/admin/sources');
        }
        self::assertSame(0, FeedInbox::pending()->count());
        $this->getJson('/admin/scholarship-notifications')->assertExactJson(['discoveries' => 0, 'pending' => $before + 1]);
        $this->post('/admin/sources/feed/'.$ids[0], ['confirm' => 1, 'decision' => 'accept'])->assertStatus(409);
        self::assertTrue(InitialCatalog::collected($ids[0]));
        $revision = DB::table('scholarship_revisions')->where('snapshot_id', $ids[0])->sole();
        $this->assertDatabaseMissing('publication_state', ['scholarship_id' => $revision->scholarship_id]);
        $this->get('/admin/reviews/'.$revision->id)->assertOk();
    }

    public function test_authorized_scheduled_feed_notifies_only_staff_once_and_waits_for_approval(): void
    {
        config(['discovery.official' => true, 'discovery.directory_only' => false, 'discovery.collection_enabled' => false]);
        $source = CatalogFixture::create('owner-scheduled-feed')['source'];
        $admin = User::factory()->create();
        $student = User::factory()->create();
        foreach (['administrator' => $admin, 'student' => $student] as $role => $user) {
            DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', $role)->sole()->id]);
        }
        $url = 'https://provider.example.test';
        $proposal = DB::table('source_requests')->insertGetId(['source_id' => $source, 'requested_by' => $admin->id,
            'reviewed_url' => $url, 'permission_evidence' => 'Synthetic feed authorization', 'method' => 'structured',
            'access_mode' => 'fetch', 'adapter_version' => 'structured-v1', 'policy_version' => 'registry-v1',
            'interval_minutes' => 60, 'expires_at' => now()->addDay()]);
        $item = ['@type' => 'Scholarship', 'identifier' => 's2030', 'cycle' => '2030', 'name' => 'Pending ecology grant',
            'open' => true, 'description' => 'Ecology tuition subsidy', 'eligibility' => 'Ecology majors',
            'benefits' => 'Tuition', 'opens' => '2030-04-01', 'deadline' => '2030-04-30'];
        $transport = $this->mock(PublicTransport::class);
        $transport->shouldReceive('get')->twice()->with($url, $url, 1048576)
            ->andReturn(['status' => 200, 'body' => json_encode($item, JSON_THROW_ON_ERROR)]);
        $transport->shouldReceive('get')->once()->with($url, $url, 0)->andReturn(['status' => 200]);
        $worker = app(Collection::class);
        self::assertSame('blocked', $worker->replay($source, 'scheduled', null, true));
        DB::table('source_approvals')->insert(['request_id' => $proposal, 'approved_by' => $admin->id]);
        self::assertSame('blocked', $worker->replay($source, 'scheduled', null, true));
        config(['discovery.collection_enabled' => true]);
        self::assertSame('blocked', $worker->replay($source, 'scheduled', null, true));
        config(['initial_scholarships' => ['R01' => ['url' => $url, 'provider' => 'Sample Science Council']]]);
        $this->artisan('isko:scan-stored')->assertSuccessful();
        $revision = DB::table('scholarship_revisions')->where('title', $item['name'])->sole();
        self::assertSame($item['opens'], $revision->opens_on);
        $key = ReviewAlerts::TYPE.':'.$revision->id;
        $this->assertDatabaseHas('source_collection_runs', ['request_id' => $proposal, 'outcome' => 'review', 'trigger_type' => 'scheduled']);
        $this->assertDatabaseMissing('publication_state', ['scholarship_id' => $revision->scholarship_id]);
        $this->assertDatabaseMissing('notifications', ['deduplication_key' => $key, 'user_id' => $student->id]);
        self::assertSame('early', $worker->replay($source, 'scheduled', null, true));
        DB::table('scan_schedule')->where('source_id', $source)->update(['next_scan' => now()->subMinute()]);
        self::assertSame('duplicate', $worker->replay($source, 'scheduled', null, true));
        self::assertSame(1, DB::table('notifications')->where('deduplication_key', $key)->where('user_id', $admin->id)->count());
        $slug = DB::table('scholarships')->where('id', $revision->scholarship_id)->sole()->slug;
        $this->get('/search?q=ecology')->assertOk()->assertDontSee($item['name']);
        $this->get('/scholarships/'.$slug)->assertNotFound();
        $review = '/admin/reviews/'.$revision->id;
        $this->actingAs($student)->post($review, ['action' => 'publish'])->assertForbidden();
        $this->actingAs($admin)->withSession(['staff_id' => $admin->id, 'staff_verified_at' => time()]);
        $this->get('/admin')->assertOk()->assertSee('New scholarships for review')->assertSee($item['name']);
        $beforePublish = $this->getJson('/admin/scholarship-notifications')->assertOk()->json('pending');
        $view = $this->get($review)->assertOk();
        $link = DB::table('scholarship_links')->where('revision_id', $revision->id)->sole();
        $this->post($review.'/destination', ['stamp' => $view->viewData('stamp'), 'confirm' => 1, 'link' => $link->id])->assertRedirect();
        $view = $this->get($review)->assertOk();
        $this->post($review, ['action' => 'publish', 'previous' => 0, 'confirm' => 1, 'notes' => 'Verified synthetic fixture',
            'stamp' => $view->viewData('stamp'), 'checks' => array_fill_keys($view->viewData('checks'), 1)])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/admin')->assertOk()->assertDontSee($item['name']);
        $this->getJson('/admin/scholarship-notifications')->assertJsonPath('pending', $beforePublish - 1);
        $this->get('/scholarships/'.$slug)->assertOk()->assertSee($item['name']);
        $this->assertDatabaseHas('review_actions', ['revision_id' => $revision->id, 'actor_id' => $admin->id, 'action' => 'publish']);
    }
}
