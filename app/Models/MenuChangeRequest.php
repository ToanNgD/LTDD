<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuChangeRequest extends Model
{
    protected $fillable = [
        'menu_id',
        'requested_by',
        'reviewed_by',
        'proposed_dishes',
        'proposed_note',
        'reason',
        'review_note',
        'status',
        'expires_at',
        'reviewed_at',
        'original_dishes',
        'submit_deadline_at',
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Chờ duyệt',
        self::STATUS_APPROVED => 'Đã duyệt',
        self::STATUS_REJECTED => 'Không duyệt',
        self::STATUS_EXPIRED => 'Hết hạn duyệt',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'submit_deadline_at' => 'datetime',
        ];
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
