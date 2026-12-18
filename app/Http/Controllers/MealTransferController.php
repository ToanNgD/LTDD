<?php

namespace App\Http\Controllers;

use App\Http\Requests\JoinWaitlistRequest;
use App\Http\Requests\StoreMealTransferRequest;
use App\Models\MealRegistration;
use App\Models\MealTransfer;
use App\Models\Waitlist;
use App\Services\MealTransferService;
use App\Services\TimeSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class MealTransferController extends Controller
{
    public function index(Request $request, TimeSyncService $timeSync, MealTransferService $service): View
    {
        $user = $request->user();
        if (! Schema::hasTable('meal_registrations') || ! Schema::hasTable('meal_transfers') || ! Schema::hasTable('waitlists')) {
            return view('meals.transfers', [
                'meals' => collect(),
                'receivedMeals' => collect(),
                'publicStatus' => null,
                'incoming' => collect(),
                'outgoing' => collect(),
                'waitlists' => collect(),
                'transferHistory' => collect(),
                'workflowTablesMissing' => true,
            ]);
        }

        $timeSync->syncTimeBasedStatuses();
        $statusDate = $request->validate(['status_date' => ['nullable', 'date_format:Y-m-d']])['status_date'] ?? today()->toDateString();
        $outgoing = MealTransfer::with(['toUser', 'mealRegistration'])->where('from_user_id', $user->id)
            ->whereIn('status', [MealTransfer::STATUS_WAITING, MealTransfer::STATUS_PENDING_ACCEPT])->latest()->get();
        $publicOfferDates = $outgoing->filter(fn (MealTransfer $transfer) => $transfer->type === MealTransfer::TYPE_PUBLIC && $transfer->status === MealTransfer::STATUS_WAITING)
            ->map(fn (MealTransfer $transfer) => $transfer->mealRegistration->serve_date->toDateString())->unique()->values();
        if ($publicOfferDates->isNotEmpty()) {
            $publicOfferPositions = MealTransfer::with('mealRegistration:id,serve_date')
                ->where('type', MealTransfer::TYPE_PUBLIC)
                ->where('status', MealTransfer::STATUS_WAITING)
                ->whereHas('mealRegistration', fn ($query) => $query->whereIn('serve_date', $publicOfferDates))
                ->orderBy('created_at')->orderBy('id')->get()
                ->groupBy(fn (MealTransfer $transfer) => $transfer->mealRegistration->serve_date->toDateString())
                ->map(fn ($offers) => $offers->pluck('id')->values());

            $outgoing->each(function (MealTransfer $transfer) use ($publicOfferPositions): void {
                if ($transfer->type !== MealTransfer::TYPE_PUBLIC || $transfer->status !== MealTransfer::STATUS_WAITING) {
                    return;
                }

                $offerIds = $publicOfferPositions->get($transfer->mealRegistration->serve_date->toDateString(), collect());
                $position = $offerIds->search($transfer->id);
                $transfer->setAttribute('public_position', $position === false ? null : $position + 1);
            });
        }

        return view('meals.transfers', [
            // NH01: chỉ suất tự đăng ký mới được nhượng; suất nhận từ nhượng không được nhượng lại.
            'meals' => MealRegistration::where('user_id', $user->id)->where('status', MealRegistration::STATUS_REGISTERED)->where('source', MealRegistration::SOURCE_SELF)->whereDate('serve_date', '>=', today())->orderBy('serve_date')->get(),
            'receivedMeals' => MealRegistration::where('user_id', $user->id)->where('status', MealRegistration::STATUS_REGISTERED)->where('source', MealRegistration::SOURCE_TRANSFER)->whereDate('serve_date', '>=', today())->orderBy('serve_date')->get(),
            'publicStatus' => $service->publicStatus(Carbon::parse($statusDate), $user),
            'incoming' => MealTransfer::with(['fromUser', 'mealRegistration'])->where('to_user_id', $user->id)->where('status', MealTransfer::STATUS_PENDING_ACCEPT)->orderBy('created_at')->get(),
            'outgoing' => $outgoing,
            'waitlists' => Waitlist::where('user_id', $user->id)->where('status', Waitlist::STATUS_WAITING)->orderBy('serve_date')->get(),
            'workflowTablesMissing' => false,
            'transferHistory' => MealTransfer::with(['fromUser', 'toUser', 'mealRegistration', 'receivedRegistration'])
                ->where(fn ($query) => $query->where('from_user_id', $user->id)->orWhere('to_user_id', $user->id))
                ->latest('id')->paginate(15)->withQueryString(),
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

        return redirect()->route('employee.transfers.index', ['tab' => 'requests'])->with('success', 'Đã tạo yêu cầu nhượng suất.');
    }

    public function preview(StoreMealTransferRequest $request, MealTransferService $service): JsonResponse
    {
        $data = $request->validated();
        $meal = MealRegistration::findOrFail($data['meal_id']);
        abort_unless($data['type'] === 'direct', 422);
        $recipient = $service->previewRecipient($meal, $request->user(), $data['employee_code']);

        return response()->json(['employee_code' => $recipient->employee_code, 'full_name' => $recipient->full_name, 'department' => $recipient->department?->name ?? 'Chưa phân công', 'serve_date' => $meal->serve_date->format('d/m/Y')]);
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

    public function leaveWaitlist(Request $request, Waitlist $waitlist, MealTransferService $service): RedirectResponse
    {
        $service->leaveWaitlist($waitlist, $request->user());

        return back()->with('success', 'Đã rút khỏi danh sách chờ.');
    }
}
