<?php

namespace App\Identity;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class BetaInvitation
{
    public static function email(string $slot): ?string
    {
        return preg_match('/^guest0[1-5]$/D', $slot) ? 'isko-'.$slot.'@example.test' : null;
    }

    // Expiring grants only. A cleared cache closes access. No account secret is stored here.
    private static function grants()
    {
        return Cache::build(['driver' => 'database', 'table' => 'cache', 'prefix' => 'isko-beta-invite:']);
    }

    public static function issue(string $slot, string $digest, int $until): void
    {
        if (! app()->environment('integration', 'testing') || ! self::email($slot)
            || ! preg_match('/^[a-f0-9]{64}$/D', $digest) || $until <= time() || $until > time() + 14 * 86400
            || ! self::grants()->put($slot, $digest, $until - time())) {
            throw new \RuntimeException('Unable to issue invitation.');
        }
    }

    public static function revoke(string $slot): void
    {
        self::grants()->forget($slot);
        self::grants()->forget('setup:'.$slot);
    }

    public static function resolve(string $slot, string $secret): ?string
    {
        $email = self::email($slot);
        if (! $email || strlen($secret) !== 64) {
            return null;
        }
        $digest = self::grants()->get($slot);
        if (! is_string($digest) || ! hash_equals($digest, hash('sha256', $secret))) {
            return null;
        }

        return self::student($email);
    }

    // Issued locally only, for an existing grant. Rotation or expiry invalidates the setup code.
    public static function prepare(string $slot, string $secret, string $code, int $until): void
    {
        if (! app()->environment('integration', 'testing') || ! self::resolve($slot, $secret)
            || ! preg_match('/^0[1-5][a-f0-9]{14}$/D', $code) || substr($code, 0, 2) !== substr($slot, -2)
            || $until <= time() || $until > time() + 14 * 86400
            || ! self::grants()->put('setup:'.$slot, hash('sha256', hash('sha256', $secret).$code), $until - time())) {
            throw new \RuntimeException('Unable to prepare invitation.');
        }
    }

    // Caller holds the user row lock. Only the first redemption can consume this code.
    public static function consume(User $user, string $code): bool
    {
        $slot = 'guest'.substr($code, 0, 2);
        $grant = self::grants()->get($slot);
        $setup = self::grants()->get('setup:'.$slot);

        return self::email($slot) === $user->email && is_string($grant) && is_string($setup)
            && hash_equals($setup, hash('sha256', $grant.$code)) && self::student($user->email)
            && self::grants()->put('setup:'.$slot, 'used:'.$grant, 14 * 86400);
    }

    public static function enrolled(string $email): bool
    {
        if (! preg_match('/^isko-(guest0[1-5])@example\.test$/D', $email, $matches)) {
            return false;
        }
        $slot = $matches[1];

        $grant = self::grants()->get($slot);

        return is_string($grant) && self::grants()->get('setup:'.$slot) === 'used:'.$grant
            && self::student($email) !== null;
    }

    private static function student(string $email): ?string
    {
        return DB::table('users as u')->where('u.email', $email)->where('u.account_status', 'active')
            ->whereNotNull('u.email_verified_at')
            ->join('role_user as ru', 'ru.user_id', '=', 'u.id')->join('roles as r', 'r.id', '=', 'ru.role_id')
            ->where('r.name', 'student')
            ->whereNotExists(fn ($q) => $q->from('role_user as extra')->whereColumn('extra.user_id', 'u.id')
                ->whereColumn('extra.role_id', '<>', 'ru.role_id'))->exists() ? $email : null;
    }
}
