<?php

namespace App\Http\Controllers;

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
        $email = $this->email($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'password' => self::PASSWORD,
            'terms' => 'accepted',
        ]);
        try {
            $user = DB::transaction(function () use ($data, $email) {
                $user = User::query()->create(['name' => $data['name'], 'email' => $email, 'password' => $data['password']]);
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
        if (! $request->user()->hasVerifiedEmail() && $this->mailAvailable()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return redirect()->route('verification.notice');
    }

    public function login(Request $request): RedirectResponse
    {
        $email = $this->email($request);
        $password = $request->validate(['password' => 'required|string|max:128'])['password'];
        $valid = Auth::attemptWhen(['email' => $email, 'password' => $password, 'account_status' => 'active'],
            fn (User $user) => $user->hasRole('student') && ! $user->hasRole('administrator', 'super_administrator', 'reviewer'));
        if (! $valid) {
            throw ValidationException::withMessages(['email' => 'Unable to sign in with these credentials.']);
        }
        $request->session()->regenerate();
        $request->session()->put('session_version', (int) $request->user()->session_version);
        $request->user()->forceFill(['last_login_at' => now()])->save();

        $slug = $request->input('scholarship');
        if (is_string($slug) && preg_match('/^[a-z0-9-]{1,160}$/D', $slug) && $request->user()->hasVerifiedEmail()) {
            return redirect()->route('details', $slug);
        }

        return redirect()->route('profile');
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
        if (! $this->mailAvailable()) {
            return back()->withErrors(['email' => 'Email delivery is not configured in this environment.']);
        }
        Password::sendResetLink(['email' => $email, 'account_status' => 'active']);

        return back()->with('inbox', true);
    }

    public function reset(Request $request): RedirectResponse
    {
        $email = $this->email($request);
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

    private function mailAvailable(): bool
    {
        return app()->runningUnitTests() || ! in_array(config('mail.default'), ['array', 'log'], true);
    }
}
