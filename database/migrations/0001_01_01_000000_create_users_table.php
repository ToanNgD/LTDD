<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('role', 50)->default('employee');
                $table->string('email', 150)->nullable()->unique();
                $table->string('username', 100)->nullable()->unique();
                $table->string('password')->nullable();
                $table->string('password_hash')->nullable();
                $table->string('name', 150)->nullable();
                $table->string('phone', 20)->nullable();
                $table->boolean('is_approved')->default(true);
                $table->boolean('is_blocked')->default(false);
                $table->unsignedInteger('login_failed_attempts')->default(0);
                $table->dateTime('login_lock_until')->nullable();
                $table->decimal('credit_balance', 15, 2)->default(0);
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table) {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // These tables may predate Laravel and contain production data.
    }
};
