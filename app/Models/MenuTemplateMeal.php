<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuTemplateMeal extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'template_id',
        'day_of_week',
        'shift',
        'meal_name',
        'image_url',
        'calories',
        'protein_g',
        'carbs_g',
        'fat_g',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(MenuTemplate::class, 'template_id');
    }
}
