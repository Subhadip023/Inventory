<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesStaff;
use App\Http\Requests\StaffRoleRequest;
use Spatie\Permission\Models\Role;

/** The shop's own roles. */
class StaffRoleController extends Controller
{
    use ManagesStaff;

    public function store(StaffRoleRequest $request)
    {
        $role = Role::create(['name' => $request->validated('name'), 'guard_name' => 'web', 'shop_id' => $this->shop()->id]);
        $role->syncPermissions($request->validated('permissions') ?? []);

        return back()->with('success', 'Role saved.');
    }

    public function update(StaffRoleRequest $request, Role $role)
    {
        $this->ensureOwnRole($this->shop(), $role);
        $role->update(['name' => $request->validated('name')]);
        $role->syncPermissions($request->validated('permissions') ?? []);
        log_user_activity('staff', "Changed the role {$role->name}");

        return back()->with('success', 'Role saved.');
    }

    public function destroy(Role $role)
    {
        $this->ensureOwnRole($this->shop(), $role);
        if ($role->users()->exists()) {
            return back()->with('error', 'Someone has this role. Give them another one first.');
        }
        $role->delete();

        return back()->with('success', 'Role deleted.');
    }
}
