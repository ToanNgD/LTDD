<?php

namespace App\Services;

use App\Models\Feedback;
use App\Models\MealCheckin;
use App\Models\MealRegistration;
use App\Models\Menu;
use App\Models\MenuChangeRequest;
use App\Models\MenuPublication;
use App\Models\Notice;
use App\Models\User;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DashboardService
{
    public function __construct(
        private readonly MenuService $menus,
        private readonly SettingsService $settings,
        private readonly ServiceCalendarService $calendar,
        private readonly MealRegistrationService $registrations,
        private readonly MealReportService $reports,
    ) {}

    /**
     * TD08 / DK01: thực đơn đã công bố theo ngày với nhãn Đã duyệt, Dự phòng, Không phục vụ hoặc Chưa có thực đơn.
     * Không hiển thị bản nháp hoặc chưa duyệt cho người xem thông thường.
     *
     * @return Collection<int, array{date: Carbon, is_open: bool, label: string, label_class: string, dishes: ?string, note: ?string, source_date: ?Carbon, closed_reason: ?string}>
     */
    public function publishedMenus(Carbon $start, Carbon $end): Collection
    {
        $publications = MenuPublication::query()->with('sourceMenu')
            ->whereDate('serve_date', '>=', $start->toDateString())->whereDate('serve_date', '<=', $end->toDateString())->get()
            ->keyBy(fn (MenuPublication $publication) => $publication->serve_date->toDateString());
        $approved = Menu::query()->where('status', Menu::STATUS_APPROVED)
            ->whereDate('serve_date', '>=', $start->toDateString())->whereDate('serve_date', '<=', $end->toDateString())->get()
            ->keyBy(fn (Menu $menu) => $menu->serve_date->toDateString());

        return collect(CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay()))->map(function (Carbon $day) use ($publications, $approved): array {
            $key = $day->toDateString();
            $isOpen = $this->calendar->isOpen($day);
            $publication = $publications->get($key);
            $menu = $approved->get($key);
            $base = ['date' => $day->copy(), 'is_open' => $isOpen, 'dishes' => null, 'note' => null, 'source_date' => null, 'closed_reason' => null];

            if (! $isOpen) {
                return $base + ['label' => 'Không phục vụ', 'label_class' => 'text-bg-secondary', 'closed_reason' => $this->calendar->closedReason($day)];
            }
            if ($publication) {
                $fallback = $publication->source_type === 'fallback';

                return array_merge($base, [
                    'label' => $fallback ? 'Dự phòng' : 'Đã duyệt',
                    'label_class' => $fallback ? 'text-bg-warning' : 'text-bg-success',
                    'dishes' => $publication->dishes_snapshot,
                    'note' => $fallback ? null : $publication->sourceMenu?->note,
                    'source_date' => $fallback ? $publication->sourceMenu?->serve_date : null,
                ]);
            }
            if ($menu) {
                return array_merge($base, ['label' => 'Đã duyệt', 'label_class' => 'text-bg-success', 'dishes' => $menu->dishes, 'note' => $menu->note]);
            }

            return $base + ['label' => 'Chưa có thực đơn', 'label_class' => 'text-bg-light border'];
        });
    }

    /**
     * Suất đại diện của một ngày để hiển thị (ưu tiên suất còn hiệu lực, sau đó No-show, Đã nhượng, Đã hủy mới nhất).
     *
     * @param  Collection<int, MealRegistration>  $meals
     */
    public function primaryMeal(Collection $meals): ?MealRegistration
    {
        $priority = [MealRegistration::STATUS_REGISTERED => 0, MealRegistration::STATUS_CHECKED_IN => 0, MealRegistration::STATUS_NO_SHOW => 1, MealRegistration::STATUS_TRANSFERRED => 2, MealRegistration::STATUS_CANCELLED => 3];

        return $meals->sortBy([fn (MealRegistration $a, MealRegistration $b) => ($priority[$a->status] ?? 9) <=> ($priority[$b->status] ?? 9), fn (MealRegistration $a, MealRegistration $b) => $b->id <=> $a->id])->first();
    }

    /**
     * Suất ăn của nhân viên trong một khoảng ngày, nhóm theo ngày.
     *
     * @return Collection<string, Collection<int, MealRegistration>>
     */
    private function mealsByDate(User $user, Carbon $start, Carbon $end): Collection
    {
        return MealRegistration::with('checkin')->where('user_id', $user->id)
            ->whereDate('serve_date', '>=', $start->toDateString())->whereDate('serve_date', '<=', $end->toDateString())
            ->orderBy('serve_date')->orderByDesc('id')->get()
            ->groupBy(fn (MealRegistration $meal) => $meal->serve_date->toDateString());
    }

    public function employee(User $user, ?string $selectedDate = null, ?string $selectedWeek = null, ?string $overviewWeek = null): array
    {
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $role = $user->hasRole('kitchen_staff') ? 'kitchen_staff' : 'employee';
        $notifications = app(NotificationService::class)->forUser($user, 5);
        $monthlyCounts = MealRegistration::where('user_id', $user->id)
            ->whereDate('serve_date', '>=', $monthStart)->whereDate('serve_date', '<=', $monthEnd)
            ->selectRaw('status, COUNT(*) as status_count')
            ->groupBy('status')
            ->pluck('status_count', 'status');

        $menuAnchor = Carbon::parse($selectedDate ?? $selectedWeek ?? $today);
        $menuStart = $selectedDate ? $menuAnchor->copy()->startOfDay() : $menuAnchor->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $menuEnd = $selectedDate ? $menuAnchor->copy()->endOfDay() : $menuStart->copy()->addDays(6)->endOfDay();
        $feedbackHours = $this->settings->int('feedback_window_hours');
        $menuMeals = $this->mealsByDate($user, $menuStart, $menuEnd);
        $days = $this->publishedMenus($menuStart, $menuEnd)->map(fn (array $day) => $day + [
            'can_register' => $this->registrations->canRegisterOn($day['date']),
            'window' => $this->registrations->registrationWindow($day['date']),
            'meal' => $this->primaryMeal($menuMeals->get($day['date']->toDateString(), collect())),
        ]);

        // Lịch suất ăn theo tuần ở trang Tổng quan: chuyển được tuần trước/tuần sau.
        $overviewStart = Carbon::parse($overviewWeek ?? $today)->startOfWeek(Carbon::MONDAY)->startOfDay();
        $overviewMeals = $this->mealsByDate($user, $overviewStart, $overviewStart->copy()->addDays(6));
        $overviewDays = collect(range(0, 6))->map(function (int $offset) use ($overviewStart, $overviewMeals): array {
            $date = $overviewStart->copy()->addDays($offset);
            $dayMeals = $overviewMeals->get($date->toDateString(), collect());

            return ['date' => $date, 'meals' => $dayMeals, 'meal' => $this->primaryMeal($dayMeals)];
        });

        return [
            'monthlyStats' => [
                'registered' => (int) ($monthlyCounts['registered'] ?? 0)
                    + (int) ($monthlyCounts['checked_in'] ?? 0)
                    + (int) ($monthlyCounts['no_show'] ?? 0)
                    + (int) ($monthlyCounts['transferred'] ?? 0),
                'checkedIn' => (int) ($monthlyCounts['checked_in'] ?? 0),
                'noShow' => (int) ($monthlyCounts['no_show'] ?? 0),
                'cancelled' => (int) ($monthlyCounts['cancelled'] ?? 0),
            ],
            'menuDays' => $days,
            'overviewWeekStart' => $overviewStart,
            'overviewDays' => $overviewDays,
            'menus' => $days->filter(fn (array $day) => $day['dishes'] !== null)->values(),
            'menuRangeStart' => $menuStart,
            'menuRangeEnd' => $menuEnd,
            'registrationCutoff' => $this->settings->get('cutoff_time'),
            'registrationOpenDays' => $this->settings->int('registration_open_days'),
            'meals' => MealRegistration::with('checkin')->where('user_id', $user->id)
                ->whereDate('serve_date', '>=', $today)
                ->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])
                ->orderBy('serve_date')->limit(14)->get(),
            'mealHistory' => MealRegistration::where('user_id', $user->id)
                ->where(function ($query) use ($today): void {
                    $query->whereDate('serve_date', '<', $today)
                        ->orWhereIn('status', [MealRegistration::STATUS_CANCELLED, MealRegistration::STATUS_TRANSFERRED]);
                })
                ->orderByDesc('serve_date')->limit(30)->get(),
            'notifications' => $notifications,
            'notices' => Notice::query()->where(function ($query) use ($role) {
                $query->where('target_role', 'all')->orWhere('target_role', $role);
            })->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>=', now());
            })->latest()->limit(5)->get(),
            'complaints' => app(FeedbackService::class)->mine($user),
            'feedbackWindowHours' => $feedbackHours,
            'feedbackEligibleMeals' => MealRegistration::with('checkin')
                ->where('user_id', $user->id)
                ->where('status', MealRegistration::STATUS_CHECKED_IN)
                ->whereHas('checkin', fn ($query) => $query->where('checked_at', '>=', now()->subHours($feedbackHours)))
                ->whereDoesntHave('feedback')
                ->orderByDesc('serve_date')
                ->get(),
        ];
    }

    public function kitchen(): array
    {
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        $todayMeals = MealRegistration::with(['user.department', 'checkin'])
            ->whereDate('serve_date', today())
            ->whereIn('status', [
                MealRegistration::STATUS_REGISTERED,
                MealRegistration::STATUS_CHECKED_IN,
                MealRegistration::STATUS_NO_SHOW,
            ])
            ->orderBy('status')->get();
        $todayStats = $this->reports->dayStats(today());

        return [
            'todayMeals' => $todayMeals,
            'todayStats' => $todayStats,
            'tomorrowStats' => $this->reports->dayStats(today()->addDay()),
            'noShowCutoff' => $this->settings->distributionEndAt(today()),
            'shiftStart' => $this->settings->shiftStartAt(today()),
            'mealStats' => [
                'registered' => $todayStats['is_locked'] ? (int) $todayStats['locked_count'] : $todayStats['provisional'],
                'checkedIn' => $todayStats['checked_in'],
                'pending' => $todayStats['pending'],
                'noShow' => $todayStats['no_show'],
            ],
            'menus' => Menu::orderByDesc('serve_date')->limit(14)->get(),
            'notifications' => app(NotificationService::class)->forUser(auth()->user(), 5),
            'overrideTypes' => MealCheckin::OVERRIDE_TYPES,
        ];
    }

    public function admin(): array
    {
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        $tomorrow = Carbon::tomorrow();

        return [
            'employeeCount' => User::where('status', User::STATUS_ACTIVE)->count(),
            'pendingUsers' => User::where('status', User::STATUS_PENDING)->count(),
            'tomorrowMeals' => MealRegistration::whereDate('serve_date', $tomorrow->toDateString())
                ->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])->count(),
            'todayStats' => $this->reports->dayStats(today()),
            'pendingMenus' => Menu::where('status', Menu::STATUS_PENDING)->count(),
            'pendingMenuItems' => Menu::with('submitter')->where('status', Menu::STATUS_PENDING)->orderBy('serve_date')->get(),
            'pendingComplaints' => Feedback::whereIn('status', [Feedback::STATUS_PENDING, Feedback::STATUS_ESCALATED_ADMIN])->count(),
            'overdueComplaints' => Feedback::whereNotNull('overdue_at')->where('status', '!=', Feedback::STATUS_RESOLVED)->count(),
            'recentMenus' => Menu::orderByDesc('serve_date')->limit(10)->get(),
            // Tổng quan chỉ hiện việc còn phải xử lý (chờ duyệt, còn hạn hoặc đã quá hạn), ẩn bản đã duyệt.
            'actionItems' => app(MenuApprovalQueueService::class)->rows()
                ->where('status', Menu::STATUS_PENDING)
                ->sortBy(fn (array $row) => $row['deadline']?->timestamp ?? PHP_INT_MAX)->values(),
            'changeRequests' => MenuChangeRequest::with(['menu', 'requester', 'reviewer'])
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest()->limit(20)->get(),
            'pendingChangeRequests' => MenuChangeRequest::where('status', MenuChangeRequest::STATUS_PENDING)->count(),
            'menuService' => $this->menus,
        ];
    }
}
