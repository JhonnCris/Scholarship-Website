<?php

namespace App\Identity;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AccountRestrictions
{
    public function change(User $actor, int $targetId, string $action): void
    {
        DB::transaction(function () use ($actor, $targetId, $action) {
            // The same singleton lock serializes bootstrap and changes affecting the last operator.
            $super = DB::table('roles')->where('name', 'super_administrator')->lockForUpdate()->sole();
            $users = User::query();
            $users->whereIn('id', [$actor->id, $targetId])->orderBy('id');
            $users->lockForUpdate();
            $target = $users->get()->firstWhere('id', $targetId);
            abort_unless($target, 404);
            $staff = DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->where('user_id', $targetId)->whereIn('roles.name', StaffSecurity::ROLES)->exists();
            abort_unless($actor->hasPermission($staff ? 'manage-staff' : 'manage-students'), 403);
            if ($action === 'suspend' && $target->hasRole('super_administrator')) {
                $other = DB::table('role_user')->join('users', 'users.id', '=', 'role_user.user_id')
                    ->join('staff_factors', 'staff_factors.user_id', '=', 'users.id')
                    ->where('role_id', $super->id)->where('users.id', '<>', $targetId)
                    ->whereNotNull('users.email_verified_at')->where('account_status', 'active')->exists();
                if (! $other) {
                    throw ValidationException::withMessages(['account' => 'The final active super administrator must remain available.']);
                }
            }
            abort_if($actor->id === $targetId, 403);
            $event = match ($action) {
                'suspend' => 'suspended',
                'restore' => 'restored',
                'revoke' => 'revoked',
            };
            if ($action !== 'revoke') {
                $from = $action === 'suspend' ? 'active' : 'suspended';
                abort_unless($target->account_status === $from, 409);
                $target->forceFill(['account_status' => $action === 'suspend' ? 'suspended' : 'active'])->save();
            }
            DB::table('users')->where('id', $target->id)->increment('session_version');
            DB::table('sessions')->where('user_id', $targetId)->delete();
            DB::table('password_reset_tokens')->where('email', $target->email)->delete();
            DB::table('staff_events')->insert(['actor_id' => $actor->id, 'target_id' => $targetId, 'event' => $event, 'occurred_at' => now()]);
        });
    }
}
