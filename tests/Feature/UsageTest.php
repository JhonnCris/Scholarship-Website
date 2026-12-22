<?php

namespace Tests\Feature;

use App\Http\Middleware\UsageMeter;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class UsageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_usage_is_restricted_and_warns_on_monthly_and_daily_limits(): void
    {
        $this->travelTo(now('UTC')->setDate(2031, 3, 9)->setTime(12, 0));
        $key = bin2hex(random_bytes(12));
        config(['cache.prefix' => $key, 'mail.mailers.mailjet.key' => $key, 'mail.mailers.mailjet.secret' => 'hidden-test-secret']);
        Http::fake(['api.mailjet.com/*' => Http::response(['Count' => 2, 'Data' => [
            ['Timeslice' => '2031-03-09T00:00:00Z', 'MessageSentCount' => 190],
            ['Timeslice' => '2031-03-08T00:00:00Z', 'MessageSentCount' => 10],
        ]])]);
        $this->get('/admin/usage')->assertRedirect('/login');
        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin/usage')->assertForbidden();
        Http::assertNothingSent();
        DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', 'super_administrator')->sole()->id]);
        $this->get('/admin/usage')->assertForbidden();
        $this->withSession(['staff_id' => $user->id, 'staff_verified_at' => time()]);
        UsageMeter::sample(10, 5000);
        $this->post('/admin/usage', ['operations' => 159995, 'build' => 500])->assertRedirect(route('usage'));
        UsageMeter::sample(5, 1000);
        $this->get('/admin/usage')->assertOk()->assertSee('160,000')->assertSee('80% used · Near limit')
            ->assertSee('95% used · Critical')->assertSee('100% used · At limit')->assertSee('PostgreSQL')
            ->assertDontSee('hidden-test-secret')->assertDontSee($key);
        $this->post('/admin/usage', ['build' => -1])->assertSessionHasErrors('build');
        Cache::store('database')->put('usage:providers:2031-03', [
            'operations' => ['value' => 190123, 'at' => now()->timestamp],
            'hours' => ['value' => 12, 'at' => now()->timestamp - 4000],
            'bandwidth' => ['value' => 1.25, 'at' => now()->timestamp],
            'build' => ['value' => 13, 'at' => now()->timestamp],
        ], now()->addMonth());
        $this->get('/admin/usage')->assertOk()->assertSee('190,123')->assertDontSee('160,000')
            ->assertSee('Prisma API')->assertDontSee('Prisma API · Stale')->assertSee('Render estimate · Stale')
            ->assertSee('Render API')->assertDontSee('Update provider readings');
        $this->travel(1)->month();
        $this->get('/admin/usage')->assertOk()->assertDontSee('160,000')->assertSee('No reading');
    }
}
