<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Items a customer brings back. The bill itself never changes: each return is
 * its own numbered record, counted on the day it happens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Runs 1, 2, 3... within each shop.
            $table->unsignedInteger('number');
            $table->string('reason');
            $table->decimal('grand_total', 12, 2);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('taxable_amount', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('round_off', 6, 2)->default(0);
            $table->decimal('net_amount', 12, 2);
            // Of net_amount: handed back, and kept on the customer's account.
            // The rest came off what was still due on the bill.
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->string('refund_mode', 20)->nullable();
            $table->decimal('kept_amount', 12, 2)->default(0);
            $table->timestamps();
            $table->unique(['shop_id', 'number']);
            $table->index(['shop_id', 'created_at']);
        });

        Schema::create('order_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_return_id')->constrained('order_returns')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->integer('quantity');
            // False for goods that can't be sold again: they never go back to stock.
            $table->boolean('restock');
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('taxable_amount', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            // Sum of net_amount of the bill's returns.
            $table->decimal('returned_amount', 12, 2)->default(0)->after('net_amount');
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'orders.return_items', 'guard_name' => 'web']);
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::where('name', 'orders.return_items')->delete();

        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('returned_amount'));
        Schema::dropIfExists('order_return_items');
        Schema::dropIfExists('order_returns');
    }
};
