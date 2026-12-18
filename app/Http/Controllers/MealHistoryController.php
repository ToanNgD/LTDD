<?php

namespace App\Http\Controllers;

use App\Models\MealRegistration;
use App\Services\FeedbackService;
use App\Services\MealDetailService;
use App\Services\TimeSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * UC-4.3: lịch sử suất ăn của chính nhân viên. Bộ lọc nằm dưới tiêu đề trang; mỗi dòng là một suất,
 * bấm vào dòng để xem chi tiết (thực đơn ngày đó và diễn biến của suất từ nhật ký).
 */
class MealHistoryController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request, MealDetailService $details, FeedbackService $feedbacks): View
    {
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', 'in:all,registered,checked_in,no_show,cancelled,transferred'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'date_from.date_format' => 'Từ ngày ăn không đúng định dạng ngày.',
            'date_to.date_format' => 'Đến ngày ăn không đúng định dạng ngày.',
        ]);
        if (! empty($filters['date_from']) && ! empty($filters['date_to']) && $filters['date_to'] < $filters['date_from']) {
            throw ValidationException::withMessages([
                'date_to' => 'Đến ngày ăn phải bằng hoặc sau Từ ngày ăn.',
            ]);
        }

        $query = MealRegistration::query()->with('checkin')->where('user_id', $request->user()->id);
        if (! empty($filters['month'])) {
            $month = Carbon::parse($filters['month'].'-01');
            $query->whereDate('serve_date', '>=', $month->copy()->startOfMonth()->toDateString())
                ->whereDate('serve_date', '<=', $month->copy()->endOfMonth()->toDateString());
        }
        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('serve_date', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('serve_date', '<=', $filters['date_to']);
        }

        $meals = $query->orderByDesc('serve_date')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();

        return view('meals.history', [
            'meals' => $meals,
            'mealDetails' => $details->forMeals($meals->getCollection()),
            'filters' => $filters,
            'monthOptions' => collect(range(-1, 11))->map(fn (int $offset) => now()->startOfMonth()->subMonths($offset)),
            // Nút "Phản hồi" trong Chi tiết suất ăn mở form gửi phản hồi ngay trên trang lịch sử.
            'feedbackEligibleMeals' => $feedbacks->eligibleMeals($request->user()),
            'feedbackWindowHours' => $feedbacks->windowHours(),
        ]);
    }
}
