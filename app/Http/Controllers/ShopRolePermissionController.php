<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shop-scoped roles, built on spatie/laravel-permission "teams" with
 * `shop_id` as the team key (see config/permission.php).
 */
class ShopRolePermissionController extends Controller
{
    /**
     * Only the shop owner (or superadmin) may manage the shop's roles.
     */
    private function authorizeShop(int $shopId): Shop
    {
        $shop = Shop::findOrFail($shopId);
        $user = auth()->user();

        if (!$user->isSuperAdmin() && !$user->ownsShop($shop->id)) {
            abort(403, 'You are not allowed to manage roles for this shop.');
        }

        setPermissionsTeamId($shop->id);

        return $shop;
    }

    public function index(int $shopId)
    {
        $shop = $this->authorizeShop($shopId);

        $roles = Role::where('shop_id', $shop->id)->with('permissions')->get();
        $all_permissions = Permission::all();
        // Only members of this shop can be given its roles.
        $all_users = $shop->users()->get();

        return Inertia::render('Shop/Role/Index', compact('roles', 'all_permissions', 'all_users', 'shopId'));
    }

    public function store(Request $request, int $shopId)
    {
        $shop = $this->authorizeShop($shopId);

        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('roles', 'name')->where('shop_id', $shop->id)->where('guard_name', 'web'),
            ],
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
        ]);

        $role = Role::create([
            'name' => $validated['name'],
            'shop_id' => $shop->id,
            'guard_name' => 'web',
        ]);
        $role->syncPermissions($validated['permissions'] ?? []);

        return redirect()->route('shop.roles.index', $shop->id)
            ->with('success', 'Role created successfully');
    }

    public function assignRoleToUser(Request $request, int $shopId)
    {
        $shop = $this->authorizeShop($shopId);

        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'role_id' => 'required|integer|exists:roles,id',
        ]);

        $user = User::findOrFail($request->user_id);
        if (!$user->belongsToShop($shop->id)) {
            return back()->with('error', 'User is not a member of this shop.');
        }

        $role = Role::where('id', $request->role_id)
            ->where('shop_id', $shop->id)
            ->firstOrFail();

        $user->assignRole($role); // scoped to the shop via setPermissionsTeamId()

        return back()->with('success', 'Role assigned successfully to user');
    }

    public function deleteRole(Request $request, int $shopId)
    {
        $shop = $this->authorizeShop($shopId);

        $role = Role::where('id', $request->role_id)
            ->where('shop_id', $shop->id)
            ->firstOrFail();
        $role->delete();

        return back()->with('success', 'Role deleted successfully');
    }
}
