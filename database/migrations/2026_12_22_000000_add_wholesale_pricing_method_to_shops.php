<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            // How a batch without a wholesale rate is priced. Existing shops
            // keep MRP less margin, so no price changes on its own.
            $table->string('wholesale_pricing', 30)->default('mrp_less_margin')->after('wholesale_margin');
            $table->decimal('wholesale_markup', 6, 2)->default(10)->after('wholesale_pricing');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['wholesale_pricing', 'wholesale_markup']);
        });
    }
};
