<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Schema;

class MealRegistration extends Model
{
    public const STATUS_REGISTERED = 'registered';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_TRANSFERRED = 'transferred';

    public const STATUS_CHECKED_IN = 'checked_in';

    public const STATUS_NO_SHOW = 'no_show';

    public const SOURCE_SELF = 'self';

    public const SOURCE_TRANSFER = 'transfer';

    public const STATUS_LABELS = [
        self::STATUS_REGISTERED => 'Đã đăng ký',
        self::STATUS_CANCELLED => 'Đã hủy',
        self::STATUS_TRANSFERRED => 'Đã nhượng',
        self::STATUS_CHECKED_IN => 'Đã check-in',
        self::STATUS_NO_SHOW => 'No-show',
    ];

    private static ?bool $qrHistoryEnabled = null;

    /**
     * Ghi lịch sử mã QR mỗi khi mã được cấp hoặc vô hiệu, để máy Bếp báo đúng lý do khi quét
     * mã cũ (CI03) và truy vết cấp lại mã (CI01, HT03).
     */
    protected static function booted(): void
    {
        static::created(function (MealRegistration $meal): void {
            if ($meal->qr_token && self::qrHistoryEnabled()) {
                MealQrToken::query()->create([
                    'meal_registration_id' => $meal->id,
                    'token' => $meal->qr_token,
                    'issue_reason' => $meal->source === self::SOURCE_TRANSFER ? 'transfer' : 'register',
                    'issued_at' => now(),
                ]);
            }
        });

        static::updated(function (MealRegistration $meal): void {
            if (! $meal->wasChanged('qr_token') || ! self::qrHistoryEnabled()) {
                return;
            }
            $oldToken = $meal->getOriginal('qr_token');
            if ($oldToken) {
                $reason = match ($meal->status) {
                    self::STATUS_CHECKED_IN => 'used',
                    self::STATUS_TRANSFERRED => 'transferred',
                    self::STATUS_CANCELLED => 'cancelled',
                    self::STATUS_NO_SHOW => 'no_show',
                    self::STATUS_REGISTERED => 'replaced',
                    default => 'invalidated',
                };
                MealQrToken::query()->where('token', $oldToken)->whereNull('invalidated_at')
                    ->update(['invalidated_at' => now(), 'invalidation_reason' => $reason]);
            }
            if ($meal->qr_token) {
                MealQrToken::query()->create([
                    'meal_registration_id' => $meal->id,
                    'token' => $meal->qr_token,
                    'issue_reason' => $oldToken ? 'reissue' : 'register',
                    'issued_at' => now(),
                ]);
            }
        });
    }

    private static function qrHistoryEnabled(): bool
    {
        return self::$qrHistoryEnabled ??= Schema::hasTable('meal_qr_tokens');
    }

    protected $fillable = [
        'user_id',
        'serve_date',
        'shift',
        'status',
        'source',
        'qr_token',
        'qr_expires_at',
        'is_subsidized',
        'cancelled_at',
    ];

    protected $casts = [
        'serve_date' => 'date',
        'qr_expires_at' => 'datetime',
        'is_subsidized' => 'boolean',
        'cancelled_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function checkin(): HasOne
    {
        return $this->hasOne(MealCheckin::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(MealTransfer::class);
    }

    public function qrTokens(): HasMany
    {
        return $this->hasMany(MealQrToken::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(Feedback::class);
    }

    public function getMealDateAttribute(): mixed
    {
        return $this->serve_date;
    }

    public function getMealTypeAttribute(): string
    {
        return $this->shift;
    }

    public function getCheckInTimeAttribute(): mixed
    {
        return $this->checkin?->checked_at;
    }
}
