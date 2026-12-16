<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PasswordResetCode extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'email',
        'reset_code',
        'expires_at',
        'used',
        'failed_attempts',
        'requested_ip',
        'created_at',
    ];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used' => 'boolean',
            'failed_attempts' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
