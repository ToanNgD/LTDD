<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeProfile extends Model
{
    protected $table = 'students';

    protected $fillable = [
        'user_id',
        'full_name',
        'student_id_no',
        'registration_no',
        'department',
        'hall_name',
        'phone',
        'present_address',
        'permanent_address',
        'dob',
        'photo_path',
        'id_card_path',
        'wallet_balance',
        'employee_type',
        'subsidy_rate',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
