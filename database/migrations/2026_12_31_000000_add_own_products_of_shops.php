<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('universal_products', function (Blueprint $table) {
            // The shop whose owner added it. Null: added by a super admin.
            $table->foreignId('shop_id')->nullable()->constrained('shops')->nullOnDelete();
            // False: only that shop sees it, until a super admin approves it for all.
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('universal_products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shop_id');
            $table->dropColumn('is_active');
        });
    }
};
