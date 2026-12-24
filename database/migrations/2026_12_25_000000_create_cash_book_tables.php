<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Money that no bill or payment records: expenses, the owner's own money, moves
 * between cash and bank, and cash counts. The rest of the cash book is read
 * straight from bills, payments and refunds.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Where a shop's book starts: what it had at the start of that day.
        Schema::create('cash_books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->unique()->constrained('shops')->cascadeOnDelete();
            $table->date('starts_on');
            $table->decimal('opening_cash', 12, 2)->default(0);
            $table->decimal('opening_bank', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('cash_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 20);
            $table->string('category', 50)->nullable(); // expenses only
            $table->string('account', 10); // cash or bank
            // What it does to that account: negative for money going out. A
            // transfer does the opposite to the other account.
            $table->decimal('amount', 12, 2);
            $table->decimal('counted_amount', 12, 2)->nullable(); // cash counts only
            $table->date('entry_on');
            $table->string('paid_to')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            // A wrong entry is taken out of the book but kept.
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->index(['shop_id', 'entry_on']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'finance.manage', 'guard_name' => 'web']);
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::where('name', 'finance.manage')->delete();

        Schema::dropIfExists('cash_entries');
        Schema::dropIfExists('cash_books');
    }
};
