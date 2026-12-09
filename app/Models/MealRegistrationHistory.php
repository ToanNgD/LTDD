<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MealRegistrationHistory extends Model
{
    protected $table = 'meal_registration_history';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'meal_date',
        'action',
        'previous_status',
        'new_status',
        'reason',
        'meal_type',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'meal_date' => 'date',
            'created_at' => 'datetime',
        ];
    }
}
