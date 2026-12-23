<?php

namespace Database\Seeders;

use App\Models\Shop;
use App\Models\ShopUser;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds the global permission list and default shop-scoped roles.
 *
 * Teams are enabled with `shop_id` as the team key, so:
 *  - permissions are global (shared by every shop),
 *  - roles belong to a shop (roles.shop_id),
 *  - the platform-wide `super-admin` role has shop_id = null.
 *
 * Safe to re-run: everything uses firstOrCreate / sync.
 */
class RolePermissionSeeder extends Seeder
{
    public const PERMISSIONS = [
        'dashboard' => ['view'],
        'products'  => ['view', 'create', 'edit', 'delete'],
        'batches'   => ['view', 'create', 'edit', 'delete'],
        'orders'    => ['view', 'create', 'delete', 'override_credit', 'manage_profit', 'return_items'],
        'customers' => ['view', 'create', 'edit', 'delete'],
        'users'     => ['view', 'create', 'edit', 'delete'],
        'taxes'     => ['view', 'create', 'edit', 'delete'],
        'settings'  => ['view', 'edit'],
        'roles'     => ['view', 'create', 'assign', 'delete'],
        'shop'      => ['edit'],
    ];

    /** Default roles created in every shop, keyed by name => permission names ('*' = all). */
    public const SHOP_ROLES = [
        'Owner'   => ['*'],
        'Manager' => [
            'dashboard.view',
            'products.view', 'products.create', 'products.edit', 'products.delete',
            'batches.view', 'batches.create', 'batches.edit', 'batches.delete',
            'orders.view', 'orders.create', 'orders.delete',
            'customers.view', 'customers.create', 'customers.edit', 'customers.delete',
            'users.view',
            'taxes.view', 'taxes.create', 'taxes.edit',
            'settings.view',
        ],
        'Staff' => [
            'dashboard.view',
            'products.view',
            'batches.view',
            'orders.view', 'orders.create',
            'customers.view', 'customers.create',
        ],
    ];

    /** Maps shop_user.role (pivot) to the default role name. */
    private const PIVOT_TO_ROLE = [
        ShopUser::Shop_ROLES['owner']   => 'Owner',
        ShopUser::Shop_ROLES['manager'] => 'Manager',
        ShopUser::Shop_ROLES['staff']   => 'Staff',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // 1. Global permissions.
        $all = [];
        foreach (self::PERMISSIONS as $module => $actions) {
            foreach ($actions as $action) {
                $name = "{$module}.{$action}";
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
                $all[] = $name;
            }
        }

        // 2. Platform-wide super-admin role (no shop).
        setPermissionsTeamId(null);
        $superAdminRole = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web', 'shop_id' => null]);
        // Not assigned to users: model_has_roles.shop_id is part of the primary key and
        // cannot be null. Platform super admins are identified by users.is_super_admin.
        $superAdminRole->syncPermissions($all);

        // 3. Default roles per shop, and give existing members the matching role.
        Shop::with('users')->each(function (Shop $shop) use ($all) {
            setPermissionsTeamId($shop->id);

            $roles = [];
            foreach (self::SHOP_ROLES as $name => $permissions) {
                $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web', 'shop_id' => $shop->id]);
                $role->syncPermissions($permissions === ['*'] ? $all : $permissions);
                $roles[$name] = $role;
            }

            foreach ($shop->users as $user) {
                $roleName = self::PIVOT_TO_ROLE[(int) $user->pivot->role] ?? null;
                if ($roleName && !$user->hasRole($roles[$roleName])) {
                    $user->assignRole($roles[$roleName]);
                }
                $user->unsetRelation('roles');
            }
        });

        setPermissionsTeamId(null);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
