<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            // Start of the shop's bill numbers. Null: INV, as before.
            $table->string('bill_prefix', 3)->nullable()->after('gst_number');
        });
        Schema::table('order_returns', function (Blueprint $table) {
            // The shop's prefix when the return was made, so a printed number never changes.
            $table->string('prefix', 3)->nullable()->after('number');
        });
    }

    public function down(): void
    {
        Schema::table('order_returns', fn (Blueprint $table) => $table->dropColumn('prefix'));
        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn('bill_prefix'));
    }
};
