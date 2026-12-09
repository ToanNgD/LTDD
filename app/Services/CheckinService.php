<?php

namespace App\Services;

use App\Models\EmployeeProfile;
use App\Models\MealAttendance;
use App\Models\MealRegistrationHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckinService
{
    public function checkIn(User $actor, array $data): string
    {
        $profile = EmployeeProfile::where('student_id_no', $data['employee_id'])
            ->orWhere('registration_no', $data['employee_id'])
            ->first();

        if (! $profile && ctype_digit($data['employee_id'])) {
            $profile = EmployeeProfile::where('user_id', (int) $data['employee_id'])->first();
        }

        if (! $profile) {
            throw ValidationException::withMessages(['employee_id' => 'Không tìm thấy nhân viên.']);
        }

        $shift = $data['meal_type'];
        $forceWalkin = (bool) ($data['force_walkin'] ?? false);
        $now = now();
        $open = $shift === 'lunch' ? '11:30' : '17:30';
        $close = $shift === 'lunch' ? '12:30' : '18:30';

        if (! $forceWalkin && ($now->format('H:i') < $open || $now->format('H:i') > $close)) {
            throw ValidationException::withMessages([
                'meal_type' => "Khung giờ check-in ca này là {$open}–{$close}.",
            ]);
        }

        DB::transaction(function () use ($profile, $shift, $forceWalkin, $actor) {
            $meal = MealAttendance::where('user_id', $profile->user_id)
                ->whereDate('meal_date', today())
                ->whereIn('meal_type', [$shift, 'both'])
                ->lockForUpdate()
                ->first();

            if ($meal && $meal->status === 'checked_in') {
                throw ValidationException::withMessages(['employee_id' => 'Nhân viên đã check-in ca này.']);
            }

            $registered = $meal && $meal->is_active
                && in_array($meal->status, ['registered', 'checked_in'], true);

            if (! $registered && ! $forceWalkin) {
                throw ValidationException::withMessages([
                    'employee_id' => 'Nhân viên chưa đăng ký suất ăn; cần xác nhận suất phát sinh.',
                ]);
            }

            if ($meal) {
                $previous = $meal->status;
                $meal->forceFill([
                    'is_active' => true,
                    'status' => 'checked_in',
                    'check_in_time' => now(),
                ])->save();
            } else {
                $previous = 'none';
                MealAttendance::create([
                    'user_id' => $profile->user_id,
                    'meal_date' => today()->toDateString(),
                    'meal_type' => $shift,
                    'is_active' => true,
                    'status' => 'checked_in',
                    'check_in_time' => now(),
                ]);
            }

            MealRegistrationHistory::create([
                'user_id' => $profile->user_id,
                'meal_date' => today()->toDateString(),
                'action' => 'edited',
                'previous_status' => $previous,
                'new_status' => 'checked_in',
                'meal_type' => $shift,
                'reason' => $registered
                    ? 'Check-in bởi '.$actor->role
                    : 'Suất phát sinh được xác nhận bởi bếp',
                'created_at' => now(),
            ]);
        });

        return $profile->full_name;
    }

    public function undo(MealAttendance $attendance, User $actor): void
    {
        DB::transaction(function () use ($attendance, $actor) {
            $locked = MealAttendance::whereKey($attendance->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'checked_in') {
                throw ValidationException::withMessages([
                    'attendance' => 'Chỉ có thể hoàn tác bản ghi đã check-in.',
                ]);
            }

            $locked->update([
                'status' => 'registered',
                'check_in_time' => null,
            ]);
            MealRegistrationHistory::create([
                'user_id' => $locked->user_id,
                'meal_date' => $locked->meal_date,
                'action' => 'edited',
                'previous_status' => 'checked_in',
                'new_status' => 'registered',
                'meal_type' => $locked->meal_type,
                'reason' => 'Hoàn tác check-in bởi '.$actor->role,
                'created_at' => now(),
            ]);
        });
    }
}
