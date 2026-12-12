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
        Schema::table('shops', function (Blueprint $table) {
            // Wholesale shops: when a batch has no wholesale rate, bill at
            // MRP without GST, less this margin (the retailer's share).
            $table->decimal('wholesale_margin', 5, 2)->default(20)->after('type');
        });

        Schema::table('orders', function (Blueprint $table) {
            // Who allowed this bill to go over the customer's credit limit.
            $table->foreignId('credit_override_by')->nullable()->after('created_by')
                ->constrained('users')->nullOnDelete();
        });

        // Owners always may override; other roles need this permission.
        Permission::firstOrCreate(['name' => 'orders.override_credit', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'orders.override_credit')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('credit_override_by');
        });
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('wholesale_margin');
        });
    }
};
