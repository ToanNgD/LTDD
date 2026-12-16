<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealCheckin extends Model
{
    public const METHOD_QR = 'qr';

    public const METHOD_MANUAL = 'manual';

    protected $fillable = [
        'meal_registration_id',
        'method',
        'reason',
        'is_override',
        'checked_by',
        'checked_at',
    ];

    protected $casts = [
        'is_override' => 'boolean',
        'checked_at' => 'datetime',
    ];

    public function mealRegistration(): BelongsTo
    {
        return $this->belongsTo(MealRegistration::class);
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
