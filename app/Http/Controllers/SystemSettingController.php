<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** UC-2.4 / TKH17: cài đặt tham số hệ thống, có kiểm tra ràng buộc và lưu lịch sử giá trị cũ/mới. */
class SystemSettingController extends Controller
{
    public function index(SettingsService $settings): View
    {
        $values = collect(SettingsService::DEFINITIONS)->mapWithKeys(fn ($definition, $key) => [$key => $settings->get($key)]);

        return view('admin.settings', [
            'definitions' => SettingsService::DEFINITIONS,
            'groups' => SettingsService::GROUPS,
            'values' => $values,
            'pending' => $settings->pendingChanges(),
            'history' => $settings->history(),
        ]);
    }

    public function update(Request $request, SettingsService $settings, AuditLogService $auditLog): RedirectResponse
    {
        $data = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:255'],
            'effective_date' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:255'],
            'restore_defaults' => ['nullable', 'string', 'in:all,registration,shift,feedback,security'],
            'confirmed' => ['accepted'],
        ], ['confirmed.accepted' => 'Vui lòng xác nhận thay đổi trước khi lưu.']);

        $values = $data['settings'];
        if (! empty($data['restore_defaults'])) {
            foreach (SettingsService::DEFINITIONS as $key => $definition) {
                if ($data['restore_defaults'] === 'all' || $definition['group'] === $data['restore_defaults']) {
                    $values[$key] = $definition['default'];
                }
            }
        }
        $changes = $settings->save($request->user(), $values, $data['effective_date'] ?? null, $data['reason'] ?? null, $auditLog);

        return back()->with('success', $changes === []
            ? 'Không có tham số nào thay đổi.'
            : 'Đã lưu '.count($changes).' tham số: '.collect($changes)->map(fn ($c) => $c['key'].' '.$c['old'].' → '.$c['new'].' (hiệu lực '.$c['effective_from']->format('d/m/Y H:i').')')->implode('; ').'.');
    }
}
