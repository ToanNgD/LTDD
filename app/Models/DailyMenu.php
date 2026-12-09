<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyMenu extends Model
{
    protected $table = 'daily_menu';

    protected $primaryKey = 'menu_date';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'menu_date',
        'breakfast',
        'breakfast_image_url',
        'breakfast_calories',
        'breakfast_protein_g',
        'breakfast_carbs_g',
        'breakfast_fat_g',
        'lunch',
        'lunch_image_url',
        'lunch_calories',
        'lunch_protein_g',
        'lunch_carbs_g',
        'lunch_fat_g',
        'dinner',
        'dinner_image_url',
        'dinner_calories',
        'dinner_protein_g',
        'dinner_carbs_g',
        'dinner_fat_g',
        'kitchen_notes',
        'approval_status',
        'submitted_by',
        'submitted_at',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'is_expired',
        'approval_deadline',
        'admin_note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'menu_date' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'approval_deadline' => 'datetime',
            'is_expired' => 'boolean',
            'breakfast_calories' => 'integer',
            'lunch_calories' => 'integer',
            'dinner_calories' => 'integer',
        ];
    }
}
