<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Disabled = the company no longer sells: its products are hidden from shops.
        if (! Schema::hasColumn('manufacturers', 'is_active')) {
            Schema::table('manufacturers', function (Blueprint $table) {
                $table->boolean('is_active')->default(true)->after('slug')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('manufacturers', 'is_active')) {
            Schema::table('manufacturers', function (Blueprint $table) {
                $table->dropIndex(['is_active']);
                $table->dropColumn('is_active');
            });
        }
    }
};
