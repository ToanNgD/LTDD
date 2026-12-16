<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Waitlist extends Model
{
    public const STATUS_WAITING = 'waiting';

    public const STATUS_MATCHED = 'matched';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'user_id',
        'serve_date',
        'shift',
        'status',
        'matched_transfer_id',
    ];

    protected $casts = [
        'serve_date' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function matchedTransfer(): BelongsTo
    {
        return $this->belongsTo(MealTransfer::class, 'matched_transfer_id');
    }
}
