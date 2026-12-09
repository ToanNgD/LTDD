<?php

namespace App\Services;

use App\Models\EmployeeProfile;
use App\Models\MealAttendance;
use App\Models\MealRegistrationHistory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminMealOverrideService
{
    public function apply(User $admin, array $data): string
    {
        return DB::transaction(function () use ($admin, $data) {
            $profile = EmployeeProfile::where('student_id_no', $data['student_id'])
                ->lockForUpdate()
                ->first();
            if (! $profile) {
                throw ValidationException::withMessages([
                    'student_id' => 'Không tìm thấy nhân viên với mã đã nhập.',
                ]);
            }

            $date = $data['date'] ?? Carbon::tomorrow()->toDateString();
            $meal = MealAttendance::where('user_id', $profile->user_id)
                ->whereDate('meal_date', $date)
                ->lockForUpdate()
                ->first();
            $previous = $meal?->status ?? 'none';
            $active = $data['action'] === 'on';
            $meal ??= new MealAttendance([
                'user_id' => $profile->user_id,
                'meal_date' => $date,
                'meal_type' => 'lunch',
            ]);
            $meal->forceFill([
                'is_active' => $active,
                'status' => $active ? 'registered' : 'cancelled',
                'registration_time' => $active ? now() : $meal->registration_time,
                'cancel_time' => $active ? null : now(),
            ])->save();

            MealRegistrationHistory::create([
                'user_id' => $profile->user_id,
                'meal_date' => $date,
                'action' => 'admin_override',
                'previous_status' => $previous,
                'new_status' => $active ? 'registered' : 'cancelled',
                'meal_type' => $meal->meal_type,
                'reason' => 'Điều chỉnh bởi quản trị viên '.$admin->id,
                'created_at' => now(),
            ]);

            return $profile->full_name ?: $data['student_id'];
        });
    }
}
