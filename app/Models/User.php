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

    public const STATUS_PENDING = 'pending';

    /** Danh sách vị trí công việc để chọn khi tạo/cập nhật tài khoản (bắt buộc chọn từ danh sách). */
    public const JOB_TITLES = [
        'Giám đốc',
        'Phó giám đốc',
        'Hành chính - Kế toán',
        'Nhân sự',
        'Kinh doanh',
        'Kiểm nghiệm - Chất lượng',
        'Nhân viên xưởng - kho',
        'Nhân viên bếp',
        'Bảo vệ',
        'IT',
        'Khác',
    ];

    /** Vai trò có thể chọn khi tạo/cập nhật tài khoản (UC-2.5, UC-2.7). */
    public const ASSIGNABLE_ROLES = [
        self::ROLE_EMPLOYEE => 'Nhân viên',
        self::ROLE_KITCHEN => 'Bếp + Nhân viên',
        self::ROLE_ADMIN => 'Admin + Nhân viên',
    ];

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
        'personal_email',
        'job_title',
        'must_change_password',
        'initial_password_expires_at',
        'password_change_failed_attempts',
        'password_change_locked_until',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'login_lock_until' => 'datetime',
            'must_change_password' => 'boolean',
            'initial_password_expires_at' => 'datetime',
            'password_change_failed_attempts' => 'integer',
            'password_change_locked_until' => 'datetime',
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

    /** Bếp và Admin được cấp thêm quyền nghiệp vụ Nhân viên (TKH03). */
    public function canUseEmployeeFeatures(): bool
    {
        return $this->hasRole(self::ROLE_EMPLOYEE, self::ROLE_KITCHEN, self::ROLE_ADMIN, self::ROLE_ADMIN_LIMITED);
    }

    public function roleLabel(): string
    {
        return match (true) {
            $this->hasRole(self::ROLE_ADMIN) => 'Admin + Nhân viên',
            $this->hasRole(self::ROLE_ADMIN_LIMITED) => 'Admin (giới hạn) + Nhân viên',
            $this->hasRole(self::ROLE_KITCHEN) => 'Bếp + Nhân viên',
            default => 'Nhân viên',
        };
    }

    public function usesInitialPassword(): bool
    {
        return (bool) $this->must_change_password;
    }

    public function initialPasswordExpired(): bool
    {
        return $this->usesInitialPassword()
            && $this->initial_password_expires_at !== null
            && now()->greaterThanOrEqualTo($this->initial_password_expires_at);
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
