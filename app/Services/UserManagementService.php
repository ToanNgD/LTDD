<?php

namespace App\Services;

use App\Models\Department;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserManagementService
{
    public function users(array $filters = []): LengthAwarePaginator
    {
        $query = User::query();
        $search = trim((string) ($filters['search'] ?? ''));
        $role = $filters['role'] ?? 'all';
        $status = $filters['status'] ?? 'all';

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query->where('employee_code', 'like', '%'.$search.'%')
                    ->orWhere('full_name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        if ($role !== 'all') {
            $query->where('role', $role);
        }

        if ($status === 'active') {
            $query->where('status', User::STATUS_ACTIVE);
        } elseif ($status === 'pending') {
            $query->where('status', 'pending');
        } elseif ($status === 'blocked') {
            $query->where('status', User::STATUS_LOCKED);
        }

        return $query->orderByDesc('created_at')->paginate(15)->withQueryString();
    }

    public function create(array $data): string
    {
        return $this->createAccount($data);
    }

    private function createAccount(array $data): string
    {
        return DB::transaction(function () use ($data): string {
            $departments = Department::query()->orderBy('id')->lockForUpdate()->get();
            $department = $departments->firstWhere('id', (int) $data['department_id']);
            abort_if(! $department, 404);
            $prefix = $this->departmentPrefix($department->name);
            $lastEmployeeCode = User::query()
                ->where('employee_code', 'like', $prefix.'%')
                ->orderByDesc('employee_code')
                ->value('employee_code');
            $lastSequence = is_string($lastEmployeeCode)
                && preg_match('/^'.preg_quote($prefix, '/').'([0-9]{6})$/', $lastEmployeeCode, $matches) === 1
                ? (int) $matches[1]
                : 0;
            $employeeCode = $prefix.str_pad((string) ($lastSequence + 1), 6, '0', STR_PAD_LEFT);

            $user = User::create([
                'employee_code' => $employeeCode,
                'full_name' => $data['full_name'],
                'role' => $data['role'],
                'status' => User::STATUS_ACTIVE,
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'phone' => $data['phone'] ?? null,
                'department_id' => $department->id,
            ]);

            return $user->employee_code;
        });
    }

    private function departmentPrefix(string $departmentName): string
    {
        $normalizedName = Str::upper(Str::ascii($departmentName));
        $words = preg_split('/[^A-Z0-9]+/', trim($normalizedName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $prefix = collect($words)->map(fn (string $word): string => $word[0])->implode('');

        return str_pad(substr($prefix, 0, 24), 2, 'X');
    }

    public function approve(User $user): void
    {
        $user->update(['status' => User::STATUS_ACTIVE]);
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
