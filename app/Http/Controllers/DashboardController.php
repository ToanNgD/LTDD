<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\MenuChangeRequest;
use App\Services\DashboardService;
use App\Services\MealDetailService;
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
        $filters = $request->validate(['week' => ['nullable', 'date_format:Y-m-d']]);

        return $this->employeeView($service->employee($request->user(), null, null, $filters['week'] ?? null), 'overview');
    }

    /** Gắn dữ liệu hộp thoại "Chi tiết suất ăn" / "Mã QR nhận suất" cho các suất hiện trên màn hình. */
    private function employeeView(array $data, string $screen): View
    {
        $modalMeals = collect();
        if ($screen === 'menu') {
            $modalMeals = $data['meals']->concat($data['menuDays']->pluck('meal'));
        } elseif ($screen === 'overview') {
            $modalMeals = $data['overviewDays']->pluck('meal');
        }
        $modalMeals = $modalMeals->filter()->unique('id')->values();

        return view('dashboard.employee', $data + [
            'screen' => $screen,
            'modalMeals' => $modalMeals,
            'mealDetails' => app(MealDetailService::class)->forMeals($modalMeals),
        ]);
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

        return $this->employeeView($service->employee($request->user(), $selectedDate, $selectedWeek), $screen);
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
                'sort' => ['nullable', 'in:date_desc,date_asc'],
                'page' => ['nullable', 'integer', 'min:1'],
            ]);
            [$column, $direction] = match ($filters['sort'] ?? 'date_desc') {
                'date_asc' => ['serve_date', 'asc'],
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
            $data['menus'] = $query->with(['changeRequests' => fn ($q) => $q->latest()])->orderBy($column, $direction)->orderBy('id')->paginate(20)->withQueryString();
            $data['menuService'] = $menuService;
            $data['changeRequestStatusLabels'] = MenuChangeRequest::STATUS_LABELS;
            $data['creationWindow'] = $menuService->creationWindow();
            // Hộp thoại xác nhận gửi duyệt mở sẵn cho các ngày vừa lưu ("Lưu và gửi duyệt", "Gửi duyệt" khi sửa).
            $confirmDates = array_values(array_filter((array) session('menu_confirm_dates', []), 'is_string'));
            $data['confirmMenus'] = $confirmDates === [] ? collect() : Menu::query()
                ->where(function ($query) use ($confirmDates): void {
                    foreach ($confirmDates as $confirmDate) {
                        $query->orWhereDate('serve_date', $confirmDate);
                    }
                })->orderBy('serve_date')->get();
        }

        $data['editMenu'] = null;
        if ($screen === 'menu' && $request->filled('edit_date')) {
            $request->validate(['edit_date' => ['required', 'date_format:Y-m-d']]);
            $editMenu = Menu::whereDate('serve_date', $request->query('edit_date'))->first();
            if (! $editMenu) {
                return redirect()->route('kitchen.screens.show', 'menu')->with('warning', 'Không tìm thấy thực đơn cần chỉnh sửa.');
            }
            // UC-3.3 Luồng con 1: không mở biểu mẫu sửa khi thực đơn không còn được phép chỉnh sửa.
            if ($blocked = $menuService->editBlockReason($editMenu)) {
                return redirect()->route('kitchen.screens.show', 'menu')->with('warning', $blocked);
            }
            $data['editMenu'] = $editMenu;
        }

        return view('dashboard.kitchen', $data);
    }

    public function admin(DashboardService $service): View
    {
        return view('dashboard.admin', $service->admin() + ['screen' => 'overview']);
    }
}
