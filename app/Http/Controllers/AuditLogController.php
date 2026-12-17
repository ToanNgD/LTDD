<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** HT05: Admin xem, lọc nhật ký nghiệp vụ; không sửa/xóa qua giao diện. */
class AuditLogController extends Controller
{
    public function index(Request $request, AuditLogService $auditLog): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'group' => ['nullable', 'string', 'max:40'],
            'result' => ['nullable', 'in:success,failed,blocked'],
            'actor' => ['nullable', 'string', 'max:100'],
            'entity_type' => ['nullable', 'string', 'max:60'],
        ]);

        return view('audit.index', [
            'logs' => $auditLog->search($filters, null, 25),
            'filters' => $filters,
            'groups' => $auditLog->groupsFor($request->user(), true),
            'adminView' => true,
        ]);
    }
}
