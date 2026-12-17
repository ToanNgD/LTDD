<?php

namespace App\Services;

use App\Models\RolePermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PermissionService
{
    public const MODULES = [
        'users', 'meals', 'menu', 'reports', 'notices',
    ];

    public const ROLES = ['employee', 'kitchen_staff', 'admin_limited', 'admin'];

    public function matrix()
    {
        return RolePermission::query()->orderBy('role')->orderBy('module')->get()
            ->keyBy(fn (RolePermission $permission) => $permission->role.'.'.$permission->module);
    }

    public const FULL_ACCESS_ROLE = 'admin';

    public function save(array $permissions): void
    {
        DB::transaction(function () use ($permissions) {
            foreach ($permissions as $permission) {
                // Admin + Nhân viên luôn toàn quyền, không lưu theo ô tick.
                if ($permission['role'] === self::FULL_ACCESS_ROLE) {
                    continue;
                }
                $record = RolePermission::firstOrNew([
                    'role' => $permission['role'],
                    'module' => $permission['module'],
                ]);
                $record->fill([
                    'can_view' => $permission['can_view'],
                    'can_create' => $permission['can_create'],
                    'can_edit' => $permission['can_edit'],
                    'can_delete' => $permission['can_delete'],
                    'can_export' => $permission['can_export'],
                ]);
                if (Schema::hasColumn('role_permissions', 'updated_at')) {
                    $record->updated_at = now();
                }
                if (! $record->exists && Schema::hasColumn('role_permissions', 'created_at')) {
                    $record->created_at = now();
                }
                $record->save();
            }
        });
    }

    public function allows(string $role, string $module, string $action): bool
    {
        if ($role === 'admin') {
            return true;
        }

        return (bool) RolePermission::where('role', $role)
            ->where('module', $module)
            ->value('can_'.$action);
    }
}
