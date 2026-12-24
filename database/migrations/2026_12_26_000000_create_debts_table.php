<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Credit cards and loans. What is owed is worked out from cash_entries, which
 * already feed the cash book and the monthly profit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('debts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->string('kind', 10); // card or loan
            $table->string('name');
            // Owed already when it was added here; not in the cash book or profit.
            $table->decimal('opening_owed', 12, 2)->default(0);
            $table->decimal('instalment', 12, 2)->nullable();
            $table->date('next_due_on')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::table('cash_entries', function (Blueprint $table) {
            // The card or loan an entry borrows on or pays back.
            $table->foreignId('debt_id')->nullable()->after('category')->constrained('debts')->nullOnDelete();
            // The part of a repayment that is interest and fees.
            $table->decimal('interest', 12, 2)->default(0)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('cash_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('debt_id');
            $table->dropColumn('interest');
        });
        Schema::dropIfExists('debts');
    }
};
