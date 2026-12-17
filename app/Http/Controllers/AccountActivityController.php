<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** UC-2.6 / TKH18: người dùng tra cứu nhật ký hoạt động của chính tài khoản. */
class AccountActivityController extends Controller
{
    public function index(Request $request, AuditLogService $auditLog): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'group' => ['nullable', 'string', 'max:40'],
            'result' => ['nullable', 'in:success,failed,blocked'],
        ]);

        return view('audit.index', [
            'logs' => $auditLog->search($filters, $request->user()),
            'filters' => $filters,
            'groups' => $auditLog->groupsFor($request->user()),
            'adminView' => false,
        ]);
    }
}
