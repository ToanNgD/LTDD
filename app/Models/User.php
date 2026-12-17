<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_EMPLOYEE = 'employee';

    public const ROLE_KITCHEN = 'kitchen_staff';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_ADMIN_LIMITED = 'admin_limited';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_LOCKED = 'locked';

    protected $fillable = [
        'employee_code',
        'full_name',
        'role',
        'status',
        'department_id',
        'avatar_path',
        'email',
        'password',
        'phone',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'login_lock_until' => 'datetime',
        ];
    }

    public function hasRole(string ...$roles): bool
    {
        $normalize = static function (string $role): string {
            $role = str_replace([' ', '-'], '_', strtolower(trim($role)));
            $aliases = [
                'student' => self::ROLE_EMPLOYEE,
                'staff' => self::ROLE_EMPLOYEE,
                'nhan_vien' => self::ROLE_EMPLOYEE,
                'kitchen_staff' => self::ROLE_KITCHEN,
                'kitchen' => self::ROLE_KITCHEN,
                'kitchenstaff' => self::ROLE_KITCHEN,
                'bep' => self::ROLE_KITCHEN,
            ];

            return $aliases[$role] ?? $role;
        };

        $normalizedRoles = array_map($normalize, $roles);

        return in_array($normalize((string) $this->role), $normalizedRoles, true);
    }

    public function isLocked(): bool
    {
        return $this->status === self::STATUS_LOCKED;
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function mealRegistrations(): HasMany
    {
        return $this->hasMany(MealRegistration::class);
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }
}
