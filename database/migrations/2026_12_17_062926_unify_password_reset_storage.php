<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('password_reset_codes')) {
            Schema::create('password_reset_codes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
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

        $this->importLegacyTable('otp_challenges');
        $this->importLegacyTable('qlba_password_reset_codes');
        $this->importLegacyTable('password_reset_tokens');

        Schema::dropIfExists('otp_challenges');
        Schema::dropIfExists('qlba_password_reset_codes');
        Schema::dropIfExists('password_reset_tokens');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Retain canonical reset history on rollback; the legacy tables were consolidated.
    }

    private function importLegacyTable(string $tableName): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        $query = DB::table($tableName);
        if (Schema::hasColumn($tableName, 'purpose')) {
            $query->where('purpose', 'password_reset');
        }

        $orderColumn = Schema::hasColumn($tableName, 'id') ? 'id' : 'email';
        $query->orderBy($orderColumn)->chunk(500, function ($rows): void {
            foreach ($rows as $row) {
                $email = $row->email ?? null;
                $userId = $row->user_id ?? null;

                if (! $userId && $email) {
                    $userId = DB::table('users')->where('email', $email)->value('id');
                }

                if (! $userId) {
                    continue;
                }

                $userEmail = DB::table('users')->where('id', $userId)->value('email');
                if (! $userEmail) {
                    continue;
                }

                $code = $row->reset_code ?? $row->code_hash ?? $row->token ?? null;
                if (! is_string($code) || $code === '') {
                    continue;
                }

                $isLaravelPasswordHash = preg_match('/^\$(2[aby]|argon2(?:id|i))\$/', $code) === 1;
                if (! $isLaravelPasswordHash) {
                    $code = Hash::make($code);
                }

                $expired = isset($row->expires_at) && Carbon::parse($row->expires_at)->isPast();
                $isLaravelBrokerToken = ! isset($row->reset_code) && isset($row->token);
                $used = (bool) ($row->used ?? false)
                    || (isset($row->consumed_at) && $row->consumed_at !== null)
                    || (isset($row->invalidated_at) && $row->invalidated_at !== null)
                    || $isLaravelBrokerToken
                    || $expired;

                DB::table('password_reset_codes')->insert([
                    'user_id' => $userId,
                    'email' => $userEmail,
                    'reset_code' => $code,
                    'expires_at' => $row->expires_at ?? now(),
                    'used' => $used,
                    'failed_attempts' => min(255, (int) ($row->failed_attempts ?? 0)),
                    'requested_ip' => $row->requested_ip ?? null,
                    'created_at' => $row->created_at ?? now(),
                ]);
            }
        });
    }
};
