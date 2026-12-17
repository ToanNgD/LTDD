<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealQrToken extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'meal_registration_id',
        'token',
        'issue_reason',
        'issued_at',
        'invalidated_at',
        'invalidation_reason',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    public function mealRegistration(): BelongsTo
    {
        return $this->belongsTo(MealRegistration::class);
    }
}
