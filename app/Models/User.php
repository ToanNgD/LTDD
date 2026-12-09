<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'role',
        'email',
        'username',
        'password',
        'password_hash',
        'name',
        'phone',
        'is_approved',
        'is_blocked',
        'credit_balance',
    ];

    protected $hidden = [
        'password',
        'password_hash',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'is_approved' => 'boolean',
            'is_blocked' => 'boolean',
            'credit_balance' => 'decimal:2',
            'login_lock_until' => 'datetime',
        ];
    }

    public function hasRole(string ...$roles): bool
    {
        $role = str_replace([' ', '-'], '_', strtolower(trim((string) $this->role)));
        $aliases = [
            'student' => 'employee',
            'staff' => 'employee',
            'nhan_vien' => 'employee',
            'kitchen' => 'kitchen_staff',
            'kitchenstaff' => 'kitchen_staff',
        ];
        $role = $aliases[$role] ?? $role;

        return in_array($role, $roles, true);
    }

    public function employeeProfile()
    {
        return $this->hasOne(EmployeeProfile::class, 'user_id');
    }

    public function mealAttendances()
    {
        return $this->hasMany(MealAttendance::class, 'user_id');
    }
}
