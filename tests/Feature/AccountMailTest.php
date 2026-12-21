<?php

namespace Tests\Feature;

use App\Http\Controllers\AccountController;
use App\Identity\MailjetTransport;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

final class AccountMailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['staging.allow_account_mail' => true, 'staging.mail_recipients' => ['student@demo.example.edu'], 'staging.sender_domain' => 'demo.example.edu',
            'mail.mailers.mailjet.key' => 'test-only', 'mail.mailers.mailjet.secret' => 'mock-secret', 'mail.from.address' => 'sender@demo.example.edu',
            'cache.default' => 'array', 'mail.default' => 'array']);
        self::assertFalse(MailjetTransport::configured());
        $this->app['env'] = 'staging';
    }

    public function test_staging_requires_explicit_opt_in_and_isolated_default_even_with_complete_credentials(): void
    {
        Http::fake();
        self::assertTrue(MailjetTransport::configured());
        config(['staging.allow_account_mail' => false]);
        self::assertFalse(MailjetTransport::available());
        config(['staging.allow_account_mail' => true, 'mail.default' => 'smtp']);
        self::assertFalse(MailjetTransport::available());
        Http::assertNothingSent();
    }

    public function test_beta_refuses_unapproved_registration_before_storage(): void
    {
        Http::fake();
        self::assertTrue(MailjetTransport::permitsRecipient('Student@demo.example.edu'));
        $email = 'unapproved@demo.example.edu';
        $password = bin2hex(random_bytes(20));
        $request = \Illuminate\Http\Request::create('/register', 'POST', [
            'email' => $email, 'password' => $password, 'password_confirmation' => $password,
            'first_name' => 'Test', 'last_name' => 'Student', 'adult' => '1', 'terms' => 'on',
        ]);
        try {
            app(AccountController::class)->register($request);
            self::fail('Unapproved registration was accepted');
        } catch (ValidationException $e) {
            self::assertSame('Please use the address approved for this private test.', $e->errors()['email'][0]);
        }
        self::assertFalse(User::where('email', $email)->exists());
        Http::assertNothingSent();
    }

    public function test_account_messages_use_https_and_preserve_the_signed_link_and_reset_token(): void
    {
        Http::fake(['https://api.mailjet.com/v3.1/send' => Http::response(['Messages' => [['Status' => 'success', 'To' => [['MessageID' => 42]]]]], 200)]);
        $user = new User(['email' => 'student@demo.example.edu']);
        $user->id = 46;
        $user->sendEmailVerificationNotification();
        $user->sendPasswordResetNotification('fake-reset-token');

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('test-only:mock-secret'))
            && $r['Messages'][0]['TrackClicks'] === 'disabled'
            && $r['Messages'][0]['TrackOpens'] === 'disabled'
            && $r['Messages'][0]['To'] === [['Email' => $user->email]]
            && $r['Messages'][0]['From']['Email'] === config('mail.from.address')
            && str_contains($r['Messages'][0]['HTMLPart'], '/email/verify/46/')
            && str_contains($r['Messages'][0]['TextPart'], '/email/verify/46/')
            && str_contains($r['Messages'][0]['TextPart'], 'signature=')
            && str_contains($r['Messages'][0]['HTMLPart'], 'signature='));
        Http::assertSent(fn (Request $r) => str_contains($r['Messages'][0]['HTMLPart'], '/reset-password/fake-reset-token'));
    }

    public function test_beta_rejects_personal_senders_and_unapproved_recipients(): void
    {
        config(['mail.from.address' => 'example@gmail.com', 'staging.sender_domain' => 'gmail.com']);
        self::assertFalse(MailjetTransport::available());
        config(['mail.from.address' => 'sender@demo.example.edu', 'staging.sender_domain' => 'demo.example.edu']);
        $user = new User(['email' => 'outsider@demo.example.edu']);
        $user->id = 45;
        $this->expectException(TransportException::class);
        try {
            $user->sendEmailVerificationNotification();
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_partial_configuration_stays_off(): void
    {
        config(['mail.from.address' => 'hello@example.com']);
        self::assertFalse(MailjetTransport::available());
        config(['mail.from.address' => 'sender@demo.example.edu', 'mail.mailers.mailjet.key' => '']);
        self::assertFalse(MailjetTransport::available());
    }

    public function test_recipient_limit_prevents_sixth_request(): void
    {
        Http::fake(['*' => Http::response(['Messages' => [['Status' => 'success', 'To' => [['MessageID' => 42]]]]], 200)]);
        $user = new User(['email' => 'student@demo.example.edu']);
        $user->id = 47;
        for ($i = 0; $i < 5; $i++) {
            $user->sendEmailVerificationNotification();
        }
        $this->expectException(TransportException::class);
        try {
            $user->sendEmailVerificationNotification();
        } finally {
            Http::assertSentCount(5);
        }
    }

    public function test_provider_failure_does_not_disclose_the_response(): void
    {
        Http::fake(['*' => Http::response(['Messages' => [['Status' => 'error', 'Errors' => ['private provider response']]]], 200)]);
        $student = new User(['email' => 'student@demo.example.edu']);
        $student->id = 45;
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Account mail was not accepted.');
        $student->sendEmailVerificationNotification();
    }
}
