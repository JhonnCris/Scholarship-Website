<?php

namespace App\Identity;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

final class StaffSecurity
{
    public const ROLES = ['super_administrator', 'administrator', 'reviewer'];

    public function __construct(private Google2FA $otp) {}

    public function authenticate(string $email, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $code): ?User
    {
        $user = User::query()->where('email', $email)->first();
        if (! $user || ! Hash::check($password, $user->getAuthPassword())) {
            $this->record('denied', null, $user?->id);

            return null;
        }

        return DB::transaction(function () use ($user, $code) {
            $query = User::query();
            $query->lockForUpdate();
            $current = $query->findOrFail($user->id);
            if ($current->getAuthPassword() !== $user->getAuthPassword() || ! $current->hasRole(...self::ROLES)
                || ! $current->hasVerifiedEmail() || ! $this->consume($current->id, $code)) {
                $this->record('denied', null, $user->id);

                return null;
            }
            $current->refresh();
            $current->forceFill(['last_login_at' => now()])->save();
            $this->record('login', $current->id, $current->id);

            return $current;
        });
    }

    private function consume(int $id, #[\SensitiveParameter] string $code): bool
    {
        $factor = DB::table('staff_factors')->where('user_id', $id)->lockForUpdate()->first();
        if (! $factor) {
            return false;
        }
        if (preg_match('/^[0-9]{6}$/D', $code)) {
            $step = $this->otp->verifyKeyNewer(Crypt::decryptString($factor->encrypted_secret), $code, $factor->last_step ?? 0, 1);
            if (! is_int($step) || $step <= ($factor->last_step ?? 0)) {
                return false;
            }
            DB::table('staff_factors')->where('user_id', $id)->update(['last_step' => $step]);

            return true;
        }
        if (! preg_match('/^[a-f0-9]{32}$/D', $code)) {
            return false;
        }
        $count = DB::table('staff_recovery_codes')->where('user_id', $id)
            ->where('digest', hash('sha256', $code))->whereNull('used_at')->update(['used_at' => now()]);
        if ($count !== 1) {
            return false;
        }
        DB::table('users')->where('id', $id)->increment('session_version');
        DB::table('sessions')->where('user_id', $id)->delete();
        $this->record('recovery', $id, $id);

        return true;
    }

    public function bootstrap(User $user, #[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code): array
    {
        return $this->enroll($user, $secret, $code, null, null);
    }

    public function enroll(User $user, #[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code, ?User $actor, ?int $roleId): array
    {
        $step = $this->otp->verifyKeyNewer($secret, $code, 0, 1);
        if (! is_int($step)) {
            throw new \DomainException('Authenticator confirmation failed.');
        }

        return DB::transaction(function () use ($user, $secret, $step, $actor, $roleId) {
            $role = DB::table('roles')->where('name', 'super_administrator')->lockForUpdate()->sole();
            if ($actor) {
                DB::table('users')->where('id', $actor->id)->lockForUpdate()->sole();
                abort_unless($actor->hasRole('super_administrator') && $actor->hasPermission('manage-staff'), 403);
                $role = DB::table('roles')->where('id', $roleId)->whereIn('name', self::ROLES)->sole();
            } elseif (DB::table('role_user')->where('role_id', $role->id)->exists()) {
                throw new \DomainException('A super administrator already exists.');
            }
            $query = User::query();
            $query->lockForUpdate();
            $current = $query->findOrFail($user->id);
            if (! $current->hasVerifiedEmail() || $current->account_status !== 'active'
                || DB::table('role_user')->where('user_id', $user->id)->exists()) {
                throw new \DomainException('A verified, active, unassigned account is required.');
            }
            DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('staff_factors')->insert(['user_id' => $user->id, 'encrypted_secret' => Crypt::encryptString($secret), 'last_step' => $step, 'enrolled_at' => now()]);
            $codes = [];
            for ($i = 0; $i < 8; $i++) {
                $code = bin2hex(random_bytes(16));
                DB::table('staff_recovery_codes')->insert(['user_id' => $user->id, 'digest' => hash('sha256', $code)]);
                $codes[] = $code;
            }
            $this->record('provisioned', $actor?->id, $user->id);

            return $codes;
        });
    }

    private function record(string $event, ?int $actor, ?int $target): void
    {
        $id = DB::table('staff_events')->insertGetId(['event' => $event, 'actor_id' => $actor, 'target_id' => $target, 'occurred_at' => now()]);
        if ($target && in_array($event, ['login', 'recovery', 'provisioned'], true)) {
            DB::table('mail_deliveries')->insertOrIgnore(['staff_event_id' => $id]);
        }
    }
}
