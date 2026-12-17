<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\MealRegistration;
use App\Services\TimeSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MealHistoryController extends Controller
{
    private const ACTIONS = [
        'registered' => ['register_meal', 'change_meal_date'],
        'cancelled' => ['cancel_meal', 'cancel_by_service_calendar', 'cancel_after_meal_count_close', 'cancel_before_meal_count_close'],
        'edited' => ['reissue_qr', 'undo_checkin'],
        'checked_in' => ['qr_checkin', 'manual_checkin', 'override_no_show'],
        'no_show' => ['auto_no_show'],
        'transferred' => ['accept_transfer', 'public_transfer_fifo_matched', 'waitlist_fifo_matched', 'transfer_out', 'register_from_transfer', 'complete_transfer'],
        'admin_override' => ['admin_override_register', 'admin_override_cancel'],
    ];

    public function index(Request $request): View
    {
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'in:all,registered,cancelled,edited,checked_in,no_show,transferred,admin_override'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        if (! empty($filters['date_from']) && ! empty($filters['date_to']) && $filters['date_to'] < $filters['date_from']) {
            throw ValidationException::withMessages([
                'date_to' => 'Ngày kết thúc phải bằng hoặc sau ngày bắt đầu.',
            ]);
        }

        $userId = $request->user()->id;
        $query = AuditLog::query()
            ->whereIn('entity_type', ['meal_registration', 'meal_checkin', 'meal_transfer'])
            ->where(function ($builder) use ($userId): void {
                $builder->where('actor_id', $userId)
                    ->orWhere('before_data->user_id', $userId)
                    ->orWhere('after_data->user_id', $userId)
                    ->orWhere('after_data->from_user_id', $userId)
                    ->orWhere('after_data->to_user_id', $userId)
                    ->orWhere('after_data->waitlist_user_id', $userId);
            });

        if (! empty($filters['search'])) {
            $query->where('note', 'like', '%'.trim($filters['search']).'%');
        }
        if (! empty($filters['action']) && $filters['action'] !== 'all') {
            $query->whereIn('action', self::ACTIONS[$filters['action']]);
        }
        if (! empty($filters['date_from'])) {
            $query->where(function ($builder) use ($filters): void {
                $builder->where('after_data->serve_date', '>=', $filters['date_from'])
                    ->orWhere('before_data->serve_date', '>=', $filters['date_from']);
            });
        }
        if (! empty($filters['date_to'])) {
            $query->where(function ($builder) use ($filters): void {
                $builder->where('after_data->serve_date', '<=', $filters['date_to'])
                    ->orWhere('before_data->serve_date', '<=', $filters['date_to']);
            });
        }

        $history = $query->orderByDesc('created_at')->paginate(15)->withQueryString();
        $mealIds = $history->getCollection()
            ->whereIn('entity_type', ['meal_registration', 'meal_checkin'])
            ->pluck('entity_id')
            ->filter()
            ->unique();
        $meals = MealRegistration::query()->whereIn('id', $mealIds)->get()->keyBy('id');
        $history->getCollection()->transform(function (AuditLog $log) use ($meals): AuditLog {
            $data = array_merge($log->before_data ?? [], $log->after_data ?? []);
            unset($data['_client']);
            $meal = $meals->get($log->entity_id);
            $date = $data['serve_date'] ?? $meal?->serve_date?->toDateString();
            $log->setAttribute('meal_date', $date ? Carbon::parse($date) : null);
            $log->setAttribute('meal_type', $data['shift'] ?? $meal?->shift ?? 'lunch');
            $log->setAttribute('previous_status', $log->before_data['status'] ?? null);
            $log->setAttribute('new_status', $log->after_data['status'] ?? null);
            $log->setAttribute('reason', $log->note);
            $log->setAttribute('action_label', $this->labelFor($log->action));
            $log->setAttribute('action_group', $this->groupFor($log->action));

            return $log;
        });

        // UC-4.3: lịch suất ăn của chính mình theo tháng, kèm trạng thái và thao tác xem/cấp lại QR, hủy, đổi ngày.
        $month = Carbon::parse(($filters['month'] ?? now()->format('Y-m')).'-01');
        $calendarMeals = MealRegistration::query()->with('checkin')->where('user_id', $userId)
            ->whereDate('serve_date', '>=', $month->copy()->startOfMonth()->toDateString())->whereDate('serve_date', '<=', $month->copy()->endOfMonth()->toDateString())
            ->orderBy('serve_date')->orderBy('id')->get()->groupBy(fn (MealRegistration $meal) => $meal->serve_date->toDateString());

        return view('meals.history', ['history' => $history, 'filters' => $filters, 'month' => $month, 'calendarMeals' => $calendarMeals]);
    }

    private function labelFor(string $action): string
    {
        return match ($action) {
            'register_meal' => 'Đăng ký',
            'cancel_meal' => 'Hủy suất',
            'undo_checkin' => 'Hoàn tác check-in (dữ liệu cũ)',
            'reissue_qr' => 'Cấp lại mã QR',
            'change_meal_date' => 'Đổi ngày ăn',
            'cancel_by_service_calendar' => 'Hủy do ngày không phục vụ',
            'cancel_after_meal_count_close', 'cancel_before_meal_count_close' => 'Hủy do khóa tài khoản',
            'qr_checkin' => 'Check-in bằng QR',
            'manual_checkin' => 'Check-in thủ công',
            'override_no_show' => 'Ghi đè No-show',
            'auto_no_show' => 'No-show',
            'accept_transfer', 'public_transfer_fifo_matched', 'waitlist_fifo_matched' => 'Nhận suất nhượng',
            'transfer_out' => 'Nhượng suất',
            'register_from_transfer', 'complete_transfer' => 'Nhận suất nhượng',
            'admin_override_register' => 'Admin cấp suất',
            'admin_override_cancel' => 'Admin hủy suất',
            'import_legacy_meal' => 'Lịch sử suất ăn cũ',
            default => str($action)->replace('_', ' ')->title()->toString(),
        };
    }

    private function groupFor(string $action): string
    {
        foreach (self::ACTIONS as $group => $actions) {
            if (in_array($action, $actions, true)) {
                return $group;
            }
        }

        return $action;
    }
}
