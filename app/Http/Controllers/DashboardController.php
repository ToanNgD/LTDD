<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Services\DashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function redirectByRole(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasRole('admin')) {
            return redirect()->route('admin.dashboard');
        }
        if ($user->hasRole('kitchen_staff')) {
            return redirect()->route('kitchen.dashboard');
        }

        return redirect()->route('employee.dashboard');
    }

    public function employee(Request $request, DashboardService $service): View
    {
        return view('dashboard.employee', $service->employee($request->user()) + ['screen' => 'overview']);
    }

    public function employeeScreen(Request $request, DashboardService $service, string $screen): View|RedirectResponse
    {
        if ($screen === 'upcoming') {
            return redirect()->route('employee.screens.show', 'registration');
        }

        if ($screen === 'transfers') {
            return redirect()->route('employee.transfers.index');
        }
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'week' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $selectedDate = $screen === 'menu' ? ($filters['date'] ?? null) : null;
        $selectedWeek = $screen === 'menu' ? ($filters['week'] ?? null) : null;

        return view('dashboard.employee', $service->employee($request->user(), $selectedDate, $selectedWeek) + ['screen' => $screen]);
    }

    public function kitchen(DashboardService $service): View
    {
        return view('dashboard.kitchen', $service->kitchen() + ['screen' => 'overview']);
    }

    public function kitchenScreen(Request $request, DashboardService $service, string $screen): View|RedirectResponse
    {
        if ($screen === 'no-shows') {
            return redirect()->route('kitchen.screens.show', ['screen' => 'attendance', 'status' => 'no_show']);
        }
        if ($screen === 'attendance') {
            $request->validate(['status' => ['nullable', 'in:all,registered,checked_in,no_show']]);
        }
        $data = $service->kitchen() + ['screen' => $screen];

        if ($screen === 'menu' && $request->filled('edit_date')) {
            $request->validate(['edit_date' => ['required', 'date_format:Y-m-d']]);
            $data['editMenu'] = Menu::whereDate('serve_date', $request->query('edit_date'))->firstOrFail();
        } else {
            $data['editMenu'] = null;
        }

        return view('dashboard.kitchen', $data);
    }

    public function admin(DashboardService $service): View
    {
        return view('dashboard.admin', $service->admin() + ['screen' => 'overview']);
    }

    public function adminScreen(DashboardService $service, string $screen): View
    {
        return view('dashboard.admin', $service->admin() + ['screen' => $screen]);
    }
}
