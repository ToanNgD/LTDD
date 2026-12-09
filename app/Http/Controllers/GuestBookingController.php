<?php

namespace App\Http\Controllers;

use App\Http\Requests\Meals\StoreGuestBookingRequest;
use App\Models\GuestBooking;
use App\Services\GuestBookingService;
use Illuminate\Http\RedirectResponse;

class GuestBookingController extends Controller
{
    public function store(StoreGuestBookingRequest $request, GuestBookingService $service): RedirectResponse
    {
        $service->create($request->user(), $request->validated());

        return back()->with('success', 'Đã đăng ký suất ăn cho khách.');
    }

    public function cancel(GuestBooking $booking, GuestBookingService $service): RedirectResponse
    {
        $service->cancel(request()->user(), $booking);

        return back()->with('success', 'Đã hủy suất ăn khách.');
    }
}
