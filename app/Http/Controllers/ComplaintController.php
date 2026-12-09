<?php

namespace App\Http\Controllers;

use App\Http\Requests\Complaints\StoreComplaintRequest;
use App\Http\Requests\Complaints\UpdateComplaintRequest;
use App\Models\MealComplaint;
use App\Services\ComplaintService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ComplaintController extends Controller
{
    public function index(ComplaintService $service): View
    {
        return view('admin.complaints', ['complaints' => $service->all()]);
    }

    public function store(StoreComplaintRequest $request, ComplaintService $service): RedirectResponse
    {
        $service->create($request->user(), $request->validated());

        return back()->with('success', 'Đã gửi khiếu nại.');
    }

    public function update(UpdateComplaintRequest $request, MealComplaint $complaint, ComplaintService $service): RedirectResponse
    {
        $service->update($complaint, $request->validated());

        return back()->with('success', 'Đã cập nhật khiếu nại.');
    }

    public function markSeen(Request $request, MealComplaint $complaint, ComplaintService $service): RedirectResponse
    {
        $service->markResponseSeen($request->user(), $complaint);

        return back()->with('success', 'Đã đánh dấu phản hồi đã đọc.');
    }
}
