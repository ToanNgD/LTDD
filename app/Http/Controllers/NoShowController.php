<?php

namespace App\Http\Controllers;

use App\Http\Requests\Checkin\MarkNoShowRequest;
use App\Services\NoShowService;
use Illuminate\Http\RedirectResponse;

class NoShowController extends Controller
{
    public function store(MarkNoShowRequest $request, NoShowService $service): RedirectResponse
    {
        $count = $service->mark($request->validated('date'), $request->validated('meal_type'));

        return back()->with('success', "Đã cập nhật {$count} suất ăn thành no-show.");
    }
}
