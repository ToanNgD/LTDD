<?php

namespace App\Http\Controllers;

use App\Http\Requests\Checkin\StoreCheckinRequest;
use App\Models\MealAttendance;
use App\Services\CheckinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CheckinController extends Controller
{
    public function store(StoreCheckinRequest $request, CheckinService $service): RedirectResponse
    {
        $employeeName = $service->checkIn($request->user(), $request->validated());

        return back()->with('success', "Đã check-in nhân viên {$employeeName}.");
    }

    public function undo(MealAttendance $attendance, Request $request, CheckinService $service): RedirectResponse
    {
        $service->undo($attendance, $request->user());

        return back()->with('success', 'Đã hoàn tác check-in.');
    }
}
