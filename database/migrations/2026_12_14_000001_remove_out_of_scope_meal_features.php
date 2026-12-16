<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('guest_bookings');

        if (Schema::hasTable('meal_attendance')) {
            DB::table('meal_attendance')->where('meal_type', 'dinner')->delete();
            DB::table('meal_attendance')->where('meal_type', 'both')->update(['meal_type' => 'lunch']);
        }

        if (Schema::hasTable('meal_registration_history')) {
            DB::table('meal_registration_history')->where('meal_type', 'dinner')->delete();
            DB::table('meal_registration_history')->where('meal_type', 'both')->update(['meal_type' => 'lunch']);
        }

        if (Schema::hasTable('menu_template_meals')) {
            DB::table('menu_template_meals')->where('shift', 'dinner')->delete();
        }

        if (Schema::hasTable('role_permissions')) {
            DB::table('role_permissions')->where('module', 'finance')->delete();
        }

        $columnsToDrop = [
            'users' => ['credit_balance'],
            'students' => ['wallet_balance', 'subsidy_rate'],
            'daily_menu' => [
                'dinner',
                'dinner_image_url',
                'dinner_calories',
                'dinner_protein_g',
                'dinner_carbs_g',
                'dinner_fat_g',
            ],
        ];

        foreach ($columnsToDrop as $tableName => $columns) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            $existingColumns = array_values(array_filter(
                $columns,
                fn (string $column) => Schema::hasColumn($tableName, $column)
            ));

            if ($existingColumns !== []) {
                Schema::table($tableName, function (Blueprint $table) use ($existingColumns) {
                    $table->dropColumn($existingColumns);
                });
            }
        }

        if (Schema::hasTable('meal_attendance') && ! Schema::hasColumn('meal_attendance', 'is_subsidized')) {
            Schema::table('meal_attendance', function (Blueprint $table) {
                $table->boolean('is_subsidized')->default(false);
            });
        }
    }

    public function down(): void
    {
        // Removed data and financial fields cannot be restored by a rollback.
    }
};
