<?php

namespace Tests\Feature;

use App\Discovery\InitialCatalog;
use App\Identity\MailjetTransport;
use App\Identity\StudentErasure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class ReleaseAccountTest extends TestCase
{
    use DatabaseTransactions;

    public function test_release_is_closed_by_default_and_rejects_the_staging_database(): void
    {
        $this->app['env'] = 'production';
        config(['app.release_enabled' => false]);
        $this->get('/register')->assertStatus(503);
        config(['app.release_enabled' => true, 'database.monster_staging' => true,
            'staging.sender_domain' => 'iskolink.abrdns.com', 'mail.from.address' => 'accounts@iskolink.abrdns.com',
            'mail.mailers.mailjet.key' => 'fixture', 'mail.mailers.mailjet.secret' => 'fixture']);
        self::assertFalse(MailjetTransport::configured());
        config(['app.erasure_enabled' => true]);
        self::assertFalse(StudentErasure::enabled());
        config(['database.monster_staging' => false]);
        self::assertTrue(StudentErasure::enabled());
        config(['app.erasure_enabled' => false]);
        self::assertFalse(StudentErasure::enabled());
        self::assertTrue(MailjetTransport::configured());
        config(['discovery.catalog_approved' => false]);
        self::assertFalse(InitialCatalog::enabled());
        config(['discovery.catalog_approved' => true]);
        self::assertTrue(InitialCatalog::enabled());
        config(['initial_scholarships' => []]);
        self::assertFalse(InitialCatalog::enabled());
    }

    public function test_disposable_inbox_registration_expiry_resend_throttle_and_recovery(): void
    {
        self::assertTrue(app()->environment('testing') && config('mail.default') === 'array'
            && DB::connection()->getDatabaseName() === 'iskolink_test');
        $inbox = Mail::mailer('array')->getSymfonyTransport()->messages();
        $email = 'release-inbox@example.test';
        $origin = 'https://iskolink-beta-i81t.onrender.com';
        $link = static function (int $index, string $path) use ($inbox, $email, $origin) {
            $message = $inbox->get($index)->getOriginalMessage();
            self::assertTrue($message->getTo()[0]->getAddress() === $email);
            preg_match_all('~href="([^"]+)"~i', $message->getHtmlBody(), $matches);
            foreach ($matches[1] as $value) {
                if (str_starts_with($value, $origin.$path)) {
                    return html_entity_decode($value);
                }
            }
            self::fail('Expected HTTPS action missing');
        };
        $password = bin2hex(random_bytes(20));
        $this->post($origin.'/register', ['adult' => '1', 'terms' => '1', 'first_name' => 'Test',
            'last_name' => 'Student', 'email' => $email, 'password' => $password, 'password_confirmation' => $password])
            ->assertRedirect('/email/verify');
        $original = $link(0, '/email/verify/');
        $this->travel(61)->minutes();
        $this->get($original)->assertForbidden();
        for ($i = 0; $i < 3; $i++) {
            $this->post($origin.'/email/verification-notification')->assertRedirect('/email/verify');
        }
        $this->post($origin.'/email/verification-notification')->assertStatus(429);
        self::assertCount(4, $inbox);
        $fresh = $link(3, '/email/verify/');
        $this->get($fresh)->assertRedirect('/study');
        $this->get($fresh)->assertForbidden();
        $this->travelBack();
        $this->post($origin.'/logout');
        $this->post($origin.'/forgot-password', ['email' => $email])->assertSessionHas('inbox');
        $reset = $link(4, '/reset-password/');
        $this->get($reset)->assertOk();
        $password = bin2hex(random_bytes(22));
        $fields = ['email' => $email, 'token' => basename(parse_url($reset, PHP_URL_PATH)),
            'password' => $password, 'password_confirmation' => $password];
        $this->post($origin.'/reset-password', $fields)->assertRedirect('/login');
        $this->post($origin.'/reset-password', $fields)->assertSessionHasErrors('email');
        $this->post($origin.'/login', compact('email', 'password'))->assertRedirect('/profile');
        $this->get($origin.'/profile')->assertOk();
        $this->post($origin.'/profile', ['name' => 'Updated Student'])->assertRedirect('/profile');
        self::assertSame('Updated Student', auth()->user()->fresh()->name);
        foreach ([0, 1] as $value) {
            $this->post($origin.'/notifications/preferences', ['updates' => $value])->assertRedirect('/notifications');
            $this->get($origin.'/notifications')->assertOk()->assertViewHas('updates', (bool) $value);
        }
    }
}
