<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OtpChallenge extends Model
{
    public const PURPOSE_PASSWORD_RESET = 'password_reset';

    public const PURPOSE_CHANGE_PASSWORD = 'change_password';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'purpose',
        'code_hash',
        'failed_attempts',
        'sent_at',
        'expires_at',
        'verified_at',
        'grant_expires_at',
        'consumed_at',
        'invalidated_at',
        'invalidation_reason',
        'locked_until',
        'created_at',
    ];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'failed_attempts' => 'integer',
            'sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'grant_expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'invalidated_at' => 'datetime',
            'locked_until' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->sent_at !== null && $this->verified_at === null && $this->consumed_at === null && $this->invalidated_at === null;
    }
}
