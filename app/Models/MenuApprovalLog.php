<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MenuApprovalLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'menu_id',
        'menu_date',
        'action',
        'action_by',
        'comments',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'menu_date' => 'date',
            'created_at' => 'datetime',
        ];
    }
}
