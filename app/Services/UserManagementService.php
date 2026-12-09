<?php

namespace App\Services;

use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserManagementService
{
    public function users(array $filters = []): LengthAwarePaginator
    {
        $query = User::with('employeeProfile');
        $search = trim((string) ($filters['search'] ?? ''));
        $role = $filters['role'] ?? 'all';
        $status = $filters['status'] ?? 'all';

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhereHas('employeeProfile', function ($profileQuery) use ($search) {
                        $profileQuery->where('full_name', 'like', '%'.$search.'%')
                            ->orWhere('student_id_no', 'like', '%'.$search.'%')
                            ->orWhere('registration_no', 'like', '%'.$search.'%');
                    });
            });
        }

        if ($role !== 'all') {
            $query->where('role', $role);
        }

        if ($status === 'active') {
            $query->where('is_approved', true)->where('is_blocked', false);
        } elseif ($status === 'pending') {
            $query->where('is_approved', false);
        } elseif ($status === 'blocked') {
            $query->where('is_blocked', true);
        }

        return $query->orderByDesc('created_at')->paginate(25)->withQueryString();
    }

    public function create(array $data): void
    {
        if (EmployeeProfile::where('student_id_no', $data['employee_id'])->exists()) {
            throw ValidationException::withMessages([
                'employee_id' => 'Mã nhân viên đã tồn tại.',
            ]);
        }

        DB::transaction(function () use ($data) {
            $user = User::create([
                'role' => $data['role'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'name' => $data['full_name'],
                'phone' => $data['phone'] ?? null,
                'is_approved' => true,
                'is_blocked' => false,
            ]);

            if ($data['role'] === 'employee') {
                EmployeeProfile::create([
                    'user_id' => $user->id,
                    'full_name' => $data['full_name'],
                    'student_id_no' => $data['employee_id'],
                    'registration_no' => $data['employee_id'],
                    'department' => $data['department'] ?: 'Chưa phân công',
                    'phone' => $data['phone'] ?? '',
                ]);
            }
        });
    }

    public function approve(User $user): void
    {
        $user->update(['is_approved' => true]);
    }

    public function toggleBlock(User $actor, User $target): bool
    {
        if ($actor->is($target)) {
            throw ValidationException::withMessages([
                'user' => 'Không thể tự khóa tài khoản đang đăng nhập.',
            ]);
        }

        $target->update(['is_blocked' => ! $target->is_blocked]);

        return $target->is_blocked;
    }
}
