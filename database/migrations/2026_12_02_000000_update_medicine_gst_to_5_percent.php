<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * GST rate rationalisation (56th GST Council, effective 22 Sep 2025):
 * drugs and medicines moved from 12% to 5% (a notified list of life-saving drugs is Nil).
 *
 * Updates catalogue rows in HSN Chapter 30 (pharmaceutical products) that are still at 12%.
 * Only 12% rows are touched, so items already set to 5% or Nil by hand are left alone.
 * Items outside Chapter 30 (e.g. 2106 nutraceuticals, 3304 cosmetics) keep their rate:
 * check those individually.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('universal_products')
            ->where('hsn_code', 'like', '30%')
            ->where('gst_rate', 12)
            ->update(['gst_rate' => 5, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Not reversible: we can't tell which 5% rows were 12% before.
    }
};
