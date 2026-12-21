<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\MenuChangeRequest;
use App\Services\MenuApprovalQueueService;
use App\Services\MenuService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** UC-3.5, UC-3.6, UC-3.8: một danh sách yêu cầu phê duyệt (gửi duyệt thực đơn và đề xuất điều chỉnh). */
class AdminMenuApprovalController extends Controller
{
    public function index(Request $request, MenuApprovalQueueService $queue, MenuService $menus): View
    {
        $menus->syncDeadlines();
        $filters = $request->validate([
            'status' => ['nullable', 'in:all,pending,approved,rejected,expired'],
            'type' => ['nullable', 'in:all,menu,change'],
            'deadline' => ['nullable', 'in:open,due_soon,overdue'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : 'nullable'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ], ['to.after_or_equal' => 'Đến ngày phải sau hoặc bằng Từ ngày.']);
        $filters['status'] ??= 'pending';

        return view('admin.menu-approvals', [
            'requests' => $queue->paginate($filters),
            'filters' => $filters,
            'pendingMenus' => Menu::query()->where('status', Menu::STATUS_PENDING)->count(),
            'pendingChanges' => MenuChangeRequest::query()->where('status', MenuChangeRequest::STATUS_PENDING)->count(),
            'menuService' => $menus,
        ]);
    }
}
