<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Formulas a wholesale shop wrote to price batches that have no rate.
        Schema::create('pricing_formulas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('expression', 500);
            // At most one per shop; used while shops.wholesale_pricing is custom_formula.
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $table->unique(['shop_id', 'name']);
        });

        // Who changed which formula, and when. Kept after a formula is deleted.
        Schema::create('pricing_formula_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20);
            $table->string('name', 100);
            $table->string('expression', 500);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        DB::table('shops')->where('wholesale_pricing', 'custom_formula')->update(['wholesale_pricing' => 'mrp_less_margin']);
        Schema::dropIfExists('pricing_formula_changes');
        Schema::dropIfExists('pricing_formulas');
    }
};
