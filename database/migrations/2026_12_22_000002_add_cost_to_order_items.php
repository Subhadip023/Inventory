<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            // Purchase price per unit when the bill was made, so editing the
            // batch later doesn't change the profit on old bills. Null = not known.
            $table->decimal('cost_price', 10, 2)->nullable()->after('price');
        });

        Schema::table('orders', function (Blueprint $table) {
            // Who allowed this bill to sell something below its purchase price.
            $table->foreignId('below_cost_approved_by')->nullable()->after('credit_override_by')
                ->constrained('users')->nullOnDelete();
        });

        // See profit and approve below-cost sales. Owners always may; other roles need this.
        Permission::firstOrCreate(['name' => 'orders.manage_profit', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'orders.manage_profit')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('below_cost_approved_by');
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('cost_price');
        });
    }
};
