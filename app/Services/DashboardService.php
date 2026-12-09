<?php

namespace App\Services;

use App\Models\DailyMenu;
use App\Models\GuestBooking;
use App\Models\MealAttendance;
use App\Models\MealComplaint;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Support\Carbon;

class DashboardService
{
    public function employee(User $user): array
    {
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $role = $user->hasRole('kitchen_staff') ? 'kitchen_staff' : 'employee';
        $notifications = app(MenuNotificationService::class)->forUser($user, 5);
        $monthlyCounts = MealAttendance::where('user_id', $user->id)
            ->whereBetween('meal_date', [$monthStart, $monthEnd])
            ->selectRaw('status, COUNT(*) as status_count')
            ->groupBy('status')
            ->pluck('status_count', 'status');

        return [
            'monthlyStats' => [
                'registered' => (int) ($monthlyCounts['registered'] ?? 0) + (int) ($monthlyCounts['checked_in'] ?? 0),
                'checkedIn' => (int) ($monthlyCounts['checked_in'] ?? 0),
                'noShow' => (int) ($monthlyCounts['no_show'] ?? 0),
                'cancelled' => (int) ($monthlyCounts['cancelled'] ?? 0),
            ],
            'menus' => DailyMenu::whereDate('menu_date', '>=', $today)
                ->orderBy('menu_date')->limit(14)->get(),
            'meals' => MealAttendance::where('user_id', $user->id)
                ->whereDate('meal_date', '>=', $today)
                ->orderBy('meal_date')->limit(14)->get(),
            'mealHistory' => MealAttendance::where('user_id', $user->id)
                ->whereDate('meal_date', '<', $today)
                ->orderByDesc('meal_date')->limit(30)->get(),
            'guestBookings' => GuestBooking::where('user_id', $user->id)
                ->whereDate('booking_date', '>=', $today)
                ->orderBy('booking_date')->get(),
            'menuNotifications' => $notifications,
            'notices' => Notice::query()->where(function ($query) use ($role) {
                $query->where('target_role', 'all')->orWhere('target_role', $role);
            })->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>=', now());
            })->latest()->limit(5)->get(),
            'complaints' => MealComplaint::where('user_id', $user->id)->latest('created_date')->limit(5)->get(),
        ];
    }

    public function kitchen(): array
    {
        $todayMeals = MealAttendance::with('user.employeeProfile')
            ->whereDate('meal_date', today())
            ->orderBy('status')->get();

        return [
            'todayMeals' => $todayMeals,
            'mealStats' => [
                'registered' => $todayMeals->whereIn('status', ['registered', 'checked_in'])->count(),
                'checkedIn' => $todayMeals->where('status', 'checked_in')->count(),
                'pending' => $todayMeals->where('status', 'registered')->count(),
                'noShow' => $todayMeals->where('status', 'no_show')->count(),
            ],
            'menus' => DailyMenu::orderByDesc('menu_date')->limit(14)->get(),
            'menuNotifications' => app(MenuNotificationService::class)->forUser(auth()->user(), 5),
        ];
    }

    public function admin(): array
    {
        $tomorrow = Carbon::tomorrow()->toDateString();

        return [
            'employeeCount' => User::whereIn('role', ['employee', 'student'])
                ->where('is_approved', true)->where('is_blocked', false)->count(),
            'pendingUsers' => User::where('is_approved', false)->count(),
            'tomorrowMeals' => MealAttendance::whereDate('meal_date', $tomorrow)
                ->where('is_active', true)->count(),
            'pendingMenus' => DailyMenu::where('approval_status', 'pending_approval')->count(),
            'pendingComplaints' => MealComplaint::whereIn('status', ['new', 'pending', 'in_progress'])->count(),
            'recentMenus' => DailyMenu::orderByDesc('menu_date')->limit(10)->get(),
        ];
    }
}
