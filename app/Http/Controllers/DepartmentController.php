<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** TKH09: tạo, cập nhật, tra cứu phòng ban; không làm mất liên kết tài khoản và dữ liệu lịch sử. */
class DepartmentController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($filters['search'] ?? ''));

        return view('admin.departments', [
            'departments' => Department::query()->withCount('users')
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%")))
                ->orderBy('name')->paginate(20)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request, AuditLogService $auditLog): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:departments,code'],
            'name' => ['required', 'string', 'max:120', 'unique:departments,name'],
        ], $this->messages());
        $department = Department::create(['code' => strtoupper(trim($data['code'])), 'name' => trim($data['name'])]);
        $auditLog->log('department', $department->id, 'create_department', $request->user()->id, 'Tạo phòng ban '.$department->code.' – '.$department->name, null, $department->only(['code', 'name']));

        return back()->with('success', 'Đã thêm phòng ban '.$department->name.'.');
    }

    public function update(Request $request, Department $department, AuditLogService $auditLog): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('departments', 'code')->ignore($department->id)],
            'name' => ['required', 'string', 'max:120', Rule::unique('departments', 'name')->ignore($department->id)],
        ], $this->messages());
        $before = $department->only(['code', 'name']);
        $department->update(['code' => strtoupper(trim($data['code'])), 'name' => trim($data['name'])]);
        $auditLog->log('department', $department->id, 'update_department', $request->user()->id, 'Cập nhật phòng ban '.$department->code, $before, $department->only(['code', 'name']));

        return back()->with('success', 'Đã cập nhật phòng ban. Tài khoản và dữ liệu lịch sử vẫn giữ liên kết.');
    }

    private function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã phòng ban.',
            'code.regex' => 'Mã phòng ban chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới.',
            'code.unique' => 'Mã phòng ban đã tồn tại.',
            'name.required' => 'Vui lòng nhập tên phòng ban.',
            'name.unique' => 'Tên phòng ban đã tồn tại.',
        ];
    }
}
