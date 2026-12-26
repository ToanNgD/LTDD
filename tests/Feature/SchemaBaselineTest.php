<?php

namespace Tests\Feature;

use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaBaselineTest extends TestCase
{
    use RefreshDatabase;

    public function test_clean_schema_starts_with_default_role_permissions(): void
    {
        $permissions = app(PermissionService::class);

        $this->assertDatabaseCount('role_permissions', 12);
        $this->assertTrue($permissions->allows('admin', 'reports', 'export'));
        $this->assertTrue($permissions->allows('employee', 'meals', 'create'));
        $this->assertTrue($permissions->allows('kitchen_staff', 'reports', 'view'));
        $this->assertFalse($permissions->allows('kitchen_staff', 'reports', 'export'));
    }

    public function test_clean_schema_keeps_the_current_meal_flow_tables(): void
    {
        foreach (['meal_registrations', 'meal_checkins', 'meal_transfers', 'waitlists', 'audit_logs'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
        foreach (['meal_attendance', 'meal_registration_history', 'menu_templates'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertFalse(Schema::hasColumn('users', 'username'));
    }
}
