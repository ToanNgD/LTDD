<?php

namespace App\Services;

use App\Mail\AccountCreatedMail;
use App\Models\Department;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Quản lý tài khoản (TKH04–TKH07, UC-2.1, UC-2.2, UC-2.5, UC-2.7).
 * Tạo tài khoản gồm hai bước: lưu Chờ phân quyền (sinh mã NV + email doanh nghiệp) → chọn vai trò, kích hoạt,
 * cấp mật khẩu ban đầu 6 ký tự hiệu lực 24 giờ và gửi email tới email cá nhân. Không cho tự đăng ký.
 */
class UserManagementService
{
    public function __construct(
        protected AuditLogService $auditLog,
        protected SettingsService $settings,
    ) {}

    public function users(array $filters = []): LengthAwarePaginator
    {
        $query = User::query()->with('department');
        $search = trim((string) ($filters['search'] ?? ''));
        $role = $filters['role'] ?? 'all';
        $status = $filters['status'] ?? 'all';

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query->where('employee_code', 'like', '%'.$search.'%')
                    ->orWhere('full_name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('personal_email', 'like', '%'.$search.'%');
            });
        }

        if ($role !== 'all') {
            $query->where('role', $role);
        }
        if (! empty($filters['department_id'])) {
            $query->where('department_id', $filters['department_id']);
        }

        if ($status === 'active') {
            $query->where('status', User::STATUS_ACTIVE);
        } elseif ($status === 'pending') {
            $query->where('status', User::STATUS_PENDING);
        } elseif ($status === 'blocked') {
            $query->where('status', User::STATUS_LOCKED);
        }

        return $query->orderByDesc('created_at')->paginate(20)->withQueryString();
    }

    /** Bước 1 (UC-2.5 bước 5–8): lưu tài khoản Chờ phân quyền. Trả về tài khoản vừa tạo. */
    public function create(array $data, ?User $actor = null): User
    {
        return DB::transaction(function () use ($data, $actor): User {
            $departments = Department::query()->orderBy('id')->lockForUpdate()->get();
            $department = $departments->firstWhere('id', (int) $data['department_id']);
            abort_if(! $department, 404);
            $prefix = $this->departmentPrefix($department);
            $lastEmployeeCode = User::query()
                ->where('employee_code', 'like', $prefix.'%')
                ->orderByDesc('employee_code')
                ->value('employee_code');
            $lastSequence = is_string($lastEmployeeCode)
                && preg_match('/^'.preg_quote($prefix, '/').'([0-9]{6})$/', $lastEmployeeCode, $matches) === 1
                ? (int) $matches[1]
                : 0;
            do {
                $lastSequence++;
                $employeeCode = $prefix.str_pad((string) $lastSequence, 6, '0', STR_PAD_LEFT);
            } while (User::query()->where('employee_code', $employeeCode)->exists());

            $corporateEmail = $this->corporateEmailFor($employeeCode);
            if (User::query()->whereRaw('LOWER(email) = ?', [$corporateEmail])->exists()) {
                throw ValidationException::withMessages(['full_name' => 'Email doanh nghiệp '.$corporateEmail.' đã tồn tại. Vui lòng thử lại.']);
            }

            $user = User::create([
                'employee_code' => $employeeCode,
                'full_name' => trim($data['full_name']),
                'role' => User::ROLE_EMPLOYEE,
                'status' => User::STATUS_PENDING,
                'email' => $corporateEmail,
                'personal_email' => mb_strtolower(trim($data['personal_email'])),
                // Chưa cấp mật khẩu đăng nhập cho tài khoản Chờ phân quyền.
                'password' => Hash::make(Str::random(40)),
                'phone' => $data['phone'] ?? null,
                'job_title' => $data['job_title'] ?? null,
                'department_id' => $department->id,
            ]);
            $this->auditLog->log('user', $user->id, 'create_user', $actor?->id,
                "Tạo tài khoản {$user->employee_code} ({$user->email}) ở trạng thái Chờ phân quyền.",
                null, ['status' => User::STATUS_PENDING, 'employee_code' => $user->employee_code, 'email' => $user->email, 'department_id' => $department->id]);

            return $user;
        });
    }

    /**
     * Bước 2 (UC-2.5 bước 9–14): chọn vai trò, kích hoạt, cấp mật khẩu ban đầu và gửi email.
     *
     * @return array{user: User, mail_sent: bool}
     */
    public function activate(User $target, string $role, User $actor): array
    {
        $this->assertCanAssignRole($actor, $role);
        $password = $this->initialPassword();
        $hours = $this->settings->int('initial_password_hours');

        $user = DB::transaction(function () use ($target, $role, $actor, $password, $hours): User {
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== User::STATUS_PENDING) {
                throw ValidationException::withMessages(['role' => 'Chỉ kích hoạt tài khoản đang Chờ phân quyền.']);
            }
            $locked->forceFill([
                'role' => $role,
                'status' => User::STATUS_ACTIVE,
                'password' => Hash::make($password),
                'must_change_password' => true,
                'initial_password_expires_at' => now()->addHours($hours),
            ])->save();
            $this->auditLog->log('user', $locked->id, 'activate_user', $actor->id,
                "Phân quyền {$locked->roleLabel()} và kích hoạt tài khoản {$locked->employee_code}; cấp mật khẩu ban đầu hiệu lực {$hours} giờ.",
                ['status' => User::STATUS_PENDING], ['status' => User::STATUS_ACTIVE, 'role' => $role]);

            return $locked;
        });

        return ['user' => $user, 'mail_sent' => $this->sendAccountEmail($user, $password, $hours, $actor)];
    }

    /** UC-2.7: cập nhật thông tin nhân sự, phòng ban và vai trò; luôn còn ít nhất một Admin hoạt động (TKH06). */
    public function update(User $target, array $data, User $actor): User
    {
        if (isset($data['role']) && ! ($data['role'] === User::ROLE_ADMIN_LIMITED && $target->role === User::ROLE_ADMIN_LIMITED)) {
            $this->assertCanAssignRole($actor, $data['role']);
        }
        if (! $actor->hasRole(User::ROLE_ADMIN) && $target->hasRole(User::ROLE_ADMIN, User::ROLE_ADMIN_LIMITED)) {
            throw ValidationException::withMessages(['role' => 'Chỉ Admin được cập nhật tài khoản quản trị.']);
        }

        return DB::transaction(function () use ($target, $data, $actor): User {
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $before = $locked->only(['full_name', 'job_title', 'department_id', 'role', 'phone', 'personal_email']);
            $newRole = $data['role'] ?? $locked->role;
            if ($locked->hasRole(User::ROLE_ADMIN) && $newRole !== User::ROLE_ADMIN && $locked->status === User::STATUS_ACTIVE) {
                $otherAdmins = User::query()->where('role', User::ROLE_ADMIN)->where('status', User::STATUS_ACTIVE)->whereKeyNot($locked->id)->lockForUpdate()->count();
                if ($otherAdmins === 0) {
                    throw ValidationException::withMessages(['role' => 'Hệ thống phải duy trì ít nhất một tài khoản Admin đang hoạt động.']);
                }
            }
            $locked->fill([
                'full_name' => $data['full_name'] ?? $locked->full_name,
                'job_title' => $data['job_title'] ?? $locked->job_title,
                'department_id' => $data['department_id'] ?? $locked->department_id,
                'phone' => array_key_exists('phone', $data) ? $data['phone'] : $locked->phone,
                'personal_email' => isset($data['personal_email']) ? mb_strtolower(trim($data['personal_email'])) : $locked->personal_email,
                'role' => $newRole,
            ])->save();
            $after = $locked->only(['full_name', 'job_title', 'department_id', 'role', 'phone', 'personal_email']);
            if ($before !== $after) {
                $this->auditLog->log('user', $locked->id, 'update_user', $actor->id, "Cập nhật thông tin nhân sự/phân quyền tài khoản {$locked->employee_code}.", $before, $after);
            }

            return $locked;
        });
    }

    public function corporateEmailFor(string $employeeCode): string
    {
        return mb_strtolower($employeeCode).'@'.$this->settings->get('corporate_email_domain');
    }

    private function departmentPrefix(Department $department): string
    {
        $normalizedName = Str::upper(Str::ascii($department->name));
        $words = preg_split('/[^A-Z0-9]+/', trim($normalizedName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $prefix = collect($words)->map(fn (string $word): string => $word[0])->implode('');

        return str_pad(substr($prefix, 0, 24), 2, 'X');
    }

    private function initialPassword(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $password = '';
        for ($i = 0; $i < 6; $i++) {
            $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $password;
    }

    private function sendAccountEmail(User $user, string $password, int $hours, User $actor): bool
    {
        try {
            Mail::to($user->personal_email)->send(new AccountCreatedMail((string) $user->full_name, $user->roleLabel(), (string) $user->email, $password, $hours));

            return true;
        } catch (\Throwable $exception) {
            Log::warning('Gửi email cấp tài khoản thất bại', ['user_id' => $user->id, 'error' => $exception->getMessage()]);
            $this->auditLog->log('user', $user->id, 'account_email_failed', $actor->id, 'Gửi email cấp tài khoản tới email cá nhân thất bại; tài khoản vẫn Hoạt động.');

            return false;
        }
    }

    private function assertCanAssignRole(User $actor, string $role): void
    {
        if (! array_key_exists($role, User::ASSIGNABLE_ROLES)) {
            throw ValidationException::withMessages(['role' => 'Vai trò không hợp lệ.']);
        }
        if ($role === User::ROLE_ADMIN && ! $actor->hasRole(User::ROLE_ADMIN)) {
            throw ValidationException::withMessages(['role' => 'Chỉ Admin được cấp vai trò Admin.']);
        }
    }

    public function toggleBlock(User $actor, User $target, UserAccountService $accountService): bool
    {
        if ($actor->is($target)) {
            throw ValidationException::withMessages([
                'user' => 'Không thể tự khóa tài khoản đang đăng nhập.',
            ]);
        }

        if (! $actor->hasRole(User::ROLE_ADMIN)
            && $target->hasRole(User::ROLE_ADMIN, User::ROLE_ADMIN_LIMITED)) {
            throw ValidationException::withMessages([
                'user' => 'Admin phụ không thể khóa tài khoản quản trị.',
            ]);
        }

        $blocking = ! $target->isLocked();
        if ($blocking) {
            $accountService->lockUser($target, $actor->id);
        } else {
            $accountService->unlockUser($target, $actor->id);
        }

        return $blocking;
    }
}
