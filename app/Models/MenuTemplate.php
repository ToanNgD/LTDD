<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuTemplate extends Model
{
    protected $fillable = [
        'template_name',
        'description',
        'created_by',
    ];

    public function meals(): HasMany
    {
        return $this->hasMany(MenuTemplateMeal::class, 'template_id');
    }
}
