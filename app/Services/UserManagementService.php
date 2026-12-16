<?php

namespace App\Services;

use App\Models\Department;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

        return $query->orderByDesc('created_at')->paginate(25)->withQueryString();
    }

    public function create(array $data): void
    {
        $this->ensureEmployeeCodeIsAvailable($data['employee_id']);

        $this->createAccount($data);
    }

    private function ensureEmployeeCodeIsAvailable(string $employeeId): void
    {
        if (User::where('employee_code', $employeeId)->exists()) {
            throw ValidationException::withMessages([
                'employee_id' => 'Mã nhân viên đã tồn tại.',
            ]);
        }
    }

    private function createAccount(array $data): void
    {
        DB::transaction(function () use ($data): void {
            $user = User::create([
                'employee_code' => $data['employee_id'],
                'full_name' => $data['full_name'],
                'role' => $data['role'],
                'status' => User::STATUS_ACTIVE,
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'phone' => $data['phone'] ?? null,
            ]);

            if (filled($data['department'] ?? null)) {
                $departmentName = trim($data['department']);
                $department = Department::firstOrCreate(['name' => $departmentName], [
                    'code' => 'DEPT-'.strtoupper(substr(sha1($departmentName), 0, 12)),
                ]);
                $user->update(['department_id' => $department->id]);
            }
        });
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

        $blocking = ! $target->isLocked();
        if ($blocking) {
            $accountService->lockUser($target, $actor->id);
        } else {
            $accountService->unlockUser($target, $actor->id);
        }

        return $blocking;
    }
}
