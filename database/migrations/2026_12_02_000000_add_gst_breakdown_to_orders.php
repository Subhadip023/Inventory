<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-line GST billing at batch prices.
 *
 * orders.grand_total stays "sub total before discount", orders.discount stays
 * the bill discount %, and orders.tax (a single bill-wide tax %) is replaced by
 * per-line GST rates and stored amounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('prices_include_tax')->default(true)->after('discount');
            $table->decimal('discount_amount', 12, 2)->default(0)->after('prices_include_tax');
            $table->decimal('taxable_amount', 12, 2)->default(0)->after('discount_amount');
            $table->decimal('tax_amount', 12, 2)->default(0)->after('taxable_amount');
            $table->decimal('round_off', 6, 2)->default(0)->after('tax_amount');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('tax');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('mrp', 10, 2)->nullable()->after('price');
            $table->decimal('gst_rate', 5, 2)->default(0)->after('mrp');
            $table->decimal('discount_amount', 12, 2)->default(0)->after('gst_rate');
            $table->decimal('taxable_amount', 12, 2)->default(0)->after('discount_amount');
            $table->decimal('tax_amount', 12, 2)->default(0)->after('taxable_amount');
            $table->decimal('total', 12, 2)->default(0)->after('tax_amount');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['mrp', 'gst_rate', 'discount_amount', 'taxable_amount', 'tax_amount', 'total']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('tax', 10, 2)->default(0)->after('discount');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['prices_include_tax', 'discount_amount', 'taxable_amount', 'tax_amount', 'round_off']);
        });
    }
};
