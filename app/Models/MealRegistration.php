<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MealRegistration extends Model
{
    public const STATUS_REGISTERED = 'registered';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_TRANSFERRED = 'transferred';

    public const STATUS_CHECKED_IN = 'checked_in';

    public const STATUS_NO_SHOW = 'no_show';

    public const SOURCE_SELF = 'self';

    public const SOURCE_TRANSFER = 'transfer';

    protected $fillable = [
        'user_id',
        'serve_date',
        'shift',
        'status',
        'source',
        'qr_token',
        'qr_expires_at',
        'is_subsidized',
        'cancelled_at',
    ];

    protected $casts = [
        'serve_date' => 'date',
        'qr_expires_at' => 'datetime',
        'is_subsidized' => 'boolean',
        'cancelled_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function checkin(): HasOne
    {
        return $this->hasOne(MealCheckin::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(MealTransfer::class);
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(Feedback::class);
    }

    public function getMealDateAttribute(): mixed
    {
        return $this->serve_date;
    }

    public function getMealTypeAttribute(): string
    {
        return $this->shift;
    }

    public function getCheckInTimeAttribute(): mixed
    {
        return $this->checkin?->checked_at;
    }
}
