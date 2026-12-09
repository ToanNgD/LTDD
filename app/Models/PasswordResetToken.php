<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PasswordResetToken extends Model
{
    protected $table = 'qlba_password_reset_codes';

    public $timestamps = false;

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
