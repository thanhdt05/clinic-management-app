<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * In-memory cache of user permissions for the current request lifecycle.
     *
     * @var array<string, bool>|null
     */
    protected ?array $cachedPermissions = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role_id',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function doctor(): HasOne
    {
        return $this->hasOne(Doctor::class);
    }

    /**
     * Flush the in-memory cached permissions.
     */
    public function flushPermissionCache(): void
    {
        $this->cachedPermissions = null;
    }

    /**
     * Get all permission names assigned to the user's role.
     *
     * @return array<string>
     */
    public function getPermissionNames(): array
    {
        return array_keys($this->loadPermissions());
    }

    /**
     * Check if the user has a specific permission (cached in-memory per request).
     */
    public function hasPermission(string $permission): bool
    {
        return isset($this->loadPermissions()[$permission]);
    }

    /**
     * Helper to check permission by name.
     */
    public function canAccess(string $permission): bool
    {
        return $this->hasPermission($permission);
    }

    /**
     * Load permissions into array cache for the request lifecycle.
     *
     * @return array<string, bool>
     */
    protected function loadPermissions(): array
    {
        if ($this->cachedPermissions !== null) {
            return $this->cachedPermissions;
        }

        if (! $this->role_id) {
            return $this->cachedPermissions = [];
        }

        if ($this->relationLoaded('role') && $this->role && $this->role->relationLoaded('permissions')) {
            $names = $this->role->permissions->pluck('name')->all();

            return $this->cachedPermissions = array_fill_keys($names, true);
        }

        $names = DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('role_permissions.role_id', $this->role_id)
            ->pluck('permissions.name')
            ->all();

        return $this->cachedPermissions = array_fill_keys($names, true);
    }
}
