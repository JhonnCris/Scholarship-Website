<?php

namespace Tests\Feature;

use App\Catalog\Catalog;
use App\Discovery\OfficialCalls;
use App\Discovery\PublicTransport;
use App\Discovery\StoredAnnouncement;
use App\Identity\StudyConsent;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CatalogFixture;
use Tests\TestCase;

final class OfficialCallsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['discovery.official' => true, 'discovery.directory_only' => false, 'discovery.collection_enabled' => false]);
    }

    private function asStaff(?User $user = null): User
    {
        if (! $user) {
            $user = User::factory()->create();
            DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', 'administrator')->value('id')]);
        }
        $this->actingAs($user)->withSession(['staff_id' => $user->id, 'staff_verified_at' => time()]);

        return $user;
    }

    public function test_research_is_private_and_does_not_enable_unapproved_collections(): void
    {
        CatalogFixture::create('not-official');
        $this->get('/')->assertOk()->assertSee('Open now')->assertDontSee('AD ASTRA');
        $this->get('/providers')->assertOk()->assertSee('Davao City eScholar');
        $this->get('/search')->assertOk()->assertDontSee('France Excellence–DOST')->assertDontSee('NASCENT SAS')->assertDontSee('Public Health')->assertDontSee('LCCK')->assertDontSee('Stipendium Hungaricum')->assertDontSee('SM College Scholarship')->assertDontSee('not-official');
        $this->get('/scholarships/not-official')->assertNotFound();
        $this->post('/admin/sources/official/sm-college')->assertRedirect();
        $this->asStaff();
        $this->get('/admin/sources')->assertOk()->assertSee('France Excellence–DOST')->assertSee('NASCENT SAS')->assertSee('Public Health')->assertSee('20:00 PHT')->assertSee('LCCK')->assertSee('R52')->assertSee('Fee hold')->assertSee('Stipendium Hungaricum')->assertSee('DCWD College Scholarships')->assertSee('On hold')->assertSee('Closed');
        $this->post('/admin/sources/official/dcwd-2027')->assertStatus(409);
        $this->post('/admin/sources/official/lcck')->assertStatus(409);
        foreach (config('research_leads.records') as $id => [$status,$references,$provider,$program,$period,$date,$facts,$hold,$level,$route]) {
            self::assertNotContains('', [$provider, $program, $period, $date, $facts, $hold, $level, $route]);
            self::assertArrayNotHasKey($id, OfficialCalls::eligible());
            self::assertContains($status, ['Open', 'Upcoming', 'Closed', 'Pending']);
            foreach (explode(' ', $references) as $id) {
                self::assertStringStartsWith('https://', config('research_leads.sources.'.$id));
            }
        }
        foreach (OfficialCalls::eligible() as $key => $draft) {
            $fields = OfficialCalls::citation($key, $draft, 1, 'Parser check only');
            $input = app(StoredAnnouncement::class)->transcription($fields['transcription']);
            self::assertSame($draft['deadline'], $input['deadline']);
            self::assertSame($key, $input['identifier']);
            self::assertSame($draft['instructions'], $input['instructions']);
            $this->assertDatabaseMissing('scholarship_providers', ['registry_key' => 'official-'.$key]);
        }
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_verified_cycle_transitions_to_closed_without_resurfacing_demo_records(bool $timed): void
    {
        $now = now('Asia/Manila')->addDay();
        $call = ['provider' => 'Fixture foundation', 'title' => 'Fixture entry award', 'area' => 'Selected locations', 'cycle' => 'test',
            'url' => 'https://official.example.test/award', 'benefits' => 'Tuition', 'eligibility' => 'Entry students only', 'entry' => true,
            'level' => 'Senior high school', 'type' => 'Foundation', 'terms' => 'Local test fixture only', 'opens' => $now->toDateString(), 'deadline' => $now->toDateString()];
        $call['regions'] = ['XI'];
        if ($timed) {
            $call['deadline_at'] = $now->copy()->setTime(20, 0)->utc()->toIso8601String();
        }
        $call['instructions'] = 'Check the sample provider intake.';
        config(['official_calls' => ['sample' => $call]]);
        $fake = $this->mock(PublicTransport::class);
        $fake->shouldReceive('get')->once()->with($call['url'], $call['url'], 0)->andReturn(['status' => 200]);
        $first = $this->asStaff();
        $path = '/admin/sources/official/sample';
        $base = ['evidence' => 'Synthetic fixture in a test transaction only.', 'version' => OfficialCalls::version($call), 'confirm' => 1];
        $request = $base + ['action' => 'propose', 'expires' => $now->copy()->addDays(20)->toDateString()];
        $this->post($path, $request)->assertSessionHasErrors('permission');
        $this->post($path, $request + ['permission' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $r = DB::table('source_requests')->where('reviewed_url', $call['url'])->sole();
        $approval = ['id' => $r->source_id, 'action' => 'approve', 'proposal' => $r->id, 'confirm' => 1];
        $this->post('/admin/sources', $approval)->assertRedirect()->assertSessionHasNoErrors();
        $this->asStaff($first);
        $this->get('/admin/sources')->assertOk()->assertSee('Send to verification');
        $this->post($path, $base + ['action' => 'submit', 'proposal' => $r->id])->assertRedirect()->assertSessionHas('status', 'Evidence processing result · review');
        $rev = DB::table('scholarship_revisions')->where('title', $call['title'])->sole();
        $this->get('/search')->assertDontSee($call['title']);
        $review = '/admin/reviews/'.$rev->id;
        $view = $this->get($review)->assertOk();
        $link = DB::table('scholarship_links')->where('revision_id', $rev->id)->sole();
        $this->post($review.'/destination', ['stamp' => $view->viewData('stamp'), 'confirm' => 1, 'link' => $link->id])->assertRedirect();
        $view = $this->get($review)->assertOk();
        $publish = ['action' => 'publish', 'previous' => 0, 'confirm' => 1, 'notes' => 'Local verification only', 'stamp' => $view->viewData('stamp'), 'checks' => array_fill_keys($view->viewData('checks'), 1)];
        $this->post($review, ['confirm' => false] + $publish)->assertSessionHasErrors('confirm');
        $this->post($review, $publish)->assertRedirect()->assertSessionHasNoErrors();
        $listing = app(Catalog::class)->visible()->where('revision_id', $rev->id)->sole();
        $foundation = DB::table('scholarship_categories')->where('name', 'Private foundations')->sole()->id;
        $government = DB::table('scholarship_categories')->where('name', 'Government')->sole()->id;
        $this->get('/search?q=Fixture&categories[]='.$foundation)->assertOk()->assertSee($call['title']);
        $this->get('/search?categories[]='.$government)->assertOk()->assertDontSee($call['title']);
        $davao = DB::table('regions')->where('name', 'XI')->sole()->id;
        $this->get('/search?regions[]='.$davao)->assertOk()->assertSee($call['title']);
        $this->get('/')->assertOk()->assertSee($call['title']);
        $this->get('/search?status[]=upcoming')->assertSee($call['title']);
        $this->get('/search?status[]=open')->assertDontSee($call['title']);
        $this->get('/scholarships/'.$listing->slug)->assertSee('Upcoming')->assertDontSee('Apply with provider');
        $this->travelTo($now->copy()->startOfDay()->utc());
        $this->get('/search?status[]=open')->assertSee($call['title']);
        $student = User::factory()->create();
        DB::table('role_user')->insert(['user_id' => $student->id, 'role_id' => DB::table('roles')->where('name', 'student')->value('id')]);
        StudyConsent::record($student->id, 'adult_terms');
        StudyConsent::record($student->id, 'study_granted');
        DB::table('student_profiles')->insert(['user_id' => $student->id, 'year_level' => 3, 'education_level_id' => DB::table('education_levels')->where('name', 'Undergraduate')->value('id')]);
        $this->actingAs($student)->get('/search?matches=1')->assertOk()->assertDontSee($call['title']);
        DB::table('student_profiles')->where('user_id', $student->id)->update(['year_level' => null, 'education_level_id' => DB::table('education_levels')->where('name', 'Senior high school')->value('id')]);
        $this->get('/search?matches=1')->assertOk()->assertSee($call['title']);
        $this->get('/scholarships/'.$listing->slug)->assertOk()->assertSee($call['instructions']);
        $this->post('/save/'.$listing->slug)->assertRedirect();
        $this->get('/saved')->assertOk()->assertSee($call['title']);
        if ($timed) {
            $this->get('/scholarships/'.$listing->slug)->assertSee('20:00 PHT');
            $this->travelTo($now->copy()->setTime(20, 0)->utc());
            $this->get('/search?status[]=open')->assertDontSee($call['title']);
            $this->get('/search?status[]=closed')->assertSee($call['title']);
        }
        $this->travelTo($now->copy()->addDay()->startOfDay()->utc());
        $this->get('/search?status[]=open')->assertDontSee($call['title']);
        $this->get('/search?matches=1')->assertDontSee($call['title']);
        $this->get('/search?status[]=closed')->assertSee($call['title'])->assertSee('Closed');
        $this->get('/scholarships/'.$listing->slug)->assertOk()->assertSee('Applications closed')->assertDontSee('Apply with provider')->assertDontSee('Potential match');
        $this->travelTo($now->copy()->addDays(8)->utc());
        $this->get('/scholarships/'.$listing->slug)->assertNotFound();
        $this->asStaff($first);
        $base['evidence'] = 'Reviewed the original test announcement again after expiry.';
        $this->post($path, $base + ['action' => 'submit', 'proposal' => $r->id])->assertSessionHas('status', 'Evidence processing result · review');
        $this->post($path, $base + ['action' => 'submit', 'proposal' => $r->id])->assertSessionHas('status', 'Evidence processing result · duplicate');
        self::assertSame(2, DB::table('scholarship_revisions')->where('scholarship_id', $listing->id)->count());
        $this->get('/scholarships/'.$listing->slug)->assertNotFound();
        config(['official_calls' => []]);
        $this->get('/scholarships/'.$listing->slug)->assertNotFound();
    }
}
