<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesStaff;
use App\Http\Requests\StaffRequest;
use App\Models\User;
use App\Services\StaffService;
use App\Support\ShopPermissions;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

/** Who works in the shop, and with which role. */
class StaffController extends Controller
{
    use ManagesStaff;

    public function __construct(private StaffService $staff)
    {
    }

    public function index()
    {
        $shop = $this->shop();
        $me = auth()->user();
        $members = $shop->users()->with('roles:id,name')->orderBy('name')->get();

        return Inertia::render('Staff/Index', [
            'staff' => $members->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone_number,
                'is_owner' => $u->ownsShop($shop->id),
                'role_id' => $u->roles->first()?->id,
                'role' => $u->roles->pluck('name')->join(', ') ?: null,
                'can_set_password' => ! $u->is($me) && Gate::allows('update', $u),
            ])->sortByDesc('is_owner')->values(),
            'roles' => Role::where('shop_id', $shop->id)->with('permissions:id,name')->orderBy('name')->get()->map(fn (Role $r) => [
                'id' => $r->id, 'name' => $r->name,
                'permissions' => $r->permissions->pluck('name')->intersect(array_keys(ShopPermissions::ALL))->values(),
                'members' => $members->filter(fn (User $u) => $u->roles->contains('id', $r->id))->count(),
            ]),
            'permissions' => collect(ShopPermissions::ALL)->map(fn ($p, $name) => ['name' => $name, 'label' => $p[0], 'help' => $p[1]])->values(),
            // Logins this owner made that are not in the shop yet.
            'logins' => User::where('added_by', $me->id)->where('is_super_admin', false)->whereNotIn('id', $members->pluck('id'))
                ->orderBy('name')->get(['id', 'name', 'email'])->map->only(['id', 'name', 'email']),
        ]);
    }

    public function store(StaffRequest $request)
    {
        $shop = $this->shop();
        $user = $this->staff->add($shop, $request->user(), Role::findOrFail($request->validated('role_id')), $request->validated());
        log_user_activity('staff', "Added {$user->name} to {$shop->name}");

        return back()->with('success', "{$user->name} can now open this shop.");
    }

    public function update(StaffRequest $request, User $user)
    {
        $shop = $this->shop();
        $this->ensureWorker($shop, $user);
        if ($request->filled('password')) {
            Gate::authorize('update', $user); // only for logins this owner made
            $user->update(['password' => $request->validated('password')]);
        }
        $user->syncRoles([Role::findOrFail($request->validated('role_id'))]);
        log_user_activity('staff', "Changed the access of {$user->name} in {$shop->name}");

        return back()->with('success', 'Saved.');
    }

    public function destroy(User $user)
    {
        $shop = $this->shop();
        $this->ensureWorker($shop, $user);
        $this->staff->remove($shop, $user);
        log_user_activity('staff', "Removed {$user->name} from {$shop->name}");

        return back()->with('success', "{$user->name} can't open this shop any more.");
    }
}
