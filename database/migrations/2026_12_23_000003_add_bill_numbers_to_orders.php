<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GST needs each business to number its bills without gaps, so every shop gets
 * its own series each financial year: INV/26-27/0001 (see Order::nextNumber).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_counters', function (Blueprint $table) {
            $table->unsignedBigInteger('shop_id');
            $table->string('year', 5);
            $table->unsignedInteger('last_number');
            $table->primary(['shop_id', 'year']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('bill_no', 20)->nullable()->after('id');
            // Its place in the series. Null for bills made before there was one.
            $table->unsignedInteger('bill_seq')->nullable()->after('bill_no');
        });

        // Earlier bills keep the number printed on them.
        DB::table('orders')->select('id')->chunkById(500, function ($orders) {
            foreach ($orders as $order) {
                DB::table('orders')->where('id', $order->id)->update(['bill_no' => sprintf('INV-%06d', $order->id)]);
            }
        });

        Schema::table('orders', fn (Blueprint $table) => $table->unique(['shop_id', 'bill_no']));
    }

    public function down(): void
    {
        // MySQL uses the unique index for the shop_id foreign key, so give it another first.
        if (! Schema::hasIndex('orders', 'orders_shop_id_plain_index')) {
            Schema::table('orders', fn (Blueprint $table) => $table->index('shop_id', 'orders_shop_id_plain_index'));
        }
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['shop_id', 'bill_no']);
            $table->dropColumn(['bill_no', 'bill_seq']);
        });
        Schema::dropIfExists('bill_counters');
    }
};
