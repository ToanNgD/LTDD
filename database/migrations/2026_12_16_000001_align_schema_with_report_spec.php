<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('departments')) {
            Schema::create('departments', function (Blueprint $table) {
                $table->id();
                $table->string('code', 30)->unique();
                $table->string('name', 120);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'employee_code')) {
                    $table->string('employee_code', 30)->nullable()->unique()->after('id');
                }
                if (! Schema::hasColumn('users', 'full_name')) {
                    $table->string('full_name', 120)->nullable()->after('employee_code');
                }
                if (! Schema::hasColumn('users', 'role')) {
                    $table->string('role', 20)->default('employee')->after('password');
                }
                if (! Schema::hasColumn('users', 'status')) {
                    $table->string('status', 20)->default('active')->after('role');
                }
                if (! Schema::hasColumn('users', 'department_id')) {
                    $table->foreignId('department_id')->nullable()->after('status')->constrained('departments')->nullOnDelete();
                }
                if (! Schema::hasColumn('users', 'avatar_path')) {
                    $table->string('avatar_path')->nullable()->after('department_id');
                }
            });
        }

        if (! Schema::hasTable('menus')) {
            Schema::create('menus', function (Blueprint $table) {
                $table->id();
                $table->date('serve_date');
                $table->string('shift', 20)->default('lunch');
                $table->text('dishes');
                $table->text('note')->nullable();
                $table->decimal('estimated_cost', 12, 2)->nullable();
                $table->string('status', 20)->default('draft'); // draft, pending, approved, rejected
                $table->text('reject_reason')->nullable();
                $table->text('edit_reason')->nullable();
                $table->boolean('is_late_submit')->default(false);
                $table->boolean('is_late_approve')->default(false);
                $table->boolean('is_auto_repeated')->default(false);
                $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();

                $table->unique(['serve_date', 'shift']);
            });
        }

        if (! Schema::hasTable('meal_registrations')) {
            Schema::create('meal_registrations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('serve_date');
                $table->string('shift', 20)->default('lunch');
                $table->string('status', 20)->default('registered'); // registered, cancelled, transferred, checked_in, no_show
                $table->string('source', 20)->default('self'); // self, transfer
                $table->string('qr_token', 100)->nullable()->unique();
                $table->timestamp('qr_expires_at')->nullable();
                $table->boolean('is_subsidized')->default(false);
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'serve_date', 'shift', 'status'], 'meal_reg_user_date_status_idx');
                $table->index(['serve_date', 'shift', 'status'], 'meal_reg_date_status_idx');
            });
        }

        if (! Schema::hasTable('meal_checkins')) {
            Schema::create('meal_checkins', function (Blueprint $table) {
                $table->id();
                $table->foreignId('meal_registration_id')->unique()->constrained('meal_registrations')->cascadeOnDelete();
                $table->string('method', 20); // qr, manual
                $table->text('reason')->nullable();
                $table->boolean('is_override')->default(false);
                $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('checked_at');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('meal_transfers')) {
            Schema::create('meal_transfers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('meal_registration_id')->constrained('meal_registrations')->cascadeOnDelete();
                $table->foreignId('from_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('type', 20); // direct, public
                $table->string('status', 20)->default('waiting'); // waiting, pending_accept, completed, cancelled, rejected, expired
                $table->timestamp('expires_at');
                $table->timestamp('responded_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'type', 'expires_at'], 'meal_transfers_status_idx');
            });
        }

        if (! Schema::hasTable('waitlists')) {
            Schema::create('waitlists', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('serve_date');
                $table->string('shift', 20)->default('lunch');
                $table->string('status', 20)->default('waiting'); // waiting, matched, cancelled, expired
                $table->unsignedBigInteger('matched_transfer_id')->nullable();
                $table->timestamps();

                $table->index(['serve_date', 'shift', 'status', 'created_at'], 'waitlists_fifo_idx');
            });
        }

        if (! Schema::hasTable('feedbacks')) {
            Schema::create('feedbacks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('meal_registration_id')->unique()->constrained('meal_registrations')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->text('content');
                $table->string('image_path')->nullable();
                $table->string('status', 25)->default('pending'); // pending, escalated_admin, resolved
                $table->text('reply_content')->nullable();
                $table->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('replied_at')->nullable();
                $table->timestamp('escalated_at')->nullable();
                $table->text('escalate_reason')->nullable();
                $table->timestamp('sla_deadline_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'created_at'], 'feedbacks_status_idx');
            });
        }

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('type', 60);
                $table->string('ref_id', 100)->nullable();
                $table->string('title', 180);
                $table->text('message');
                $table->boolean('is_read')->default(false);
                $table->timestamp('read_at')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['user_id', 'is_read', 'created_at'], 'notifications_user_read_idx');
                $table->index(['user_id', 'type', 'ref_id'], 'notifications_dedup_idx');
            });
        }

        if (! Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table) {
                $table->id();
                $table->string('entity_type', 60);
                $table->unsignedBigInteger('entity_id')->nullable();
                $table->string('action', 60);
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('note')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['entity_type', 'entity_id'], 'audit_logs_entity_idx');
                $table->index(['actor_id', 'created_at'], 'audit_logs_actor_idx');
            });
        }

        if (! Schema::hasTable('service_calendar')) {
            Schema::create('service_calendar', function (Blueprint $table) {
                $table->id();
                $table->date('date')->unique();
                $table->boolean('is_open')->default(true);
                $table->string('note')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('system_settings')) {
            Schema::create('system_settings', function (Blueprint $table) {
                $table->id();
                $table->string('setting_key', 80)->unique();
                $table->string('setting_value', 255);
                $table->string('description')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('service_calendar');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('feedbacks');
        Schema::dropIfExists('waitlists');
        Schema::dropIfExists('meal_transfers');
        Schema::dropIfExists('meal_checkins');
        Schema::dropIfExists('meal_registrations');
        Schema::dropIfExists('menus');
    }
};
