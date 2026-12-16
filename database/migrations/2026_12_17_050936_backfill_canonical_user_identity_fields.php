<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        if (Schema::hasTable('students')) {
            DB::table('students')->orderBy('id')->chunkById(100, function ($profiles): void {
                foreach ($profiles as $profile) {
                    $user = DB::table('users')->where('id', $profile->user_id)->first();
                    if (! $user) {
                        continue;
                    }
                    $updates = [];
                    if (! $user->avatar_path && filled($profile->photo_path ?? null)) {
                        $updates['avatar_path'] = $profile->photo_path;
                    }
                    if (! $user->phone && filled($profile->phone ?? null)) {
                        $updates['phone'] = $profile->phone;
                    }
                    if ($updates !== []) {
                        DB::table('users')->where('id', $profile->user_id)->update($updates);
                    }
                }
            });
        }

        if (Schema::hasColumn('users', 'name') && Schema::hasColumn('users', 'full_name')) {
            DB::table('users')->where(function ($query): void {
                $query->whereNull('full_name')->orWhere('full_name', '');
            })->whereNotNull('name')->update(['full_name' => DB::raw('name')]);
        }

        if (Schema::hasColumn('users', 'password_hash') && Schema::hasColumn('users', 'password')) {
            DB::table('users')->whereNull('password')->whereNotNull('password_hash')
                ->update(['password' => DB::raw('password_hash')]);
        }

        if (Schema::hasColumn('users', 'role')) {
            DB::table('users')->where('role', 'student')->update(['role' => 'employee']);
            DB::table('users')->whereIn('role', ['kitchen', 'kitchenstaff'])->update(['role' => 'kitchen_staff']);
        }

        if (Schema::hasColumn('users', 'status')) {
            if (Schema::hasColumn('users', 'is_blocked')) {
                DB::table('users')->where('is_blocked', true)->update(['status' => 'locked']);
            }
            if (Schema::hasColumn('users', 'is_approved')) {
                DB::table('users')->where('is_approved', false)->where('status', '<>', 'locked')
                    ->update(['status' => 'pending']);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep canonical user data after a rollback; it may already be used by the application.
    }
};
