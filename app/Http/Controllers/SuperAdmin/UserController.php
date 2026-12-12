<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\ShopUser;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Platform-wide user management for super admins.
 *
 * Shop-level roles (owner/manager/staff) are managed by each shop. The only
 * platform-level privilege is `is_super_admin`, which is set here explicitly
 * because it is deliberately not mass-assignable.
 */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $roleNames = ShopUser::getRoleOptions();

        $users = User::query()
            ->with(['status:id,name', 'manualStatus:id,name', 'shops:id,name,status'])
            ->withCount('ownedShops')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone_number', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('is_super_admin')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified' => $user->email_verified_at !== null,
                'phone_number' => $user->phone_number,
                'profile_image' => $user->profile_image,
                'is_super_admin' => $user->isSuperAdmin(),
                'status' => $user->manualStatus?->name ?? $user->status?->name,
                'last_activity_at' => $user->last_activity_at,
                'created_at' => $user->created_at,
                'owned_shops_count' => $user->owned_shops_count,
                'shops' => $user->shops->map(fn ($shop) => [
                    'id' => $shop->id,
                    'name' => $shop->name,
                    'status' => $shop->status,
                    'role' => $roleNames[(int) $shop->pivot->role] ?? 'Member',
                ])->values(),
            ]);

        return Inertia::render('SuperAdmin/Users', [
            'users' => $users,
            'filters' => ['search' => $search],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone_number' => $data['phone_number'] ?? null,
            'password' => $data['password'],
            'added_by' => $request->user()->id,
        ]);
        $user->forceFill(['is_super_admin' => (bool) ($data['is_super_admin'] ?? false)])->save();

        log_user_activity('superadmin.users', "Created user #{$user->id} ({$user->email})");

        return redirect()->route('superadmin.users.index')->with('success', 'User created successfully.');
    }

    public function update(Request $request, User $user)
    {
        Gate::authorize('update', $user);

        $data = $request->validate($this->rules($user));
        $makeSuperAdmin = (bool) ($data['is_super_admin'] ?? false);

        // A super admin must not be able to lock themselves out of this area.
        if ($user->is($request->user()) && !$makeSuperAdmin) {
            return back()->with('error', 'You cannot remove your own super admin access.');
        }

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone_number' => $data['phone_number'] ?? null,
        ]);
        if (!empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->is_super_admin = $makeSuperAdmin;
        $user->save();

        log_user_activity('superadmin.users', "Updated user #{$user->id} ({$user->email})");

        return redirect()->route('superadmin.users.index')->with('success', 'User updated successfully.');
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot delete your own account here.');
        }
        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Remove super admin access before deleting this user.');
        }
        Gate::authorize('delete', $user);

        // Deleting an owner would orphan their shop's stock, bills and customers.
        if ($user->ownedShops()->exists()) {
            return back()->with('error', 'This user owns a shop. Suspend the shop instead of deleting its owner.');
        }

        $user->delete(); // soft delete: their bills and activity history stay intact

        log_user_activity('superadmin.users', "Deleted user #{$user->id} ({$user->email})");

        return redirect()->route('superadmin.users.index')->with('success', 'User deleted successfully.');
    }

    private function rules(?User $user = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone_number' => ['nullable', 'string', 'max:15', Rule::unique('users', 'phone_number')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
            'is_super_admin' => ['boolean'],
        ];
    }
}
