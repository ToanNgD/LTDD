<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuPublication extends Model
{
    protected $fillable = [
        'serve_date',
        'shift',
        'source_menu_id',
        'source_type',
        'dishes_snapshot',
        'published_at',
    ];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'serve_date' => 'date',
            'published_at' => 'datetime',
        ];
    }

    public function sourceMenu(): BelongsTo
    {
        return $this->belongsTo(Menu::class, 'source_menu_id');
    }
}
