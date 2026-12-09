<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('students')) {
            Schema::create('students', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('full_name', 150)->default('');
                $table->string('student_id_no', 50)->default('')->index();
                $table->string('registration_no', 50)->default('');
                $table->string('department', 150)->default('');
                $table->string('hall_name', 150)->default('');
                $table->string('phone', 30)->default('');
                $table->text('present_address')->nullable();
                $table->text('permanent_address')->nullable();
                $table->date('dob')->nullable();
                $table->string('photo_path')->nullable();
                $table->string('id_card_path')->nullable();
                $table->decimal('wallet_balance', 15, 2)->default(0);
                $table->string('employee_type', 50)->default('production');
                $table->decimal('subsidy_rate', 5, 2)->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('daily_menu')) {
            Schema::create('daily_menu', function (Blueprint $table) {
                $table->date('menu_date')->primary();
                $table->text('breakfast')->nullable();
                $table->text('lunch')->nullable();
                $table->text('dinner')->nullable();
                $table->text('kitchen_notes')->nullable();
                $table->string('approval_status', 30)->default('draft');
                $table->unsignedBigInteger('submitted_by')->nullable();
                $table->dateTime('submitted_at')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->dateTime('approved_at')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->boolean('is_expired')->default(false);
                $table->dateTime('approval_deadline')->nullable();
                $table->text('admin_note')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('meal_attendance')) {
            Schema::create('meal_attendance', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('meal_date');
                $table->string('meal_type', 20)->default('lunch');
                $table->boolean('is_active')->default(false);
                $table->string('status', 30)->default('registered');
                $table->dateTime('registration_time')->nullable();
                $table->dateTime('cancel_time')->nullable();
                $table->dateTime('check_in_time')->nullable();
                $table->index(['user_id', 'meal_date']);
                $table->index(['meal_date', 'status']);
            });
        }

        if (! Schema::hasTable('meal_registration_history')) {
            Schema::create('meal_registration_history', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->date('meal_date');
                $table->string('action', 50);
                $table->string('previous_status', 50)->nullable();
                $table->string('new_status', 50)->nullable();
                $table->text('reason')->nullable();
                $table->string('meal_type', 20)->nullable();
                $table->timestamps();
                $table->index(['user_id', 'meal_date']);
            });
        }

        if (! Schema::hasTable('role_permissions')) {
            Schema::create('role_permissions', function (Blueprint $table) {
                $table->id();
                $table->string('role', 50);
                $table->string('module', 100);
                $table->boolean('can_view')->default(false);
                $table->boolean('can_create')->default(false);
                $table->boolean('can_edit')->default(false);
                $table->boolean('can_delete')->default(false);
                $table->boolean('can_export')->default(false);
                $table->timestamps();
                $table->unique(['role', 'module']);
            });
        }

        if (! Schema::hasTable('meal_complaints')) {
            Schema::create('meal_complaints', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('meal_date')->nullable();
                $table->string('complaint_type', 100)->nullable();
                $table->text('content')->nullable();
                $table->text('description')->nullable();
                $table->text('evidence_images')->nullable();
                $table->string('status', 50)->default('new');
                $table->text('admin_note')->nullable();
                $table->text('response_note')->nullable();
                $table->dateTime('created_date')->nullable();
                $table->dateTime('resolved_date')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notices')) {
            Schema::create('notices', function (Blueprint $table) {
                $table->id();
                $table->string('title')->nullable();
                $table->text('content')->nullable();
                $table->string('target_role', 50)->default('all');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->dateTime('expires_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // This compatibility migration may have skipped pre-existing legacy tables.
    }
};
