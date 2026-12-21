<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\CatalogFixture;
use Tests\TestCase;

final class ProviderPageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['discovery.directory_only' => true]);
    }

    private function student(): User
    {
        $student = User::factory()->create();
        DB::table('role_user')->insert(['user_id' => $student->id, 'role_id' => DB::table('roles')->where('name', 'student')->value('id')]);

        return $student;
    }

    public function test_directory_replaces_discovery_without_mutating_previous_records(): void
    {
        $old = CatalogFixture::create('directory-old');
        DB::table('scholarship_providers')->where('id', $old['provider'])->update(['name' => 'DEMO · Old']);
        $this->get('/')->assertOk()->assertSee('Official scholarship pages')->assertDontSee('DEMO')->assertDontSee('Open now');
        $this->get('/search')->assertOk()->assertSee('8 official pages')->assertDontSee('DEMO')->assertDontSee('Tracker');
        $this->get('/search?q=davao')->assertSee('2 official pages')->assertDontSee('OWWA Scholarship Programs');
        $id = DB::table('provider_types')->where('name', 'Foundation')->value('id');
        $this->get('/search?type[]='.$id)->assertSee('SM Foundation')->assertSee('1 official page');
        $this->get('/search?q=DEMO')->assertSee('No matching provider pages');
        $this->get('/scholarships/directory-old')->assertNotFound();
        $this->actingAs($this->student())->get('/search?matches=1')->assertRedirect('/search');
        $this->post('/save/directory-old')->assertNotFound();
        $this->get('/notifications')->assertOk()->assertDontSee('DEMO');
        $this->assertDatabaseHas('scholarships', ['id' => $old['id']]);
    }

    public function test_official_destinations_require_confirmation_and_respect_pause(): void
    {
        foreach (config('provider_pages') as $key => $page) {
            $path = "/provider-pages/$key/visit";
            $data = ['confirm' => 1, 'version' => hash('sha256', $page['url']), 'url' => 'https://example.test/'];
            $this->post($path, $data)->assertStatus(303)->assertRedirect($page['url']);
        }
        $this->post($path, [])->assertSessionHasErrors('confirm');
        $this->post($path, ['confirm' => 1])->assertStatus(409);
        $this->post('/provider-pages/unknown/visit', $data)->assertNotFound();
        DB::table('operational_controls')->insert(['scope' => 'outbound', 'paused' => true, 'actor_id' => User::factory()->create()->id, 'reason' => 'Test pause']);
        $this->get('/search')->assertSee('temporarily paused')->assertDontSee('Visit official page');
        $this->post($path, $data)->assertStatus(409);
    }

    public function test_bookmarks_require_verification_and_are_private_and_idempotent(): void
    {
        $path = '/provider-pages/owwa/bookmark';
        $this->post($path, ['action' => 'save'])->assertRedirect('/login');
        $student = $this->student();
        $other = $this->student();
        $other->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($other)->post($path, ['action' => 'save'])->assertRedirect('/email/verify');
        $other->markEmailAsVerified();
        $this->actingAs($student)->post('/provider-pages/unknown/bookmark', ['action' => 'save'])->assertNotFound();
        foreach ([1, 2] as $attempt) {
            $this->post($path, ['action' => 'save', 'user_id' => $other->id])->assertRedirect('/search');
        }
        $this->assertSame(1, DB::table('saved_provider_pages')->where('user_id', $student->id)->count());
        $this->get('/saved')->assertSee('OWWA Scholarship Programs');
        $this->post('/privacy/export', ['current_password' => 'password'])->assertJsonPath('saved_provider_pages.0.page_key', 'owwa');
        $this->actingAs($other)->get('/saved')->assertSee('No saved pages yet');
        $this->post($path, ['action' => 'remove', 'user_id' => $student->id]);
        $this->actingAs($student)->get('/saved')->assertSee('OWWA Scholarship Programs');
        $this->post($path, ['action' => 'remove', 'library' => 1])->assertRedirect('/saved');
        $this->get('/saved')->assertSee('No saved pages yet');
    }
}
