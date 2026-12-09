<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealAttendance extends Model
{
    protected $table = 'meal_attendance';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'meal_date',
        'meal_type',
        'is_active',
        'status',
        'registration_time',
        'cancel_time',
        'check_in_time',
    ];

    protected function casts(): array
    {
        return [
            'meal_date' => 'date',
            'is_active' => 'boolean',
            'registration_time' => 'datetime',
            'cancel_time' => 'datetime',
            'check_in_time' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
