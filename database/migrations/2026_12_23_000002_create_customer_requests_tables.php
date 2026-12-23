<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The order book: what customers ask for, usually on the phone. Only a request:
 * it holds no stock and no price. Bills made from it are linked to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Runs 1, 2, 3... within each shop.
            $table->unsignedInteger('number');
            $table->date('needed_by')->nullable();
            $table->string('note', 500)->nullable();
            // waiting, partial, supplied or cancelled; see OrderBookService::refresh.
            $table->string('status', 20)->default('waiting');
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->unique(['shop_id', 'number']);
            $table->index(['shop_id', 'status']);
        });

        Schema::create('customer_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_request_id')->constrained('customer_requests')->cascadeOnDelete();
            // Null when the medicine isn't in the catalogue: then only its name is known.
            $table->foreignId('universal_product_id')->nullable()->constrained('universal_products')->nullOnDelete();
            $table->string('name');
            $table->integer('quantity');
            // Counted from the bills made for this request.
            $table->integer('supplied_quantity')->default(0);
            // Told to the customer. A reminder only: the bill uses the shop's prices.
            $table->decimal('promised_price', 10, 2)->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('customer_request_id')->nullable()->after('customer_id')->constrained('customer_requests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('customer_request_id'));
        Schema::dropIfExists('customer_request_items');
        Schema::dropIfExists('customer_requests');
    }
};
