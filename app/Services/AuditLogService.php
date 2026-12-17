<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Nhật ký dùng chung (HT03, HT05, TKH18). Không ghi mật khẩu hoặc OTP.
 * Thông tin thiết bị/IP của yêu cầu được lưu trong after_data._client để hiển thị chi tiết (UC-2.6).
 */
class AuditLogService
{
    /** Nhóm hoạt động dùng cho bộ lọc nhật ký (UC-2.6 bước 3). */
    public const ACTION_GROUPS = [
        'auth' => ['label' => 'Đăng nhập / Đăng xuất', 'roles' => ['*'], 'actions' => ['login', 'login_failed', 'login_blocked', 'logout']],
        'password' => ['label' => 'Đổi / đặt lại mật khẩu, OTP', 'roles' => ['*'], 'actions' => ['change_password', 'change_password_failed', 'change_password_locked', 'reset_password', 'otp_sent', 'otp_failed', 'otp_locked', 'password_reset_verified']],
        'profile' => ['label' => 'Cập nhật thông tin cá nhân', 'roles' => ['*'], 'actions' => ['update_profile']],
        'meal' => ['label' => 'Đăng ký / hủy / nhượng suất, danh sách chờ, QR', 'roles' => ['*'], 'actions' => ['register_meal', 'cancel_meal', 'change_meal_date', 'reissue_qr', 'create_direct_transfer', 'create_public_transfer', 'accept_transfer', 'reject_transfer', 'cancel_transfer', 'join_waitlist', 'leave_waitlist', 'register_from_transfer', 'transfer_out']],
        'feedback_sent' => ['label' => 'Gửi phản hồi', 'roles' => ['*'], 'actions' => ['submit_feedback']],
        'menu' => ['label' => 'Lập / cập nhật / gửi duyệt thực đơn, đề xuất điều chỉnh', 'roles' => ['kitchen_staff', 'admin'], 'actions' => ['create_menu_draft', 'edit_menu_draft', 'change_menu_date', 'submit_menu', 'submit_menu_change']],
        'checkin' => ['label' => 'Check-in QR / thủ công, ghi đè No-show', 'roles' => ['kitchen_staff'], 'actions' => ['qr_checkin', 'manual_checkin', 'override_no_show']],
        'feedback_handle' => ['label' => 'Trả lời / chuyển phản hồi', 'roles' => ['kitchen_staff', 'admin'], 'actions' => ['reply_feedback', 'escalate_feedback']],
        'account_admin' => ['label' => 'Tạo / khóa / mở khóa / cập nhật tài khoản, phòng ban', 'roles' => ['admin'], 'actions' => ['create_user', 'activate_user', 'update_user', 'lock_user', 'unlock_user', 'account_email_failed', 'create_department', 'update_department']],
        'config_admin' => ['label' => 'Cấu hình lịch phục vụ và tham số', 'roles' => ['admin'], 'actions' => ['update_service_day', 'update_setting']],
        'menu_admin' => ['label' => 'Duyệt thực đơn và đề xuất điều chỉnh', 'roles' => ['admin'], 'actions' => ['approve_menu', 'reject_menu', 'approve_menu_change', 'reject_menu_change']],
        'export_admin' => ['label' => 'Xuất dữ liệu đối soát', 'roles' => ['admin'], 'actions' => ['export_report']],
    ];

    public function log(
        string $entityType,
        ?int $entityId,
        string $action,
        ?int $actorId = null,
        ?string $note = null,
        ?array $beforeData = null,
        ?array $afterData = null
    ): AuditLog {
        $request = app()->bound('request') ? request() : null;
        if ($request && (! app()->runningInConsole() || app()->runningUnitTests())) {
            $afterData = ($afterData ?? []) + ['_client' => [
                'ip' => $request->ip(),
                'agent' => mb_substr((string) $request->userAgent(), 0, 255),
            ]];
        }

        return AuditLog::create([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => $action,
            'actor_id' => $actorId,
            'note' => $note,
            'before_data' => $beforeData,
            'after_data' => $afterData,
            'created_at' => now(),
        ]);
    }

    /** @return array<string, string> */
    public function groupsFor(User $user, bool $adminView = false): array
    {
        $role = $user->hasRole(User::ROLE_ADMIN, User::ROLE_ADMIN_LIMITED) ? 'admin' : ($user->hasRole(User::ROLE_KITCHEN) ? 'kitchen_staff' : 'employee');

        return collect(self::ACTION_GROUPS)
            ->filter(fn (array $group): bool => $adminView || in_array('*', $group['roles'], true) || in_array($role, $group['roles'], true))
            ->map(fn (array $group): string => $group['label'])->all();
    }

    public static function resultOf(string $action): string
    {
        return match (true) {
            str_ends_with($action, 'locked') => 'blocked',
            str_ends_with($action, 'failed') => 'failed',
            default => 'success',
        };
    }

    /**
     * Truy vấn nhật ký. Người dùng thường chỉ xem bản ghi do chính mình thực hiện hoặc tác động lên tài khoản của mình.
     *
     * @param  array{from?: ?string, to?: ?string, group?: ?string, result?: ?string, actor?: ?string, entity_type?: ?string}  $filters
     */
    public function search(array $filters, ?User $owner, int $perPage = 20): LengthAwarePaginator
    {
        $from = ! empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : null;
        $to = ! empty($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : null;
        if ($from && $to && $from->gt($to)) {
            throw ValidationException::withMessages(['from' => 'Từ ngày phải nhỏ hơn hoặc bằng Đến ngày.']);
        }
        if ($from && $to && $from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['to' => 'Khoảng thời gian tra cứu tối đa 1 năm.']);
        }

        $query = AuditLog::query()->with('actor');
        if ($owner) {
            $query->where(function (Builder $builder) use ($owner): void {
                $builder->where('actor_id', $owner->id)
                    ->orWhere(fn (Builder $q) => $q->where('entity_type', 'user')->where('entity_id', $owner->id));
            });
        }
        if ($from) {
            $query->where('created_at', '>=', $from);
        }
        if ($to) {
            $query->where('created_at', '<=', $to);
        }
        if (! empty($filters['group']) && isset(self::ACTION_GROUPS[$filters['group']])) {
            $query->whereIn('action', self::ACTION_GROUPS[$filters['group']]['actions']);
        }
        if (! empty($filters['result'])) {
            match ($filters['result']) {
                // Quy ước mã hành động: *_locked / *_blocked = Bị chặn, *_failed = Thất bại, còn lại = Thành công.
                'blocked' => $query->where('action', 'like', '%locked'),
                'failed' => $query->where('action', 'like', '%failed'),
                default => $query->where('action', 'not like', '%locked')->where('action', 'not like', '%failed'),
            };
        }
        if (! empty($filters['entity_type'])) {
            $query->where('entity_type', $filters['entity_type']);
        }
        if (! empty($filters['actor'])) {
            $term = trim((string) $filters['actor']);
            $query->whereHas('actor', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('employee_code', 'like', "%{$term}%")->orWhere('full_name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")));
        }

        return $query->latest('created_at')->latest('id')->paginate($perPage)->withQueryString();
    }
}
