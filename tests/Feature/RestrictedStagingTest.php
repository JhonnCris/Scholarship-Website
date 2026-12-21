<?php

namespace Tests\Feature;

use App\Http\Middleware\RestrictedStaging;
use App\Identity\BetaInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class RestrictedStagingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guest_grants_are_separate_scoped_and_revocable(): void
    {
        $key = bin2hex(random_bytes(32));
        $email = BetaInvitation::email('guest01');
        $user = User::factory()->create(['email' => $email]);
        DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', 'student')->sole()->id]);
        BetaInvitation::issue('guest01', hash('sha256', $key), time() + 3600);
        self::assertSame($email, BetaInvitation::resolve('guest01', $key));
        self::assertNull(BetaInvitation::resolve('guest02', $key));
        self::assertNull(BetaInvitation::resolve('guest01', str_repeat('b', 64)));
        config(['app.url' => 'https://qa.example.test', 'app.debug' => false, 'app.erasure_enabled' => false, 'discovery.official' => true,
            'discovery.collection_enabled' => false, 'session.secure' => true, 'session.encrypt' => true,
            'staging.access_digest' => hash('sha256', random_bytes(32)), 'mail.default' => 'array']);
        $this->app['env'] = 'staging';
        $this->withServerVariables(['PHP_AUTH_USER' => 'guest01', 'PHP_AUTH_PW' => $key]);
        $host = 'https://qa.example.test';
        $this->get($host.'/')->assertOk()->assertSee('Private beta')->assertDontSee('Create account');
        $this->get($host.'/login')->assertOk()->assertSee($email)->assertSee('readonly')->assertDontSee('Forgot password?');
        $this->get($host.'/register')->assertNotFound();
        $this->post($host.'/register')->assertNotFound();
        foreach (['/profile', '/study', '/privacy', '/admin', '/admin/login', '/search?matches=1', '/tracker', '/forgot-password'] as $path) {
            $this->get($host.$path)->assertForbidden();
        }
        $this->post($host.'/login', ['email' => 'other@example.test'])->assertForbidden();
        $this->post($host.'/tracker/private')->assertForbidden();
        $this->post($host.'/save/example', ['name' => 'not accepted'])->assertStatus(422);
        $this->get($host.'/search?q=private%40example.test')->assertStatus(422);
        $this->getJson($host.'/scholarships/unpublished-test')->assertNotFound();
        $this->actingAs($user)->get($host.'/saved')->assertOk()->assertDontSee('Personal tracker');
        $this->actingAs(User::factory()->create())->get($host.'/saved')->assertForbidden();
        DB::table('users')->where('id', $user->id)->update(['account_status' => 'disabled']);
        $this->get($host.'/')->assertUnauthorized();
        DB::table('users')->where('id', $user->id)->update(['account_status' => 'active']);
        BetaInvitation::revoke('guest01');
        $this->get($host.'/')->assertUnauthorized();
    }

    public function test_staging_reports_exception_type_without_raw_exception_data(): void
    {
        $this->app['env'] = 'staging';
        Log::shouldReceive('error')->once()->with('Application failure', ['type' => \RuntimeException::class]);
        report(new \RuntimeException('Synthetic private detail'));
    }

    public function test_beta_denies_missing_credentials_insecure_sessions_and_unsafe_modes(): void
    {
        $this->app['env'] = 'staging';
        $secret = bin2hex(random_bytes(32));
        $gate = new RestrictedStaging;
        $next = fn () => response('Private');
        config(['app.url' => 'https://qa.example.test', 'app.debug' => false, 'app.erasure_enabled' => false, 'discovery.official' => true,
            'discovery.collection_enabled' => false, 'session.secure' => true, 'session.encrypt' => true,
            'staging.access_digest' => null, 'mail.default' => 'array']);
        $request = Request::create('https://qa.example.test/login');
        self::assertSame(503, $gate->handle($request, $next)->getStatusCode());
        config(['staging.access_digest' => hash('sha256', $secret)]);
        self::assertSame(401, $gate->handle($request, $next)->getStatusCode());
        self::assertSame(503, $gate->handle(Request::create('http://qa.example.test/'), $next)->getStatusCode());
        $request->headers->set('PHP_AUTH_USER', 'tester');
        $request->headers->set('PHP_AUTH_PW', str_repeat('0', 64));
        self::assertSame(401, $gate->handle($request, $next)->getStatusCode());
        $request->headers->set('PHP_AUTH_PW', $secret);
        $response = $gate->handle($request, $next);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('noindex', $response->headers->get('X-Robots-Tag'));
        self::assertSame(503, $gate->handle(Request::create('https://other.example.test/'), $next)->getStatusCode());
        foreach (['session.http_only' => false, 'session.domain' => '.example.test', 'session.same_site' => 'none',
            'mail.alerts_enabled' => true, 'mail.default' => 'smtp', 'discovery.automatic_publication' => true] as $setting => $value) {
            $old = config($setting);
            config([$setting => $value]);
            self::assertSame(503, $gate->handle($request, $next)->getStatusCode(), $setting);
            config([$setting => $old]);
        }
        config(['discovery.collection_enabled' => true]);
        self::assertSame(503, $gate->handle($request, $next)->getStatusCode());
    }

    public function test_support_links_are_optional_and_hide_invalid_destinations(): void
    {
        foreach (['', 'mailto:user@demo.example', 'invalid@example.org?bcc=other'] as $bad) {
            config(['discovery.safety_contact' => $bad]);
            $this->get('/login')->assertOk()->assertDontSee('Contact IskoLink support');
        }
        config(['discovery.safety_contact' => 'support@example.test']);
        foreach (['/terms', '/privacy-notice', '/login', '/forgot-password'] as $path) {
            $this->get($path)->assertOk()->assertSee('mailto:support@example.test', false);
        }
    }
}
