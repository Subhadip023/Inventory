<?php

use App\Support\GstState;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A sale to another state carries IGST in place of CGST + SGST, and every bill
 * needs the unit of its quantities. Both are kept on the bill, so a later change
 * to the customer or product never alters it. So is the shop's GSTIN: a shop that
 * registers later must not reprint its earlier bills as GST bills.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->char('state_code', 2)->nullable()->after('address'));
        Schema::table('products', fn (Blueprint $table) => $table->string('unit', 20)->nullable()->after('sku'));
        Schema::table('order_items', fn (Blueprint $table) => $table->string('unit', 20)->nullable()->after('quantity'));
        Schema::table('orders', function (Blueprint $table) {
            $table->char('place_of_supply', 2)->nullable()->after('customer_id');
            $table->boolean('is_interstate')->default(false)->after('place_of_supply');
            $table->string('seller_gstin', 15)->nullable()->after('is_interstate');
        });

        // Earlier bills keep showing what they show today.
        DB::table('shops')->select('id', 'gst_number')->whereNotNull('gst_number')->where('gst_number', '!=', '')->orderBy('id')->each(
            fn ($shop) => DB::table('orders')->where('shop_id', $shop->id)->update(['seller_gstin' => substr($shop->gst_number, 0, 15)])
        );

        DB::table('customers')->select('id', 'gst_number')->whereNotNull('gst_number')->chunkById(500, function ($customers) {
            foreach ($customers as $customer) {
                DB::table('customers')->where('id', $customer->id)->update(['state_code' => GstState::fromGstin($customer->gst_number)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['place_of_supply', 'is_interstate', 'seller_gstin']));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('unit'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('unit'));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('state_code'));
    }
};
