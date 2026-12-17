<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\MenuChangeRequest;
use App\Services\DashboardService;
use App\Services\MenuService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function redirectByRole(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasRole('admin', 'admin_limited')) {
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
            return redirect()->route('employee.screens.show', ['screen' => 'menu', ...$request->only(['date', 'week'])]);
        }

        if ($screen === 'registration') {
            $screen = 'menu';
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

    public function kitchenScreen(Request $request, DashboardService $service, MenuService $menuService, string $screen): View|RedirectResponse
    {
        if ($screen === 'no-shows') {
            return redirect()->route('kitchen.screens.show', ['screen' => 'attendance', 'status' => 'no_show']);
        }
        if ($screen === 'recent-menus') {
            // "Thực đơn gần đây" đã gộp vào trang Thực đơn; giữ đường dẫn cũ để liên kết/thông báo cũ vẫn mở đúng trang.
            return redirect()->route('kitchen.screens.show', ['screen' => 'menu', ...$request->only(['status', 'date_from', 'date_to', 'sort', 'page'])]);
        }
        if ($screen === 'attendance') {
            $request->validate(['status' => ['nullable', 'in:all,registered,checked_in,no_show']]);
        }
        $data = $service->kitchen() + ['screen' => $screen];

        if ($screen === 'menu') {
            $filters = $request->validate([
                'status' => ['nullable', 'in:draft,pending,approved,rejected,expired'],
                'date_from' => ['nullable', 'date_format:Y-m-d'],
                'date_to' => ['nullable', 'date_format:Y-m-d', $request->filled('date_from') ? 'after_or_equal:date_from' : 'nullable'],
                'sort' => ['nullable', 'in:date_desc,date_asc,cost_asc,cost_desc'],
                'page' => ['nullable', 'integer', 'min:1'],
            ]);
            [$column, $direction] = match ($filters['sort'] ?? 'date_desc') {
                'date_asc' => ['serve_date', 'asc'],
                'cost_asc' => ['estimated_cost', 'asc'],
                'cost_desc' => ['estimated_cost', 'desc'],
                default => ['serve_date', 'desc'],
            };
            $query = Menu::query();
            if (! empty($filters['status'])) {
                $query->where('status', $filters['status']);
            }
            if (! empty($filters['date_from'])) {
                $query->whereDate('serve_date', '>=', $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $query->whereDate('serve_date', '<=', $filters['date_to']);
            }
            $data['menus'] = $query->with(['changeRequests' => fn ($q) => $q->latest()])->orderBy($column, $direction)->orderBy('id')->paginate(10)->withQueryString();
            $data['menuService'] = $menuService;
            $data['changeRequestStatusLabels'] = MenuChangeRequest::STATUS_LABELS;
        }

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
