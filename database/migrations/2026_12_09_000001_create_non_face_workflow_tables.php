<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('guest_bookings')) {
            Schema::create('guest_bookings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->date('booking_date');
                $table->unsignedInteger('quantity');
                $table->decimal('total_cost', 12, 2)->default(0);
                $table->index(['user_id', 'booking_date']);
            });
        }

        if (! Schema::hasTable('menu_templates')) {
            Schema::create('menu_templates', function (Blueprint $table) {
                $table->id();
                $table->string('template_name', 100);
                $table->text('description')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('menu_template_meals')) {
            Schema::create('menu_template_meals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('template_id');
                $table->unsignedTinyInteger('day_of_week')->default(0);
                $table->string('shift', 20)->default('lunch');
                $table->string('meal_name', 255);
                $table->string('image_url')->nullable();
                $table->unsignedInteger('calories')->default(0);
                $table->decimal('protein_g', 6, 2)->default(0);
                $table->decimal('carbs_g', 6, 2)->default(0);
                $table->decimal('fat_g', 6, 2)->default(0);
                $table->index('template_id');
            });
        }

        if (! Schema::hasTable('menu_notifications')) {
            Schema::create('menu_notifications', function (Blueprint $table) {
                $table->id();
                $table->string('recipient_role', 50);
                $table->unsignedBigInteger('recipient_id')->nullable();
                $table->unsignedBigInteger('menu_id')->nullable();
                $table->date('menu_date')->nullable();
                $table->string('notif_type', 60);
                $table->string('title', 200);
                $table->text('message');
                $table->boolean('is_read')->default(false);
                $table->timestamp('created_at')->useCurrent();
                $table->index(['recipient_role', 'recipient_id', 'is_read']);
                $table->index('menu_id');
            });
        }

        if (! Schema::hasTable('menu_approval_logs')) {
            Schema::create('menu_approval_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('menu_id')->nullable();
                $table->date('menu_date')->nullable();
                $table->string('action', 60);
                $table->unsignedBigInteger('action_by')->nullable();
                $table->text('comments')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index('menu_id');
            });
        }

        if (! Schema::hasTable('qlba_password_reset_codes')) {
            Schema::create('qlba_password_reset_codes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('email', 255);
                $table->string('reset_code', 255);
                $table->dateTime('expires_at');
                $table->boolean('used')->default(false);
                $table->unsignedTinyInteger('failed_attempts')->default(0);
                $table->string('requested_ip', 45)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['user_id', 'used']);
                $table->index(['email', 'used']);
            });
        }

        $menuColumns = [
            'breakfast' => fn (Blueprint $table) => $table->text('breakfast')->nullable(),
            'breakfast_image_url' => fn (Blueprint $table) => $table->string('breakfast_image_url')->nullable(),
            'breakfast_calories' => fn (Blueprint $table) => $table->unsignedInteger('breakfast_calories')->default(0),
            'breakfast_protein_g' => fn (Blueprint $table) => $table->decimal('breakfast_protein_g', 6, 2)->default(0),
            'breakfast_carbs_g' => fn (Blueprint $table) => $table->decimal('breakfast_carbs_g', 6, 2)->default(0),
            'breakfast_fat_g' => fn (Blueprint $table) => $table->decimal('breakfast_fat_g', 6, 2)->default(0),
            'lunch_image_url' => fn (Blueprint $table) => $table->string('lunch_image_url')->nullable(),
            'lunch_calories' => fn (Blueprint $table) => $table->unsignedInteger('lunch_calories')->default(0),
            'lunch_protein_g' => fn (Blueprint $table) => $table->decimal('lunch_protein_g', 6, 2)->default(0),
            'lunch_carbs_g' => fn (Blueprint $table) => $table->decimal('lunch_carbs_g', 6, 2)->default(0),
            'lunch_fat_g' => fn (Blueprint $table) => $table->decimal('lunch_fat_g', 6, 2)->default(0),
            'dinner_image_url' => fn (Blueprint $table) => $table->string('dinner_image_url')->nullable(),
            'dinner_calories' => fn (Blueprint $table) => $table->unsignedInteger('dinner_calories')->default(0),
            'dinner_protein_g' => fn (Blueprint $table) => $table->decimal('dinner_protein_g', 6, 2)->default(0),
            'dinner_carbs_g' => fn (Blueprint $table) => $table->decimal('dinner_carbs_g', 6, 2)->default(0),
            'dinner_fat_g' => fn (Blueprint $table) => $table->decimal('dinner_fat_g', 6, 2)->default(0),
        ];

        foreach ($menuColumns as $column => $definition) {
            if (! Schema::hasColumn('daily_menu', $column)) {
                Schema::table('daily_menu', $definition);
            }
        }

        if (! Schema::hasColumn('meal_complaints', 'evidence_images')) {
            Schema::table('meal_complaints', function (Blueprint $table) {
                $table->text('evidence_images')->nullable();
            });
        }
        if (! Schema::hasColumn('meal_complaints', 'response_seen')) {
            Schema::table('meal_complaints', function (Blueprint $table) {
                $table->boolean('response_seen')->default(true);
            });
        }
        $defaultPermissions = [
            'employee' => [
                'meals' => ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true],
                'menu' => ['can_view' => true],
                'notices' => ['can_view' => true],
            ],
            'kitchen_staff' => [
                'meals' => ['can_view' => true, 'can_edit' => true],
                'menu' => ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true],
                'notices' => ['can_view' => true],
            ],
            'admin' => array_fill_keys(
                self::permissionModules(),
                ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true, 'can_export' => true]
            ),
        ];
        $rows = [];
        foreach ($defaultPermissions as $role => $modules) {
            foreach ($modules as $module => $flags) {
                $rows[] = array_merge([
                    'role' => $role,
                    'module' => $module,
                    'can_view' => false,
                    'can_create' => false,
                    'can_edit' => false,
                    'can_delete' => false,
                    'can_export' => false,
                ], $flags);
                if (Schema::hasColumn('role_permissions', 'created_at')) {
                    $rows[array_key_last($rows)]['created_at'] = now();
                }
                if (Schema::hasColumn('role_permissions', 'updated_at')) {
                    $rows[array_key_last($rows)]['updated_at'] = now();
                }
            }
        }
        DB::table('role_permissions')->insertOrIgnore($rows);
    }

    private static function permissionModules(): array
    {
        return ['users', 'meals', 'menu', 'finance', 'reports', 'notices'];
    }

    public function down(): void
    {
        // Legacy data is retained on rollback.
    }
};
