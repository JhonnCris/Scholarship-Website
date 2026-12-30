<?php

namespace App\Http\Controllers;

use App\Identity\BetaInvitation;
use App\Identity\MailjetTransport;
use App\Identity\StudyConsent;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AccountController extends Controller
{
    private const PASSWORD = ['required', 'string', 'confirmed', 'min:15', 'max:128'];

    private function email(Request $request): string
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:254']]);

        return strtolower(trim($data['email']));
    }

    public function register(Request $request): RedirectResponse
    {
        if ($request->input('adult') !== '1') {
            if ($request->expectsJson()) {
                throw ValidationException::withMessages(['adult' => 'Registration requires adult confirmation.']);
            }

            return redirect()->route('register')->withErrors(['adult' => 'Registration requires adult confirmation.']);
        }
        if (app()->environment('staging')) {
            if ($request->has('email')) {
                throw ValidationException::withMessages(['email' => 'Only invitation codes are accepted in this beta.']);
            }

            return $this->activateInvitation($request);
        }
        $email = $this->email($request);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => [app()->environment('production') ? 'exclude' : 'nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => [app()->environment('production') ? 'exclude' : 'nullable', 'string', 'max:15'],
            'password' => self::PASSWORD,
            'terms' => 'accepted',
        ]);
        $data['name'] = implode(' ', array_filter([
            $data['first_name'], $data['middle_name'] ?? null, $data['last_name'], $data['suffix'] ?? null,
        ], fn ($part) => $part !== null));
        if (mb_strlen($data['name']) > 100) {
            throw ValidationException::withMessages(['first_name' => 'Keep your full name within 100 characters, including spaces.']);
        }
        if (! MailjetTransport::available()) {
            throw ValidationException::withMessages(['email' => 'Registration is paused until email delivery is available.']);
        }
        try {
            $user = DB::transaction(function () use ($data, $email) {
                $user = User::query()->create(['name' => $data['name'], 'email' => $email, 'password' => $data['password']]);
                StudyConsent::record($user->id, 'adult_terms');
                $role = DB::table('roles')->where('name', 'student')->sole();
                DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('notification_preferences')->insert(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'This address cannot be registered. Try signing in or resetting your password.']);
        }
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('session_version', (int) $request->user()->session_version);

        return $this->resend($request);
    }

    public function resend(Request $request): RedirectResponse
    {
        $student = $request->user();
        if (! $student->hasVerifiedEmail() && MailjetTransport::available()) {
            $send = function () use ($student, $request) {
                try {
                    $student->sendEmailVerificationNotification();
                    $request->session()->flash('status', 'Verification email requested. Check your inbox and spam folder.');
                } catch (TransportExceptionInterface) {
                    $request->session()->flash('status', 'We couldn’t send the email. Your account is saved. Try resending later.');
                }
            };
            DB::afterCommit($send);
        }

        return redirect()->route('verification.notice');
    }

    private function activateInvitation(Request $request): RedirectResponse
    {
        abort_unless($request->attributes->has('betaGuest'), 403);
        $data = $request->validate([
            'invitation' => ['required', 'string', 'max:32'],
            'password' => self::PASSWORD,
            'terms' => 'accepted',
        ]);
        $code = strtolower(str_replace([' ', '-'], '', $data['invitation']));
        $user = DB::transaction(function () use ($code, $data) {
            $email = BetaInvitation::email('guest'.substr($code, 0, 2));
            /** @var User|null $user */
            $user = $email ? User::query()->where('email', $email)->lockForUpdate()->first() : null;
            if (! $user instanceof User || ! BetaInvitation::consume($user, $code)) {
                throw ValidationException::withMessages(['invitation' => 'Check your code. If you already used it, sign in with your tester number.']);
            }
            $user->forceFill(['password' => $data['password'], 'session_version' => $user->session_version + 1])->save();
            StudyConsent::record($user->id, 'adult_terms', StudyConsent::BETA_VERSION);

            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(['session_version' => (int) $user->session_version, 'beta_enrolled' => true]);

        return redirect()->route('search')->with('beta_number', substr($code, 0, 2));
    }

    public function login(Request $request): RedirectResponse
    {
        $invited = $request->attributes->has('betaGuest');
        if ($invited) {
            $number = $request->validate(['tester' => ['required', 'string', 'regex:/^0?[1-5]$/D']])['tester'];
            $email = BetaInvitation::email('guest0'.(int) $number);
            if (! $email || ! BetaInvitation::enrolled($email)) {
                throw ValidationException::withMessages(['tester' => 'Check your tester number and password. First visit? Create your account using your code.']);
            }
        } else {
            $email = $this->email($request);
            if (app()->environment('staging') && preg_match('/^isko-guest0[1-5]@example\.test$/D', $email)) {
                abort(403);
            }
        }
        $password = $request->validate(['password' => 'required|string|max:128'])['password'];
        $valid = Auth::attemptWhen(['email' => $email, 'password' => $password, 'account_status' => 'active'],
            fn (User $user) => $user->hasRole('student') && ! $user->hasRole('administrator', 'super_administrator', 'reviewer'));
        if (! $valid) {
            throw ValidationException::withMessages([($invited ? 'tester' : 'email') => 'Unable to sign in with these credentials.']);
        }
        if ($invited) {
            $request->session()->put('beta_enrolled', true);
        }
        $request->session()->regenerate();
        $request->session()->put('session_version', (int) $request->user()->session_version);
        $request->user()->forceFill(['last_login_at' => now()])->save();

        $slug = $request->input('scholarship');
        if (is_string($slug) && preg_match('/^[a-z0-9-]{1,160}$/D', $slug) && $request->user()->hasVerifiedEmail()) {
            return redirect()->route('details', $slug);
        }

        return redirect()->route($request->attributes->has('betaGuest') ? 'search' : 'profile');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function forgot(Request $request): RedirectResponse
    {
        $email = $this->email($request);
        if (! MailjetTransport::available()) {
            return back()->withErrors(['email' => 'Email delivery is not configured in this environment.']);
        }
        if (app()->environment('staging') && ! MailjetTransport::permitsRecipient($email)) {
            return back()->with('inbox', true);
        }
        $user = User::query()->where('email', $email)->first();
        if (! MailjetTransport::configured() || ($user?->hasRole('student') && ! $user->hasRole('administrator', 'super_administrator', 'reviewer'))) {
            try {
                Password::sendResetLink(['email' => $email, 'account_status' => 'active']);
            } catch (TransportExceptionInterface) {
                // Keep the same response for missing, rate-limited and undeliverable addresses.
            }
        }

        return back()->with('inbox', true);
    }

    public function reset(Request $request): RedirectResponse
    {
        $email = $this->email($request);
        if (app()->environment('staging') && ! MailjetTransport::permitsRecipient($email)) {
            throw ValidationException::withMessages(['email' => 'The reset link is invalid or expired.']);
        }
        $data = $request->validate(['password' => self::PASSWORD, 'token' => 'required|string|max:256']);
        $status = DB::transaction(function () use ($email, $data) {
            User::query()->where('email', $email)->lockForUpdate()->first();

            return Password::reset([...$data, 'email' => $email, 'account_status' => 'active'], function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                DB::table('users')->where('id', $user->id)->increment('session_version');
                DB::table('sessions')->where('user_id', $user->id)->delete();
                event(new PasswordReset($user));
            });
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'The reset link is invalid or expired.']);
        }

        return redirect()->route('login')->with('status', 'Password updated. Sign in to continue.');
    }
}
