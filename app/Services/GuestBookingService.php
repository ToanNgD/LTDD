<?php

namespace App\Services;

use App\Models\GuestBooking;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class GuestBookingService
{
    public function forUser(User $user)
    {
        return GuestBooking::where('user_id', $user->id)
            ->whereDate('booking_date', '>=', today())
            ->orderBy('booking_date')
            ->get();
    }

    public function create(User $user, array $data): GuestBooking
    {
        $bookingDate = Carbon::createFromFormat('Y-m-d', $data['booking_date'])->startOfDay();
        $this->ensureBookingOpen($bookingDate);

        return GuestBooking::create([
            'user_id' => $user->id,
            'booking_date' => $bookingDate->toDateString(),
            'quantity' => $data['quantity'],
            'total_cost' => 0,
        ]);
    }

    public function cancel(User $user, GuestBooking $booking): void
    {
        if ($booking->user_id !== $user->id) {
            abort(403);
        }

        $this->ensureBookingOpen($booking->booking_date);
        $booking->delete();
    }

    private function ensureBookingOpen(Carbon $bookingDate): void
    {
        if ($bookingDate->isToday() || $bookingDate->isPast()) {
            throw ValidationException::withMessages([
                'booking_date' => 'Chỉ có thể đặt hoặc hủy suất khách cho ngày tiếp theo.',
            ]);
        }

        if ($bookingDate->isTomorrow() && now()->greaterThanOrEqualTo(today()->setTime(22, 0))) {
            throw ValidationException::withMessages([
                'booking_date' => 'Đã quá hạn đặt suất khách cho ngày mai (22:00).',
            ]);
        }
    }
}
