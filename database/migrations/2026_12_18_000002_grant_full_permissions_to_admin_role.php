<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vai trò Admin + Nhân viên (admin) luôn toàn quyền: mọi tài khoản admin, kể cả tài khoản mới tạo,
 * có quyền như tài khoản quản trị ban đầu. Đồng bộ dữ liệu phân quyền để màn Phân quyền hiển thị đã tick đủ.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('role_permissions')) {
            return;
        }

        $hasTimestamps = Schema::hasColumn('role_permissions', 'created_at');
        foreach (['users', 'meals', 'menu', 'reports', 'notices'] as $module) {
            $flags = ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true, 'can_export' => true];
            if ($hasTimestamps) {
                $flags['updated_at'] = now();
            }
            $exists = DB::table('role_permissions')->where('role', 'admin')->where('module', $module)->exists();
            if ($exists) {
                DB::table('role_permissions')->where('role', 'admin')->where('module', $module)->update($flags);

                continue;
            }
            DB::table('role_permissions')->insert(['role' => 'admin', 'module' => $module] + $flags + ($hasTimestamps ? ['created_at' => now()] : []));
        }
    }

    public function down(): void
    {
        // Không thu hồi quyền khi rollback.
    }
};
