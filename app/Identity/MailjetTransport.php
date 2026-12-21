<?php

namespace App\Identity;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

final class MailjetTransport extends AbstractTransport
{
    public static function configured(): bool
    {
        return ((app()->environment('production') && config('app.release_enabled') === true
            && ! config('database.monster_staging') && config('mail.from.address') === 'accounts@iskolink.abrdns.com')
            || (app()->environment('staging') && config('staging.allow_account_mail') === true
                && config('staging.mail_recipients') !== []))
            && config('mail.default') === 'array'
            && filled(config('staging.sender_domain'))
            && str_ends_with(strtolower((string) config('mail.from.address')), '@'.config('staging.sender_domain'))
            && ! in_array(config('staging.sender_domain'), ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'yahoo.com'], true)
            && filled(config('mail.mailers.mailjet.key'))
            && filled(config('mail.mailers.mailjet.secret'))
            && filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)
            && ! self::placeholder(config('mail.from.address'));
    }

    public static function available(): bool
    {
        if (app()->environment('staging', 'production')) {
            return self::configured();
        }

        return app()->environment('preflight') || app()->runningUnitTests()
            || ! in_array(config('mail.default'), ['array', 'log', 'mailjet'], true);
    }

    public static function permitsRecipient(string $address): bool
    {
        return self::configured() && ! self::placeholder($address)
            && filter_var($address, FILTER_VALIDATE_EMAIL)
            && (app()->environment('production') || in_array(strtolower($address), config('staging.mail_recipients'), true));
    }

    private static function placeholder(string $address): bool
    {
        return (bool) preg_match('/(?:@example\.(com|net|org)|\.(test|invalid|example|localhost))$/iD', $address);
    }

    public function __toString(): string
    {
        return 'mailjet';
    }

    protected function doSend(SentMessage $message): void
    {
        $mail = $message->getOriginalMessage();
        if (! self::configured() || ! $mail instanceof Email || count($mail->getTo()) !== 1 || ! is_string($mail->getHtmlBody())) {
            throw new TransportException('Account mail unavailable.');
        }

        $recipient = $mail->getTo()[0]->getAddress();
        if (! self::permitsRecipient($recipient)
            || RateLimiter::increment('account-mail:'.hash('sha256', strtolower($recipient)), 3600) > 5
            || RateLimiter::increment('account-mail:daily', 86400) > 180) {
            throw new TransportException('Account mail unavailable.');
        }

        $support = config('discovery.safety_contact');
        $reply = is_string($support) && filter_var($support, FILTER_VALIDATE_EMAIL) && ! preg_match('/[?#%]/', $support)
            ? ['ReplyTo' => ['Email' => $support]] : [];
        try {
            $response = Http::withBasicAuth(config('mail.mailers.mailjet.key'), config('mail.mailers.mailjet.secret'))
                ->acceptJson()->connectTimeout(3)->timeout(8)->withoutRedirecting()
                ->post('https://api.mailjet.com/v3.1/send', [
                    'Messages' => [[
                        ...$reply,
                        'From' => ['Name' => 'IskoLink', 'Email' => config('mail.from.address')],
                        'To' => [['Email' => $recipient]],
                        'Subject' => $mail->getSubject(),
                        'TextPart' => $mail->getTextBody() ?: trim(html_entity_decode(strip_tags($mail->getHtmlBody()), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                        'HTMLPart' => $mail->getHtmlBody(),
                        'TrackClicks' => 'disabled',
                        'TrackOpens' => 'disabled',
                    ]],
                ]);
        } catch (ConnectionException) {
            Log::warning('Account mail connection failed');
            throw new TransportException('Account mail connection failed.');
        }
        if (! $response->ok() || $response->json('Messages.0.Status') !== 'success' || ! $response->json('Messages.0.To.0.MessageID')) {
            Log::warning('Account mail was not accepted', ['status' => $response->status()]);
            throw new TransportException('Account mail was not accepted.');
        }
    }
}
