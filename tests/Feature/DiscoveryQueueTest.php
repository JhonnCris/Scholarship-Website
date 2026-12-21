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
        $password = bin2hex(random_bytes(20));
        $admin = User::factory()->create(['password'=>$password]);
        $otp = app(\PragmaRX\Google2FA\Google2FA::class);
        $secret = $otp->generateSecretKey(32);
        DB::table('staff_factors')->insert(['user_id'=>$admin->id,'encrypted_secret'=>encrypt($secret,false),'enrolled_at'=>now(),'last_step'=>0]);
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
        $this->actingAs($student)->post('/admin/sources/feed/'.$ids[0], ['confirm' => 1, 'decision' => 'accept'])->assertForbidden();
        auth()->logout();
        $this->post('/admin/login',['email'=>$admin->email,'password'=>$password,'factor'=>$otp->getCurrentOtp($secret)])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin')->assertOk()->assertSee('new scholarship announcements');
        $this->get('/admin/sources')->assertOk()->assertSee('Import blocked')->assertSee('2031-03-05');
        foreach ([1, 2] as $index) {
            $this->post('/admin/sources/feed/'.$ids[$index], ['confirm' => 1, 'decision' => 'accept'])->assertStatus(409);
        }
        foreach (['accept', 'delete', 'reject', 'reject'] as $index => $action) {
            $this->post('/admin/sources/feed/'.$ids[$index], ['confirm' => 1, 'decision' => $action])->assertRedirect('/admin/sources');
        }
        self::assertSame(0, FeedInbox::pending()->count());
        $this->post('/admin/sources/feed/'.$ids[0], ['confirm' => 1, 'decision' => 'accept'])->assertStatus(409);
        self::assertTrue(InitialCatalog::collected($ids[0]));
        $revision = DB::table('scholarship_revisions')->where('snapshot_id', $ids[0])->sole();
        $this->assertDatabaseMissing('publication_state', ['scholarship_id' => $revision->scholarship_id]);
        $review = '/admin/reviews/'.$revision->id;
        $slug = DB::table('scholarships')->where('id',$revision->scholarship_id)->sole()->slug;
        $this->get('/scholarships/'.$slug)->assertNotFound();
        $provider=DB::table('scholarship_providers')->where('registry_key','feed-addu')->sole();
        DB::table('provider_follows')->insert(['provider_id'=>$provider->id,'user_id'=>$student->id]);
        $this->actingAs($student)->post($review,['action'=>'publish'])->assertForbidden();
        $this->actingAs($admin);
        $view=$this->get($review)->assertOk();
        $link=DB::table('scholarship_links')->where('revision_id',$revision->id)->sole();
        $transport->shouldReceive('get')->once()->with($link->original_url,$link->original_url,0)->andReturn(['status'=>200]);
        $this->post($review.'/destination',['stamp'=>$view->viewData('stamp'),'confirm'=>1,'link'=>$link->id])->assertRedirect();
        $view=$this->get($review)->assertOk();
        $this->post($review,['action'=>'publish','previous'=>0,'confirm'=>1,'notes'=>'Controlled hosted announcement','stamp'=>$view->viewData('stamp'),'checks'=>array_fill_keys($view->viewData('checks'),1)])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($student)->get('/scholarships/'.$slug)->assertOk()->assertSee('Sample Scholarship 0');
        $this->get('/search?q=Sample')->assertSee('Sample Scholarship 0')->assertDontSee('Sample Scholarship 3');
        $this->artisan('isko:announcements')->assertExitCode(0);
        $this->assertDatabaseHas('notifications',['user_id'=>$student->id,'type'=>'publication']);
        $this->get('/notifications')->assertOk()->assertSee('Sample Scholarship 0');
        $this->assertDatabaseCount('publication_state',1);
    }

}
