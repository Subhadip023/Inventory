<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The shop's rules printed under its bills, e.g. "Returns accepted within 7 days".
        Schema::table('shops', fn (Blueprint $table) => $table->string('bill_note', 500)->nullable()->after('bill_prefix'));
        // As it was when the bill was made: changing it later changes no earlier bill.
        Schema::table('orders', fn (Blueprint $table) => $table->string('bill_note', 500)->nullable()->after('seller_gstin'));
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('bill_note'));
        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn('bill_note'));
    }
};
