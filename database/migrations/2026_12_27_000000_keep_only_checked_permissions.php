<?php

use App\Models\Shop;
use App\Services\StaffService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions the app never checked looked like protection but were not. They
 * go; "stock.manage" replaces the stock ones. Every shop gets the default roles.
 */
return new class extends Migration
{
    private const NEVER_CHECKED = [
        'dashboard.view',
        'products.view', 'products.create', 'products.edit', 'products.delete',
        'batches.view', 'batches.create', 'batches.edit', 'batches.delete',
        'orders.view', 'orders.create', 'orders.delete',
        'customers.view', 'customers.create', 'customers.edit', 'customers.delete',
        'users.view', 'users.create', 'users.edit', 'users.delete',
        'taxes.view', 'taxes.create', 'taxes.edit', 'taxes.delete',
        'settings.view', 'settings.edit',
        'roles.view', 'roles.create', 'roles.assign', 'roles.delete',
        'shop.edit',
    ];

    public function up(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
        $stock = Permission::firstOrCreate(['name' => 'stock.manage', 'guard_name' => 'web']);

        // A role that was meant to change stock still can.
        $table = config('permission.table_names.role_has_permissions');
        $roles = DB::table($table)->whereIn('permission_id', Permission::where('name', 'batches.edit')->pluck('id'))->pluck('role_id');
        foreach ($roles as $roleId) {
            DB::table($table)->updateOrInsert(['role_id' => $roleId, 'permission_id' => $stock->id]);
        }
        DB::table(config('permission.table_names.permissions'))->whereIn('name', self::NEVER_CHECKED)->delete();
        $registrar->forgetCachedPermissions();

        Shop::query()->each(fn (Shop $shop) => app(StaffService::class)->addDefaultRoles($shop));
    }

    /** Brings the names back, not who had them. */
    public function down(): void
    {
        foreach (self::NEVER_CHECKED as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        Permission::where('name', 'stock.manage')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
