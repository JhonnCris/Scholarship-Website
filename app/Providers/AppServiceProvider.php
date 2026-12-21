<?php

namespace App\Providers;

use App\Identity\MailjetTransport;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Mail::extend('mailjet', fn () => new MailjetTransport);
        // Only student account messages opt in. Staff and other QA mail stay isolated.
        VerifyEmail::toMailUsing(fn ($user, $url) => $this->accountMessage()
            ->subject('Verify your IskoLink email')
            ->greeting('Confirm your IskoLink account')
            ->line('You received this email because someone entered your address when creating a student account on IskoLink.')
            ->line('Open this link in the browser where you signed in to finish setting up your student account. It expires in '.config('auth.verification.expire', 60).' minutes.')
            ->action('Verify email address', $url)
            ->line('If the link expires, sign in to IskoLink and select Resend email.')
            ->line('If you did not create this account, ignore this email.'));
        ResetPassword::toMailUsing(fn ($user, $token) => $this->accountMessage()
            ->subject('Reset your IskoLink password')
            ->line('Someone requested a password reset for your IskoLink account.')
            ->action('Reset password', route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]))
            ->line('If you did not request this, ignore this email.'));
    }

    private function accountMessage(): MailMessage
    {
        return (new MailMessage)->mailer(MailjetTransport::configured() ? 'mailjet' : config('mail.default'));
    }
}
