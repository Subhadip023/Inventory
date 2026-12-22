<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A wrong bill is cancelled, never deleted: it keeps its number and shows who
 * cancelled it, when and why.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Part of the bill settled from the customer's advance. Counted in
            // paid_amount, but not a new payment: the money came in earlier.
            $table->decimal('advance_used', 12, 2)->default(0)->after('paid_amount');

            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            // Money handed back on cancelling. Zero when it was kept as an advance.
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->string('refund_mode', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['advance_used', 'cancelled_at', 'cancel_reason', 'refund_amount', 'refund_mode']);
        });
    }
};
