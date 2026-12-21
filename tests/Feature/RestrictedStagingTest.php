<?php

namespace Tests\Feature;

use App\Http\Middleware\RestrictedStaging;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class RestrictedStagingTest extends TestCase
{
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
