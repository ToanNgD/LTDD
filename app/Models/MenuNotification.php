<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MenuNotification extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'recipient_role',
        'recipient_id',
        'menu_id',
        'menu_date',
        'notif_type',
        'title',
        'message',
        'is_read',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'menu_date' => 'date',
            'is_read' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}
