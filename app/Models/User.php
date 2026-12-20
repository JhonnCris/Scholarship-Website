<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $session_version
 * @property string $account_status
 * @property string $name
 * @property string $email
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['account_status' => 'active', 'session_version' => 0];

    public function hasPermission(string $permission): bool
    {
        return DB::table('role_user')
            ->join('users', 'users.id', '=', 'role_user.user_id')
            ->join('role_permission', 'role_permission.role_id', '=', 'role_user.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permission.permission_id')
            ->where('users.id', $this->getKey())
            ->where('users.account_status', 'active')
            ->where('permissions.name', $permission)->exists();
    }

    public function hasRole(string ...$roles): bool
    {
        return DB::table('role_user')->join('users', 'users.id', '=', 'role_user.user_id')->where('users.account_status', 'active')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('role_user.user_id', $this->id)->whereIn('roles.name', $roles)->exists();
    }

    public function notifications(): HasMany
    {
        $notifications = $this->hasMany(DatabaseNotification::class);
        $notifications->latest();

        return $notifications;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
