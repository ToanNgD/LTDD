<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealComplaint extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'meal_date',
        'complaint_type',
        'content',
        'description',
        'evidence_images',
        'status',
        'admin_note',
        'response_note',
        'created_date',
        'resolved_date',
    ];

    protected function casts(): array
    {
        return [
            'meal_date' => 'date',
            'evidence_images' => 'array',
            'created_date' => 'datetime',
            'resolved_date' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
