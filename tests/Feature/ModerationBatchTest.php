<?php

namespace Tests\Feature;

use App\Http\Controllers\ReviewController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\CatalogFixture;
use Tests\TestCase;

final class ModerationBatchTest extends TestCase
{
    use DatabaseTransactions;

    private function staff(string $role = 'administrator'): User
    {
        $user = User::factory()->create();
        DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', $role)->sole()->id]);
        $this->actingAs($user)->withSession(['staff_id' => $user->id, 'staff_verified_at' => time()]);

        return $user;
    }

    private function drafts(): array
    {
        config(['discovery.directory_only' => false, 'discovery.official' => false]);
        $actor = $this->staff();
        $ids = [];
        foreach (['active', 'past'] as $window) {
            $fixture = CatalogFixture::create('moderation-'.$window);
            $id = $fixture['revision'];
            $ids[] = $id;
            DB::table('publication_state')->where('scholarship_id', $fixture['id'])->update(['status' => 'draft', 'published_at' => null]);
            DB::table('scholarship_revisions')->where('id', $id)->update(['title' => 'Moderation '.$window, 'deadline_date' => now('Asia/Manila')->addDays($window === 'past' ? -2 : 2)->toDateString()]);
            $url = 'https://provider.example.test/grants';
            $link = DB::table('scholarship_links')->insertGetId(['revision_id' => $id, 'purpose' => 'source', 'original_url' => $url, 'final_url' => $url, 'health' => 'operational', 'checked_at' => now(), 'valid_until' => now()->addDay()]);
            DB::table('approved_application_destinations')->insert(['link_id' => $link, 'exact_url' => $url, 'approved_by' => $actor->id, 'approved_at' => now(), 'expires_at' => now()->addDay()]);
        }
        $this->get('/scholarships/moderation-active')->assertNotFound();
        $this->get('/scholarships/moderation-past')->assertNotFound();
        $queue = $this->get('/admin/reviews?application=open')->assertOk()->assertSee('Moderation active')->assertDontSee('Moderation past');
        self::assertGreaterThanOrEqual(2, $queue->viewData('pendingCount'));
        $preview = $this->get('/admin/reviews/bulk?'.http_build_query(['selected' => $ids]))->assertOk()->assertSee('Moderation active')->assertSee('Moderation past');
        $items = [];
        foreach ($preview->viewData('reviews') as $review) {
            $items[$review['item']->id] = ['stamp' => $review['stamp'], 'previous' => 0];
        }

        return ['action' => 'publish', 'selected' => $ids, 'items' => $items, 'notes' => 'Synthetic group decision', 'confirm' => 1,
            'checks' => array_fill_keys(ReviewController::CHECKS, 1)];
    }

    public function test_confirmed_group_is_atomic_and_closed_cycles_are_silent(): void
    {
        $data = $this->drafts();
        [$active, $past] = $data['selected'];
        $url = '/admin/reviews/bulk';
        $this->post($url, ['confirm' => 0] + $data)->assertSessionHasErrors('confirm');
        $this->post($url, ['checks' => []] + $data)->assertSessionHasErrors('checks.provider');
        $stale = $data;
        $stale['items'][$past]['stamp'] = str_repeat('f', 64);
        $this->post($url, $stale)->assertStatus(409);
        $this->assertDatabaseMissing('review_actions', ['revision_id' => $active]);
        $this->get('/scholarships/moderation-active')->assertNotFound();
        $this->post($url, $data)->assertRedirect('/admin/reviews')->assertSessionHasNoErrors();
        $this->get('/scholarships/moderation-active')->assertOk();
        $this->get('/scholarships/moderation-past')->assertOk()->assertSee('Closed');
        $this->get('/admin/reviews?state=published&application=closed')->assertSee('Moderation past')->assertDontSee('Moderation active');
        $this->assertDatabaseHas('scholarship_events', ['revision_id' => $active, 'kind' => 'publication']);
        $this->assertDatabaseMissing('scholarship_events', ['revision_id' => $past, 'kind' => 'publication']);
        foreach ([$active, $past] as $id) {
            $this->assertDatabaseHas('review_actions', ['revision_id' => $id, 'action' => 'publish', 'actor_id' => auth()->id()]);
        }
    }

    public function test_rejection_requires_authorized_recent_mfa_and_never_publishes(): void
    {
        $data = ['action' => 'reject'] + $this->drafts();
        $url = '/admin/reviews/bulk';
        $this->staff('student');
        $this->post($url, $data)->assertForbidden();
        $this->staff('reviewer');
        $this->post($url, $data)->assertForbidden();
        $this->staff();
        $this->withSession(['staff_verified_at' => time() - 301])->post($url, $data)->assertForbidden();
        $this->withSession(['staff_verified_at' => time()])->post($url, $data)->assertRedirect('/admin/reviews')->assertSessionHasNoErrors();
        $this->get('/admin/reviews?state=rejected')->assertOk()->assertSee('Moderation past')->assertSee('Moderation active');
        $this->get('/admin/reviews')->assertDontSee('Moderation active')->assertDontSee('Moderation past');
        $this->get('/scholarships/moderation-active')->assertNotFound();
        $this->get('/scholarships/moderation-past')->assertNotFound();
        foreach ($data['selected'] as $id) {
            $this->assertDatabaseHas('review_actions', ['revision_id' => $id, 'action' => 'reject', 'actor_id' => auth()->id()]);
        }
    }
}
