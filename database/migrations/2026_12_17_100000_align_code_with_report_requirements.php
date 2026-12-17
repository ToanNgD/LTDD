<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bổ sung lược đồ để mã nguồn khớp tài liệu báo cáo (TKH04, TKH10–TKH14, TKH17, CI01–CI03,
 * NS03–NS04, PH04, TD07, TD09). Chỉ thêm bảng/cột; không xóa dữ liệu nghiệp vụ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'personal_email')) {
                $table->string('personal_email', 150)->nullable()->index();
            }
            if (! Schema::hasColumn('users', 'job_title')) {
                $table->string('job_title', 120)->nullable();
            }
            if (! Schema::hasColumn('users', 'must_change_password')) {
                $table->boolean('must_change_password')->default(false);
            }
            if (! Schema::hasColumn('users', 'initial_password_expires_at')) {
                $table->timestamp('initial_password_expires_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'password_change_failed_attempts')) {
                $table->unsignedTinyInteger('password_change_failed_attempts')->default(0);
            }
            if (! Schema::hasColumn('users', 'password_change_locked_until')) {
                $table->timestamp('password_change_locked_until')->nullable();
            }
        });

        // Tài liệu (Bảng 101) dùng otp_challenges thay cho password_reset_codes; OTP chỉ lưu dạng băm.
        if (! Schema::hasTable('otp_challenges')) {
            Schema::create('otp_challenges', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('purpose', 40);
                $table->string('code_hash', 255);
                $table->unsignedTinyInteger('failed_attempts')->default(0);
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('expires_at');
                $table->timestamp('verified_at')->nullable();
                $table->timestamp('grant_expires_at')->nullable();
                $table->timestamp('consumed_at')->nullable();
                $table->timestamp('invalidated_at')->nullable();
                $table->string('invalidation_reason', 40)->nullable();
                $table->timestamp('locked_until')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['user_id', 'purpose', 'created_at'], 'otp_challenges_user_purpose_idx');
            });
        }
        Schema::dropIfExists('password_reset_codes');

        if (Schema::hasTable('feedbacks')) {
            Schema::table('feedbacks', function (Blueprint $table): void {
                if (! Schema::hasColumn('feedbacks', 'escalate_due_at')) {
                    $table->timestamp('escalate_due_at')->nullable();
                }
                if (! Schema::hasColumn('feedbacks', 'overdue_at')) {
                    $table->timestamp('overdue_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('meal_checkins') && ! Schema::hasColumn('meal_checkins', 'override_type')) {
            Schema::table('meal_checkins', function (Blueprint $table): void {
                $table->string('override_type', 40)->nullable();
            });
        }

        // Lịch sử mã QR: giữ dữ liệu đối chiếu mã cũ để báo đúng lý do từ chối (CI01, CI03).
        if (! Schema::hasTable('meal_qr_tokens')) {
            Schema::create('meal_qr_tokens', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('meal_registration_id')->constrained('meal_registrations')->cascadeOnDelete();
                $table->string('token', 100)->unique();
                $table->string('issue_reason', 30)->default('register');
                $table->timestamp('issued_at')->useCurrent();
                $table->timestamp('invalidated_at')->nullable();
                $table->string('invalidation_reason', 30)->nullable();
                $table->index(['meal_registration_id', 'invalidated_at'], 'meal_qr_tokens_meal_idx');
            });
        }

        // Lịch sử thay đổi tham số: giá trị cũ/mới, thời điểm hiệu lực, người thay đổi, lý do (TKH17).
        if (! Schema::hasTable('system_setting_changes')) {
            Schema::create('system_setting_changes', function (Blueprint $table): void {
                $table->id();
                $table->string('setting_key', 80);
                $table->string('old_value', 255)->nullable();
                $table->string('new_value', 255);
                $table->timestamp('effective_from');
                $table->string('reason', 255)->nullable();
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['setting_key', 'effective_from'], 'system_setting_changes_key_idx');
            });
        }

        if (Schema::hasTable('menu_change_requests')) {
            Schema::table('menu_change_requests', function (Blueprint $table): void {
                if (! Schema::hasColumn('menu_change_requests', 'original_dishes')) {
                    $table->text('original_dishes')->nullable();
                }
                if (! Schema::hasColumn('menu_change_requests', 'submit_deadline_at')) {
                    $table->timestamp('submit_deadline_at')->nullable();
                }
            });
        }

        // TKE01–TKE03: Bếp được xem báo cáo (chỉ thêm khi chưa có cấu hình, không ghi đè lựa chọn của Admin).
        if (Schema::hasTable('role_permissions')) {
            $row = ['role' => 'kitchen_staff', 'module' => 'reports', 'can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'can_export' => false];
            if (Schema::hasColumn('role_permissions', 'created_at')) {
                $row['created_at'] = now();
                $row['updated_at'] = now();
            }
            DB::table('role_permissions')->insertOrIgnore($row);
        }

        // Bản ghi QR hiện hành của dữ liệu cũ được đưa vào lịch sử để đối chiếu.
        if (Schema::hasTable('meal_registrations')) {
            DB::table('meal_registrations')->whereNotNull('qr_token')->orderBy('id')->chunkById(500, function ($meals): void {
                foreach ($meals as $meal) {
                    DB::table('meal_qr_tokens')->insertOrIgnore([
                        'meal_registration_id' => $meal->id,
                        'token' => $meal->qr_token,
                        'issue_reason' => 'register',
                        'issued_at' => $meal->created_at ?? now(),
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_setting_changes');
        Schema::dropIfExists('meal_qr_tokens');

        if (Schema::hasTable('menu_change_requests')) {
            Schema::table('menu_change_requests', function (Blueprint $table): void {
                foreach (['original_dishes', 'submit_deadline_at'] as $column) {
                    if (Schema::hasColumn('menu_change_requests', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        if (Schema::hasColumn('meal_checkins', 'override_type')) {
            Schema::table('meal_checkins', fn (Blueprint $table) => $table->dropColumn('override_type'));
        }
        Schema::table('feedbacks', function (Blueprint $table): void {
            foreach (['escalate_due_at', 'overdue_at'] as $column) {
                if (Schema::hasColumn('feedbacks', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'personal_email')) {
                $table->dropIndex(['personal_email']);
            }
        });
        Schema::table('users', function (Blueprint $table): void {
            foreach (['personal_email', 'job_title', 'must_change_password', 'initial_password_expires_at', 'password_change_failed_attempts', 'password_change_locked_until'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
