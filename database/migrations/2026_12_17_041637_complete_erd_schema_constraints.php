<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('menus')) {
            Schema::table('menus', function (Blueprint $table): void {
                if (! Schema::hasColumn('menus', 'first_submitted_at')) {
                    $table->timestamp('first_submitted_at')->nullable();
                }
                if (! Schema::hasColumn('menus', 'approval_deadline')) {
                    $table->timestamp('approval_deadline')->nullable();
                }
            });
        }

        if (Schema::hasTable('meal_transfers') && ! Schema::hasColumn('meal_transfers', 'received_registration_id')) {
            Schema::table('meal_transfers', function (Blueprint $table): void {
                $table->foreignId('received_registration_id')->nullable()->unique()
                    ->constrained('meal_registrations')->nullOnDelete();
            });
        }

        if (Schema::hasTable('waitlists') && ! Schema::hasColumn('waitlists', 'matched_transfer_id')) {
            Schema::table('waitlists', function (Blueprint $table): void {
                $table->foreignId('matched_transfer_id')->nullable()->unique('waitlists_matched_transfer_unique')
                    ->constrained('meal_transfers')->nullOnDelete();
            });
        } elseif (Schema::hasTable('waitlists')) {
            Schema::table('waitlists', function (Blueprint $table): void {
                $table->foreign('matched_transfer_id')->references('id')->on('meal_transfers')->nullOnDelete();
                $table->unique('matched_transfer_id', 'waitlists_matched_transfer_unique');
            });
        }

        if (Schema::hasTable('service_calendar')) {
            Schema::table('service_calendar', function (Blueprint $table): void {
                if (! Schema::hasColumn('service_calendar', 'planned_meal_count')) {
                    $table->unsignedInteger('planned_meal_count')->nullable();
                }
                if (! Schema::hasColumn('service_calendar', 'meal_count_closed_at')) {
                    $table->timestamp('meal_count_closed_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                if (! Schema::hasColumn('audit_logs', 'before_data')) {
                    $table->json('before_data')->nullable();
                }
                if (! Schema::hasColumn('audit_logs', 'after_data')) {
                    $table->json('after_data')->nullable();
                }
            });
        }

        if (Schema::hasTable('feedbacks') && ! Schema::hasColumn('feedbacks', 'category')) {
            Schema::table('feedbacks', function (Blueprint $table): void {
                $table->string('category', 100)->nullable();
            });
        }

        if (! Schema::hasTable('otp_challenges')) {
            Schema::create('otp_challenges', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('purpose', 40);
                $table->string('code_hash', 255);
                $table->unsignedTinyInteger('failed_attempts')->default(0);
                $table->timestamp('expires_at');
                $table->timestamp('verified_at')->nullable();
                $table->timestamp('consumed_at')->nullable();
                $table->timestamp('invalidated_at')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['user_id', 'purpose', 'created_at'], 'otp_challenges_user_purpose_idx');
            });
        }

        if (! Schema::hasTable('menu_change_requests')) {
            Schema::create('menu_change_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('menu_id')->constrained('menus')->cascadeOnDelete();
                $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('proposed_dishes');
                $table->text('proposed_note')->nullable();
                $table->text('reason');
                $table->text('review_note')->nullable();
                $table->string('status', 20)->default('pending');
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'created_at'], 'menu_change_requests_status_idx');
            });
        }

        if (! Schema::hasTable('menu_publications')) {
            Schema::create('menu_publications', function (Blueprint $table): void {
                $table->id();
                $table->date('serve_date');
                $table->string('shift', 20)->default('lunch');
                $table->foreignId('source_menu_id')->nullable()->constrained('menus')->nullOnDelete();
                $table->string('source_type', 20);
                $table->text('dishes_snapshot')->nullable();
                $table->timestamp('published_at')->useCurrent();
                $table->unique(['serve_date', 'shift'], 'menu_publications_date_shift_unique');
            });
        }

        if (Schema::hasTable('students') && Schema::hasTable('users')) {
            $profiles = DB::table('students')
                ->select('students.user_id', 'students.student_id_no', 'students.full_name', 'students.department')
                ->leftJoin('users', 'users.id', '=', 'students.user_id')
                ->whereNull('users.employee_code')
                ->whereNotNull('students.student_id_no')
                ->where('students.student_id_no', '<>', '')
                ->groupBy('students.user_id', 'students.student_id_no', 'students.full_name', 'students.department')
                ->havingRaw('(SELECT COUNT(*) FROM students AS duplicate_profiles WHERE duplicate_profiles.student_id_no = students.student_id_no) = 1')
                ->get();

            foreach ($profiles as $profile) {
                $departmentId = null;
                $departmentName = trim((string) $profile->department);
                if ($departmentName !== '' && Schema::hasTable('departments')) {
                    $departmentCode = Str::upper(Str::limit(Str::slug($departmentName, '-'), 24, ''));
                    if ($departmentCode === '') {
                        $departmentCode = 'DEPT-'.Str::upper(substr(sha1($departmentName), 0, 8));
                    }
                    $department = DB::table('departments')->where('name', $departmentName)->first();
                    if (! $department) {
                        $codeOwner = DB::table('departments')->where('code', $departmentCode)->first();
                        if ($codeOwner && $codeOwner->name !== $departmentName) {
                            $departmentCode = Str::limit($departmentCode, 20, '').'-'.Str::upper(substr(sha1($departmentName), 0, 6));
                        }
                        $departmentId = DB::table('departments')->insertGetId([
                            'code' => $departmentCode,
                            'name' => $departmentName,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    } else {
                        $departmentId = $department->id;
                    }
                }

                DB::table('users')->where('id', $profile->user_id)->update([
                    'employee_code' => $profile->student_id_no,
                    'full_name' => $profile->full_name,
                    'department_id' => $departmentId,
                ]);
            }

            DB::table('users')->where('is_blocked', true)->update(['status' => 'locked']);
            DB::table('users')->where('is_blocked', false)->where('is_approved', false)->update(['status' => 'pending']);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('menu_publications');
        Schema::dropIfExists('menu_change_requests');
        Schema::dropIfExists('otp_challenges');

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                if (Schema::hasColumn('audit_logs', 'before_data')) {
                    $table->dropColumn('before_data');
                }
                if (Schema::hasColumn('audit_logs', 'after_data')) {
                    $table->dropColumn('after_data');
                }
            });
        }

        if (Schema::hasTable('feedbacks') && Schema::hasColumn('feedbacks', 'category')) {
            Schema::table('feedbacks', function (Blueprint $table): void {
                $table->dropColumn('category');
            });
        }

        if (Schema::hasTable('service_calendar')) {
            Schema::table('service_calendar', function (Blueprint $table): void {
                if (Schema::hasColumn('service_calendar', 'planned_meal_count')) {
                    $table->dropColumn('planned_meal_count');
                }
                if (Schema::hasColumn('service_calendar', 'meal_count_closed_at')) {
                    $table->dropColumn('meal_count_closed_at');
                }
            });
        }

        if (Schema::hasTable('waitlists') && Schema::hasColumn('waitlists', 'matched_transfer_id')) {
            Schema::table('waitlists', function (Blueprint $table): void {
                $table->dropForeign(['matched_transfer_id']);
                $table->dropUnique('waitlists_matched_transfer_unique');
            });
        }

        if (Schema::hasTable('meal_transfers') && Schema::hasColumn('meal_transfers', 'received_registration_id')) {
            Schema::table('meal_transfers', function (Blueprint $table): void {
                $table->dropForeign(['received_registration_id']);
                $table->dropUnique(['received_registration_id']);
            });
        }

        if (Schema::hasTable('menus')) {
            Schema::table('menus', function (Blueprint $table): void {
                foreach (['first_submitted_at', 'approval_deadline'] as $column) {
                    if (Schema::hasColumn('menus', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
