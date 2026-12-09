<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuestBooking extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'booking_date',
        'quantity',
        'total_cost',
    ];

    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'quantity' => 'integer',
            'total_cost' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
