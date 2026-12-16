<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceCalendar extends Model
{
    protected $table = 'service_calendar';

    protected $fillable = [
        'date',
        'is_open',
        'note',
        'planned_meal_count',
        'meal_count_closed_at',
    ];

    protected $casts = [
        'date' => 'date',
        'is_open' => 'boolean',
        'planned_meal_count' => 'integer',
        'meal_count_closed_at' => 'datetime',
    ];
}
