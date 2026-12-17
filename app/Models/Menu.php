<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Menu extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    /** Tên trạng thái dùng thống nhất theo báo cáo (S09). */
    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Nháp',
        self::STATUS_PENDING => 'Chờ duyệt',
        self::STATUS_APPROVED => 'Đã duyệt',
        self::STATUS_REJECTED => 'Không duyệt',
        self::STATUS_EXPIRED => 'Hết hạn duyệt',
    ];

    public const STATUS_CLASSES = [
        self::STATUS_DRAFT => 'text-bg-secondary',
        self::STATUS_PENDING => 'text-bg-warning',
        self::STATUS_APPROVED => 'text-bg-success',
        self::STATUS_REJECTED => 'text-bg-danger',
        self::STATUS_EXPIRED => 'text-bg-dark',
    ];

    protected $fillable = [
        'serve_date',
        'shift',
        'dishes',
        'note',
        'status',
        'reject_reason',
        'is_late_submit',
        'is_late_approve',
        'submitted_by',
        'submitted_at',
        'first_submitted_at',
        'approval_deadline',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'serve_date' => 'date',
        'is_late_submit' => 'boolean',
        'is_late_approve' => 'boolean',
        'submitted_at' => 'datetime',
        'first_submitted_at' => 'datetime',
        'approval_deadline' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** Đã từng gửi duyệt thành công ít nhất một lần. */
    public function wasEverSubmitted(): bool
    {
        return $this->first_submitted_at !== null || $this->submitted_at !== null;
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function changeRequests(): HasMany
    {
        return $this->hasMany(MenuChangeRequest::class);
    }

    public function publications(): HasMany
    {
        return $this->hasMany(MenuPublication::class, 'source_menu_id');
    }
}
