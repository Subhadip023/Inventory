<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The customer's unpaid bills when this one was made, printed as "Previous Balance":
        // [{id, number, date, due}], oldest first. Null on bills made before this.
        Schema::table('orders', fn (Blueprint $table) => $table->json('previous_dues')->nullable()->after('advance_used'));
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('previous_dues'));
    }
};
