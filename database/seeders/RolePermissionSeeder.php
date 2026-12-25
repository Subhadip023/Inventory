<?php

namespace Database\Seeders;

use App\Models\Shop;
use App\Services\StaffService;
use App\Support\ShopPermissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds the global permission list and each shop's default roles.
 *
 * Teams are enabled with `shop_id` as the team key, so:
 *  - permissions are global (shared by every shop),
 *  - roles belong to a shop (roles.shop_id),
 *  - the platform-wide `super-admin` role has shop_id = null.
 *
 * Safe to re-run: roles a shop already has are left as they are.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(StaffService $staff): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = array_keys(ShopPermissions::ALL);
        foreach ($all as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        // Platform-wide super-admin role (no shop).
        setPermissionsTeamId(null);
        $superAdminRole = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web', 'shop_id' => null]);
        // Not assigned to users: model_has_roles.shop_id is part of the primary key and
        // cannot be null. Platform super admins are identified by users.is_super_admin.
        $superAdminRole->syncPermissions($all);

        Shop::query()->each(fn (Shop $shop) => $staff->addDefaultRoles($shop));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
