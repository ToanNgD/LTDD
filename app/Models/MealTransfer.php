<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MealTransfer extends Model
{
    public const TYPE_DIRECT = 'direct';

    public const TYPE_PUBLIC = 'public';

    public const STATUS_WAITING = 'waiting';

    public const STATUS_PENDING_ACCEPT = 'pending_accept';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'meal_registration_id',
        'received_registration_id',
        'from_user_id',
        'to_user_id',
        'type',
        'status',
        'expires_at',
        'responded_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'responded_at' => 'datetime',
    ];

    public function mealRegistration(): BelongsTo
    {
        return $this->belongsTo(MealRegistration::class);
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function receivedRegistration(): BelongsTo
    {
        return $this->belongsTo(MealRegistration::class, 'received_registration_id');
    }

    public function waitlist(): HasOne
    {
        return $this->hasOne(Waitlist::class, 'matched_transfer_id');
    }
}
