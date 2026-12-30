<?php

namespace Tests\Feature;

use App\Models\User;
use App\VisitorPresence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class VisitorTest extends TestCase
{
    use DatabaseTransactions;

    public function test_browser_privacy_signals_exclude_counts_and_heartbeats(): void
    {
        config(['cache.default' => 'array', 'cache.prefix' => 'private-'.bin2hex(random_bytes(6))]);
        foreach (['Sec-GPC', 'DNT'] as $signal) {
            $this->get('/help', [$signal => '1'])->assertOk()->assertDontSee('visitor-presence')
                ->assertSessionMissing('visit_day');
            $this->post('/visitor-presence', [], [$signal => '1', 'X-Requested-With' => 'XMLHttpRequest'])->assertNoContent();
        }
        self::assertNull(cache('traffic:'.now('Asia/Manila')->toDateString().':views'));
        self::assertSame(0, VisitorPresence::count());
    }

    public function test_live_presence_is_private_deduplicated_and_expires(): void
    {
        config(['cache.default' => 'database']);
        config(['cache.prefix' => 'presence-test-'.bin2hex(random_bytes(6))]);
        $headers = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->getJson('/admin/visitors/active')->assertUnauthorized();
        $this->get('/help')->assertSee('visitor-presence')->assertSee('data-recorded');
        self::assertSame(1, VisitorPresence::count());
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post('/visitor-presence', [], $headers)->assertNoContent();
        $this->post('/visitor-presence', [], $headers)->assertNoContent();
        self::assertSame(1, VisitorPresence::count());
        $this->travel(60)->seconds();
        session()->regenerate();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post('/visitor-presence', [], $headers + ['User-Agent' => 'ExampleBot'])->assertNoContent();
        self::assertSame(1, VisitorPresence::count());
        $this->post('/visitor-presence', [], $headers)->assertNoContent();
        self::assertSame(2, VisitorPresence::count());
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/admin/visitors/active')->assertForbidden();
        DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', 'super_administrator')->sole()->id]);
        $this->withSession(['staff_id' => $user->id])->get('/help')->assertDontSee('visitor-presence');
        $this->travel(61)->seconds();
        $this->post('/visitor-presence', [], $headers)->assertNoContent();
        $this->getJson('/admin/visitors/active')->assertOk()->assertJsonPath('active', 1);
        $this->travel(60)->seconds();
        $this->getJson('/admin/visitors/active')->assertOk()->assertJsonPath('active', 0);
    }

    public function test_daily_visits_and_page_views_are_aggregate_and_staff_only(): void
    {
        config(['cache.default' => 'database']);
        $this->travelTo(now('Asia/Manila')->setDate(2031, 3, 9)->setTime(23, 59));
        $this->get('/admin/visitors')->assertRedirect('/login');
        $this->get('/help')->assertOk();
        $this->get('/terms')->assertOk();
        $this->get('/help', ['User-Agent' => 'ExampleBot'])->assertOk();
        $this->get('/help', ['Purpose' => 'prefetch'])->assertOk();
        $this->get('/scholarships/nonexistent')->assertNotFound();
        self::assertSame(1, cache('traffic:2031-03-09:visits'));
        self::assertSame(2, cache('traffic:2031-03-09:views'));
        $this->travel(2)->minutes();
        $this->get('/help')->assertOk();
        self::assertSame(1, cache('traffic:2031-03-10:visits'));
        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin/visitors')->assertForbidden();
        DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', 'super_administrator')->sole()->id]);
        $this->withSession(['staff_id' => $user->id])->get('/help')->assertOk();
        $this->get('/admin/visitors')->assertOk()->assertSee('Traffic overview')
            ->assertDontSee($user->email)->assertViewHas('days', fn ($days) => $days->count() === 7 && $days->sum('views') === 3);
        $this->getJson('/admin/visitors/active')->assertOk()->assertJsonCount(7, 'days')
            ->assertJsonPath('days.0.visits', 1)->assertJsonPath('days.0.views', 1)
            ->assertJsonPath('days.1.views', 2)->assertJsonPath('days.2.views', null)
            ->assertJsonStructure(['active', 'asOf'])->assertDontSee($user->email);
    }
}
