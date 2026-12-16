<?php

namespace App\Http\Controllers;

use App\Http\Requests\JoinWaitlistRequest;
use App\Http\Requests\StoreMealTransferRequest;
use App\Models\MealRegistration;
use App\Models\MealTransfer;
use App\Models\Waitlist;
use App\Services\MealTransferService;
use App\Services\TimeSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class MealTransferController extends Controller
{
    public function index(Request $request, TimeSyncService $timeSync): View
    {
        $user = $request->user();
        if (! Schema::hasTable('meal_registrations') || ! Schema::hasTable('meal_transfers') || ! Schema::hasTable('waitlists')) {
            return view('meals.transfers', [
                'meals' => collect(),
                'incoming' => collect(),
                'outgoing' => collect(),
                'waitlists' => collect(),
                'workflowTablesMissing' => true,
            ]);
        }

        $timeSync->syncTimeBasedStatuses();

        return view('meals.transfers', [
            'meals' => MealRegistration::where('user_id', $user->id)->where('status', MealRegistration::STATUS_REGISTERED)->whereDate('serve_date', '>=', today())->orderBy('serve_date')->get(),
            'incoming' => MealTransfer::with(['fromUser', 'mealRegistration'])->where('to_user_id', $user->id)->where('status', MealTransfer::STATUS_PENDING_ACCEPT)->orderBy('created_at')->get(),
            'outgoing' => MealTransfer::with(['toUser', 'mealRegistration'])->where('from_user_id', $user->id)->whereIn('status', [MealTransfer::STATUS_WAITING, MealTransfer::STATUS_PENDING_ACCEPT])->latest()->get(),
            'waitlists' => Waitlist::where('user_id', $user->id)->where('status', Waitlist::STATUS_WAITING)->orderBy('serve_date')->get(),
            'workflowTablesMissing' => false,
        ]);
    }

    public function store(StoreMealTransferRequest $request, MealTransferService $service): RedirectResponse
    {
        $data = $request->validated();
        $meal = MealRegistration::findOrFail($data['meal_id']);
        if ($data['type'] === 'direct') {
            $service->createDirect($meal, $request->user(), $data['employee_code']);
        } else {
            $service->createPublic($meal, $request->user());
        }

        return back()->with('success', 'Đã tạo yêu cầu nhượng suất.');
    }

    public function accept(Request $request, MealTransfer $transfer, MealTransferService $service): RedirectResponse
    {
        $service->accept($transfer, $request->user());

        return back()->with('success', 'Bạn đã xác nhận nhận suất ăn.');
    }

    public function reject(Request $request, MealTransfer $transfer, MealTransferService $service): RedirectResponse
    {
        $service->reject($transfer, $request->user());

        return back()->with('success', 'Đã từ chối lời mời nhượng suất.');
    }

    public function cancel(Request $request, MealTransfer $transfer, MealTransferService $service): RedirectResponse
    {
        $service->cancel($transfer, $request->user());

        return back()->with('success', 'Đã rút yêu cầu nhượng suất.');
    }

    public function joinWaitlist(JoinWaitlistRequest $request, MealTransferService $service): RedirectResponse
    {
        $data = $request->validated();
        $service->joinWaitlist($request->user(), $data['serve_date']);

        return back()->with('success', 'Đã xử lý yêu cầu vào danh sách chờ.');
    }

    public function leaveWaitlist(Request $request, Waitlist $waitlist, TimeSyncService $timeSync): RedirectResponse
    {
        $timeSync->syncTimeBasedStatuses();
        $updated = DB::transaction(function () use ($waitlist, $request, $timeSync): bool {
            $lockedWaitlist = Waitlist::whereKey($waitlist->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedWaitlist->user_id === $request->user()->id, 403);
            $shiftStart = $timeSync->getShiftStartTime($lockedWaitlist->serve_date->copy());
            abort_if(now()->greaterThanOrEqualTo($shiftStart), 422, 'Đã đến giờ bắt đầu ca, không thể rút khỏi danh sách chờ.');
            if ($lockedWaitlist->status !== Waitlist::STATUS_WAITING) {
                abort(422, 'Mục chờ đã được xử lý hoặc hết hạn.');
            }
            $lockedWaitlist->update(['status' => Waitlist::STATUS_CANCELLED]);

            return true;
        });

        return back()->with('success', 'Đã rút khỏi danh sách chờ.');
    }
}
