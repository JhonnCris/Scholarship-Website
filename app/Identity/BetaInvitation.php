<?php

namespace App\Identity;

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

        return DB::table('users as u')->where('u.email', $email)->where('u.account_status', 'active')
            ->whereNotNull('u.email_verified_at')
            ->join('role_user as ru', 'ru.user_id', '=', 'u.id')->join('roles as r', 'r.id', '=', 'ru.role_id')
            ->where('r.name', 'student')
            ->whereNotExists(fn ($q) => $q->from('role_user as extra')->whereColumn('extra.user_id', 'u.id')
                ->whereColumn('extra.role_id', '<>', 'ru.role_id'))->exists() ? $email : null;
    }
}
