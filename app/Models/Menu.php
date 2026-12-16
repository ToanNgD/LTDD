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

    protected $fillable = [
        'serve_date',
        'shift',
        'dishes',
        'note',
        'estimated_cost',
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
        'estimated_cost' => 'decimal:2',
        'is_late_submit' => 'boolean',
        'is_late_approve' => 'boolean',
        'submitted_at' => 'datetime',
        'first_submitted_at' => 'datetime',
        'approval_deadline' => 'datetime',
        'approved_at' => 'datetime',
    ];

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
