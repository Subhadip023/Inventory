<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HSN prefix -> GST rate, with the date each rate starts.
 * Used to suggest a product's GST rate from its HSN and to flag mismatches.
 * The longest matching prefix wins ("300490" beats "30"), and the latest
 * effective_from on or before the date wins.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hsn_gst_rates', function (Blueprint $table) {
            $table->id();
            $table->string('hsn_prefix', 8);
            $table->decimal('gst_rate', 5, 2);
            $table->string('description')->nullable();
            $table->date('effective_from');
            $table->timestamps();

            $table->unique(['hsn_prefix', 'effective_from']);
        });

        // Only the rule we are sure of. Add others (cosmetics, supplements...) after checking with your CA.
        DB::table('hsn_gst_rates')->insert([
            'hsn_prefix' => '30',
            'gst_rate' => 5,
            'description' => 'Chapter 30: pharmaceutical products (drugs and medicines). Notified life-saving drugs are Nil: set those per product.',
            'effective_from' => '2025-09-22',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('hsn_gst_rates');
    }
};
