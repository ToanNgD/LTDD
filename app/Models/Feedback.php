<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Feedback extends Model
{
    protected $table = 'feedbacks';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ESCALATED_ADMIN = 'escalated_admin';

    public const STATUS_RESOLVED = 'resolved';

    protected $fillable = [
        'meal_registration_id',
        'user_id',
        'category',
        'content',
        'image_path',
        'status',
        'reply_content',
        'replied_by',
        'replied_at',
        'escalated_at',
        'escalate_reason',
        'sla_deadline_at',
        'escalate_due_at',
        'overdue_at',
    ];

    protected $casts = [
        'replied_at' => 'datetime',
        'escalated_at' => 'datetime',
        'sla_deadline_at' => 'datetime',
        'escalate_due_at' => 'datetime',
        'overdue_at' => 'datetime',
    ];

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Chờ xử lý',
        self::STATUS_ESCALATED_ADMIN => 'Chờ Admin',
        self::STATUS_RESOLVED => 'Đã xử lý',
    ];

    public function isOverdue(): bool
    {
        return $this->overdue_at !== null;
    }

    public function mealRegistration(): BelongsTo
    {
        return $this->belongsTo(MealRegistration::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by');
    }
}
