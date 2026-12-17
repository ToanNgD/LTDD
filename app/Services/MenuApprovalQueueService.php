<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Menu;
use App\Models\MenuChangeRequest;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Màn Duyệt thực đơn của Admin (UC-3.5, UC-3.6, UC-3.8): gộp yêu cầu gửi duyệt thực đơn và đề xuất điều chỉnh
 * vào một danh sách, cột đầu là thời điểm gửi yêu cầu; lọc theo trạng thái, loại, hạn xử lý và khoảng thời gian gửi.
 */
class MenuApprovalQueueService
{
    public const DEADLINE_FILTERS = [
        'open' => 'Còn hạn xử lý',
        'due_soon' => 'Sắp hết hạn (trong 24 giờ)',
        'overdue' => 'Đã quá hạn',
    ];

    public const TYPE_LABELS = [
        'menu' => 'Gửi duyệt thực đơn',
        'change' => 'Đề xuất điều chỉnh',
    ];

    public function __construct(protected MenuService $menus) {}

    /**
     * @param  array{status?: ?string, type?: ?string, deadline?: ?string, from?: ?string, to?: ?string, search?: ?string, page?: ?int}  $filters
     */
    public function paginate(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $rows = $this->filter($this->rows(), $filters, now());
        $page = max(1, (int) ($filters['page'] ?? 1));

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );
    }

    /** @return Collection<int, array<string, mixed>> */
    public function rows(): Collection
    {
        $menus = Menu::query()->with(['submitter', 'approver'])->whereNotNull('submitted_at')->get();
        $logs = AuditLog::query()->with('actor')->where('entity_type', 'menu')->whereIn('entity_id', $menus->pluck('id'))
            ->whereIn('action', ['create_menu_draft', 'submit_menu', 'approve_menu', 'reject_menu', 'expire_menu_approval', 'edit_menu_draft', 'approve_menu_change'])
            ->orderBy('created_at')->orderBy('id')->get()->groupBy('entity_id');

        $menuRows = $menus->map(function (Menu $menu) use ($logs): array {
            $history = $logs->get($menu->id, collect());
            $lastReject = $history->where('action', 'reject_menu')->last();
            $status = match ($menu->status) {
                Menu::STATUS_DRAFT => Menu::STATUS_REJECTED,
                default => $menu->status,
            };
            $processedAt = match ($status) {
                Menu::STATUS_APPROVED => $menu->approved_at,
                Menu::STATUS_REJECTED => $lastReject?->created_at,
                Menu::STATUS_EXPIRED => $history->where('action', 'expire_menu_approval')->last()?->created_at ?? $this->menus->approvalDeadline($menu->serve_date),
                default => null,
            };
            $processedBy = match ($status) {
                Menu::STATUS_APPROVED => $menu->approver?->full_name,
                Menu::STATUS_REJECTED => $lastReject?->actor?->full_name,
                Menu::STATUS_EXPIRED => 'Hệ thống (quá hạn chốt)',
                default => null,
            };

            return [
                'key' => 'menu-'.$menu->id,
                'type' => 'menu',
                'submitted_at' => $menu->submitted_at,
                'serve_date' => $menu->serve_date,
                'content' => (string) $menu->dishes,
                'original' => null,
                'change_reason' => null,
                'requester' => $menu->submitter?->full_name ?: 'Bếp',
                'deadline' => $this->menus->approvalDeadline($menu->serve_date),
                'status' => $status,
                'status_label' => Menu::STATUS_LABELS[$status] ?? $status,
                'editing' => $menu->status === Menu::STATUS_DRAFT,
                'processed_at' => $processedAt,
                'processed_by' => $processedBy,
                'reason' => $menu->reject_reason ?? $lastReject?->after_data['reason'] ?? null,
                'version' => $this->menus->submissionVersion($menu),
                'history' => $history->map(fn (AuditLog $log): array => [
                    'at' => $log->created_at,
                    'label' => $this->historyLabel($log->action),
                    'actor' => $log->actor?->full_name ?? 'Hệ thống',
                    'note' => $log->action === 'reject_menu' ? ($log->after_data['reason'] ?? null) : null,
                ])->values()->all(),
                'model' => $menu,
                'search' => mb_strtolower($menu->dishes.' '.($menu->submitter?->full_name ?? '').' '.$menu->note),
            ];
        });

        $changeRows = MenuChangeRequest::query()->with(['menu', 'requester', 'reviewer'])->get()
            ->filter(fn (MenuChangeRequest $request): bool => $request->menu !== null)
            ->map(fn (MenuChangeRequest $request): array => [
                'key' => 'change-'.$request->id,
                'type' => 'change',
                'submitted_at' => $request->created_at,
                'serve_date' => $request->menu->serve_date,
                'content' => (string) $request->proposed_dishes,
                'original' => (string) $request->original_dishes,
                'change_reason' => $request->reason,
                'requester' => $request->requester?->full_name ?: 'Bếp',
                'deadline' => $request->expires_at ?? $this->menus->changeRequestReviewDeadline($request->menu->serve_date),
                'status' => $request->status,
                'status_label' => MenuChangeRequest::STATUS_LABELS[$request->status] ?? $request->status,
                'editing' => false,
                'processed_at' => $request->status === MenuChangeRequest::STATUS_PENDING ? null : $request->reviewed_at,
                'processed_by' => $request->status === MenuChangeRequest::STATUS_PENDING ? null : ($request->reviewer?->full_name ?? 'Hệ thống'),
                'reason' => $request->status === MenuChangeRequest::STATUS_PENDING ? null : $request->review_note,
                'version' => null,
                'history' => [],
                'model' => $request,
                'search' => mb_strtolower($request->proposed_dishes.' '.$request->original_dishes.' '.$request->reason.' '.($request->requester?->full_name ?? '')),
            ]);

        return $menuRows->concat($changeRows)->values();
    }

    /** @param  Collection<int, array<string, mixed>>  $rows */
    public function filter(Collection $rows, array $filters, Carbon $now): Collection
    {
        $status = $filters['status'] ?? 'pending';
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        return $rows
            ->when($status !== 'all', fn (Collection $items) => $items->where('status', $status))
            ->when(in_array($filters['type'] ?? null, ['menu', 'change'], true), fn (Collection $items) => $items->where('type', $filters['type']))
            ->when(! empty($filters['from']), fn (Collection $items) => $items->filter(fn (array $row) => $row['submitted_at']?->toDateString() >= $filters['from']))
            ->when(! empty($filters['to']), fn (Collection $items) => $items->filter(fn (array $row) => $row['submitted_at']?->toDateString() <= $filters['to']))
            ->when($search !== '', fn (Collection $items) => $items->filter(fn (array $row) => str_contains($row['search'], $search)))
            ->when(! empty($filters['deadline']), fn (Collection $items) => $items->filter(function (array $row) use ($filters, $now): bool {
                $deadline = $row['deadline'];

                return match ($filters['deadline']) {
                    'open' => $deadline->greaterThan($now),
                    'due_soon' => $row['status'] === 'pending' && $deadline->greaterThan($now) && $deadline->lessThanOrEqualTo($now->copy()->addDay()),
                    'overdue' => $deadline->lessThanOrEqualTo($now),
                    default => true,
                };
            }))
            ->sortByDesc(fn (array $row) => $row['submitted_at']?->timestamp ?? 0)
            ->values();
    }

    private function historyLabel(string $action): string
    {
        return match ($action) {
            'create_menu_draft' => 'Bếp lập thực đơn nháp',
            'edit_menu_draft' => 'Bếp chỉnh sửa thực đơn',
            'submit_menu' => 'Bếp gửi duyệt',
            'approve_menu' => 'Admin phê duyệt',
            'reject_menu' => 'Admin từ chối',
            'expire_menu_approval' => 'Hết hạn duyệt (quá hạn chốt)',
            'approve_menu_change' => 'Duyệt đề xuất điều chỉnh',
            default => $action,
        };
    }
}
