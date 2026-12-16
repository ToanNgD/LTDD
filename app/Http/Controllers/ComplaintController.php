<?php

namespace App\Http\Controllers;

use App\Http\Requests\Complaints\StoreComplaintRequest;
use App\Http\Requests\Complaints\UpdateComplaintRequest;
use App\Models\Feedback;
use App\Models\MealRegistration;
use App\Services\FeedbackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ComplaintController extends Controller
{
    public function index(Request $request, FeedbackService $service): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,pending,escalated_admin,resolved'],
        ]);
        $forKitchen = $request->user()->hasRole('kitchen_staff');

        return view('admin.complaints', [
            'complaints' => $service->all($filters, $forKitchen),
            'filters' => $filters,
            'forKitchen' => $forKitchen,
        ]);
    }

    public function store(StoreComplaintRequest $request, FeedbackService $service): RedirectResponse
    {
        $data = $request->validated();
        $meal = MealRegistration::query()->findOrFail($data['meal_registration_id']);
        $imagePath = $request->hasFile('image') ? $request->file('image')->store('feedbacks', 'public') : null;

        try {
            $service->submit($meal, $request->user(), $data['category'], $data['content'], $imagePath);
        } catch (\Throwable $exception) {
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $exception;
        }

        return back()->with('success', 'Đã gửi khiếu nại.');
    }

    public function update(UpdateComplaintRequest $request, Feedback $complaint, FeedbackService $service): RedirectResponse
    {
        $data = $request->validated();
        if ($data['action'] === 'escalate') {
            abort_unless($request->user()->hasRole('kitchen_staff'), 403);
            $service->escalateToAdmin($complaint, $request->user(), $data['escalate_reason'] ?? null);
        } else {
            $service->reply($complaint, $request->user(), $data['reply_content']);
        }

        return back()->with('success', 'Đã cập nhật khiếu nại.');
    }
}
