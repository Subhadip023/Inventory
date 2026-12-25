<?php

namespace App\Services;

use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use App\Support\ShopPermissions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * People who work in a shop. Being a member (shop_user) lets them in; their one
 * role, which belongs to the shop, says what they may do there. Roles are read
 * and given for the current shop: see the SetPermissionsTeam middleware.
 */
class StaffService
{
    /** Add a new login, or one the owner made earlier, to the shop. */
    public function add(Shop $shop, User $owner, Role $role, array $data): User
    {
        return DB::transaction(function () use ($shop, $owner, $role, $data) {
            $user = isset($data['user_id']) ? User::findOrFail($data['user_id']) : User::create([
                'name' => $data['name'], 'email' => $data['email'], 'phone_number' => $data['phone_number'] ?? null,
                'password' => $data['password'], 'added_by' => $owner->id,
            ]);
            $shop->users()->syncWithoutDetaching([$user->id => ['role' => ShopUser::Shop_ROLES['staff']]]);
            $user->syncRoles([$role]);

            return $user;
        });
    }

    /** They can't open the shop any more. Their login, and their name on old bills, stay. */
    public function remove(Shop $shop, User $user): void
    {
        DB::transaction(function () use ($shop, $user) {
            $user->syncRoles([]);
            $shop->users()->detach($user->id);
        });
    }

    /** Safe to run again: a role the shop already has is left as it is. */
    public function addDefaultRoles(Shop $shop): void
    {
        foreach (ShopPermissions::DEFAULT_ROLES as $name => $permissions) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web', 'shop_id' => $shop->id]);
            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($permissions);
            }
        }
    }
}
