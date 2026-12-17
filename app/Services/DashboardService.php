<?php

namespace App\Services;

use App\Models\Feedback;
use App\Models\MealRegistration;
use App\Models\Menu;
use App\Models\Notice;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Carbon;

class DashboardService
{
    public function __construct(private readonly MenuService $menus) {}

    public function employee(User $user, ?string $selectedDate = null, ?string $selectedWeek = null): array
    {
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        $this->menus->syncApprovalDeadlines();
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $role = $user->hasRole('kitchen_staff') ? 'kitchen_staff' : 'employee';
        $notifications = app(NotificationService::class)->forUser($user, 5);
        $monthlyCounts = MealRegistration::where('user_id', $user->id)
            ->whereBetween('serve_date', [$monthStart, $monthEnd])
            ->selectRaw('status, COUNT(*) as status_count')
            ->groupBy('status')
            ->pluck('status_count', 'status');

        $menuAnchor = Carbon::parse($selectedDate ?? $selectedWeek ?? $today);
        $menuStart = $selectedDate ? $menuAnchor->copy()->startOfDay() : $menuAnchor->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $menuEnd = $selectedDate ? $menuAnchor->copy()->endOfDay() : $menuStart->copy()->addDays(6)->endOfDay();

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
            'menus' => Menu::whereDate('serve_date', '>=', $menuStart->toDateString())
                ->whereDate('serve_date', '<=', $menuEnd->toDateString())
                ->where('status', Menu::STATUS_APPROVED)
                ->orderBy('serve_date')->get(),
            'menuRangeStart' => $menuStart,
            'menuRangeEnd' => $menuEnd,
            'registrationCutoff' => SystemSetting::getValue('cutoff_time', '08:00'),
            'meals' => MealRegistration::where('user_id', $user->id)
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
            'complaints' => Feedback::with('mealRegistration')->where('user_id', $user->id)->latest()->limit(5)->get(),
            'feedbackEligibleMeals' => MealRegistration::with('checkin')
                ->where('user_id', $user->id)
                ->where('status', MealRegistration::STATUS_CHECKED_IN)
                ->whereHas('checkin', fn ($query) => $query->where('checked_at', '>=', now()->subDays((int) SystemSetting::getValue('feedback_window_days', '3'))))
                ->whereDoesntHave('feedback')
                ->orderByDesc('serve_date')
                ->get(),
        ];
    }

    public function kitchen(): array
    {
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        $this->menus->syncApprovalDeadlines();
        $todayMeals = MealRegistration::with(['user.department', 'checkin'])
            ->whereDate('serve_date', today())
            ->whereIn('status', [
                MealRegistration::STATUS_REGISTERED,
                MealRegistration::STATUS_CHECKED_IN,
                MealRegistration::STATUS_NO_SHOW,
            ])
            ->orderBy('status')->get();

        return [
            'todayMeals' => $todayMeals,
            'noShowCutoff' => app(TimeSyncService::class)->getShiftStartTime(today())
                ->addMinutes((int) SystemSetting::getValue('distribution_minutes', '60')),
            'mealStats' => [
                'registered' => $todayMeals->whereIn('status', ['registered', 'checked_in', 'no_show'])->count(),
                'checkedIn' => $todayMeals->where('status', 'checked_in')->count(),
                'pending' => $todayMeals->where('status', 'registered')->count(),
                'noShow' => $todayMeals->where('status', 'no_show')->count(),
            ],
            'menus' => Menu::orderByDesc('serve_date')->limit(14)->get(),
            'notifications' => app(NotificationService::class)->forUser(auth()->user(), 5),
        ];
    }

    public function admin(): array
    {
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        $this->menus->syncApprovalDeadlines();
        $tomorrow = Carbon::tomorrow()->toDateString();

        return [
            'employeeCount' => User::where('role', User::ROLE_EMPLOYEE)
                ->where('status', User::STATUS_ACTIVE)->count(),
            'pendingUsers' => User::where('status', 'pending')->count(),
            'tomorrowMeals' => MealRegistration::whereDate('serve_date', $tomorrow)
                ->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])->count(),
            'pendingMenus' => Menu::where('status', Menu::STATUS_PENDING)->count(),
            'pendingMenuItems' => Menu::with('submitter')->where('status', Menu::STATUS_PENDING)->orderBy('serve_date')->get(),
            'pendingComplaints' => Feedback::whereIn('status', [Feedback::STATUS_PENDING, Feedback::STATUS_ESCALATED_ADMIN])->count(),
            'recentMenus' => Menu::orderByDesc('serve_date')->limit(10)->get(),
        ];
    }
}
