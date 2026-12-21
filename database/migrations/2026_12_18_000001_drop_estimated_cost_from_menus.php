<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thực đơn không có trường "Chi phí dự kiến" trong UC-3.2/3.3 và thiết kế CSDL của báo cáo nên bỏ cột này.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('menus', 'estimated_cost')) {
            Schema::table('menus', function (Blueprint $table): void {
                $table->dropColumn('estimated_cost');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('menus', 'estimated_cost')) {
            Schema::table('menus', function (Blueprint $table): void {
                $table->decimal('estimated_cost', 12, 2)->nullable()->after('note');
            });
        }
    }
};
