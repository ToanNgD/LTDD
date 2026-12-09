<?php

namespace App\Services;

use App\Models\DailyMenu;
use App\Models\MealAttendance;
use App\Models\MealRegistrationHistory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MealRegistrationService
{
    public function register(User $user, array $data): void
    {
        $cutoff = Carbon::parse($data['meal_date'])
            ->setTimeFromTimeString(config('qlba.meal_registration_cutoff', '08:00'));

        if (now()->greaterThanOrEqualTo($cutoff)) {
            throw ValidationException::withMessages([
                'meal_date' => 'Đã quá hạn đăng ký hoặc thay đổi suất ăn lúc 08:00 ngày ăn.',
            ]);
        }

        DB::transaction(function () use ($user, $data) {
            if (! DailyMenu::whereDate('menu_date', $data['meal_date'])->exists()
                && ! DailyMenu::exists()) {
                throw ValidationException::withMessages([
                    'meal_date' => 'Chưa có thực đơn để đăng ký suất ăn.',
                ]);
            }

            $meal = MealAttendance::where('user_id', $user->id)
                ->whereDate('meal_date', $data['meal_date'])
                ->lockForUpdate()
                ->first();

            $previous = $meal?->status ?? 'none';
            if ($meal && $meal->is_active) {
                if ($meal->meal_type === $data['meal_type'] || $meal->meal_type === 'both') {
                    return;
                }
                $meal->meal_type = 'both';
                $meal->status = 'registered';
                $meal->is_active = true;
                $meal->cancel_time = null;
                $meal->registration_time = now();
                $meal->save();
            } else {
                MealAttendance::updateOrCreate(
                    ['user_id' => $user->id, 'meal_date' => $data['meal_date']],
                    [
                        'meal_type' => $data['meal_type'],
                        'is_active' => true,
                        'status' => 'registered',
                        'registration_time' => now(),
                        'cancel_time' => null,
                    ]
                );
            }

            MealRegistrationHistory::create([
                'user_id' => $user->id,
                'meal_date' => $data['meal_date'],
                'action' => 'registered',
                'previous_status' => $previous,
                'new_status' => 'registered',
                'meal_type' => $data['meal_type'],
                'reason' => 'Đăng ký từ ứng dụng Laravel',
                'created_at' => now(),
            ]);
        });
    }

    public function cancel(User $user, array $data): void
    {
        $cutoff = Carbon::parse($data['meal_date'])
            ->setTimeFromTimeString(config('qlba.meal_registration_cutoff', '08:00'));

        if (now()->greaterThanOrEqualTo($cutoff)) {
            throw ValidationException::withMessages([
                'meal_date' => 'Đã quá hạn đăng ký hoặc hủy suất ăn lúc 08:00 ngày ăn.',
            ]);
        }

        DB::transaction(function () use ($user, $data) {
            $meal = MealAttendance::where('user_id', $user->id)
                ->whereDate('meal_date', $data['meal_date'])
                ->lockForUpdate()
                ->first();

            if (! $meal || ! $meal->is_active) {
                throw ValidationException::withMessages(['meal_date' => 'Không tìm thấy suất ăn đang đăng ký.']);
            }
            if ($meal->status === 'checked_in') {
                throw ValidationException::withMessages(['meal_date' => 'Suất ăn đã check-in nên không thể hủy.']);
            }
            if ($meal->meal_type !== 'both' && $meal->meal_type !== $data['meal_type']) {
                throw ValidationException::withMessages(['meal_type' => 'Ca hủy không khớp với ca đã đăng ký.']);
            }

            $previous = $meal->status;
            if ($meal->meal_type === 'both') {
                $meal->meal_type = $data['meal_type'] === 'lunch' ? 'dinner' : 'lunch';
                $meal->status = 'registered';
                $meal->is_active = true;
            } else {
                $meal->is_active = false;
                $meal->status = 'cancelled';
                $meal->cancel_time = now();
            }
            $meal->save();

            MealRegistrationHistory::create([
                'user_id' => $user->id,
                'meal_date' => $data['meal_date'],
                'action' => 'cancelled',
                'previous_status' => $previous,
                'new_status' => $meal->status,
                'meal_type' => $data['meal_type'],
                'reason' => 'Hủy từ ứng dụng Laravel',
                'created_at' => now(),
            ]);
        });
    }
}
