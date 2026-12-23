<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Platform-wide view of every shop, with the ability to suspend or reactivate one.
 * A suspended shop cannot be entered by its members (see SetPermissionsTeam).
 */
class ShopController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $status = in_array($status, [Shop::STATUS_ACTIVE, Shop::STATUS_INACTIVE], true) ? $status : null;

        $shops = Shop::query()
            ->with('owner:id,name,email,phone_number')
            ->withCount(['users', 'products', 'orders' => fn ($q) => $q->notCancelled()])
            ->withSum(['orders as revenue' => fn ($q) => $q->notCancelled()], 'net_amount')
            ->withSum('orderReturns as returned', 'net_amount')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('gst_number', 'like', "%{$search}%")
                        ->orWhere('registration_number', 'like', "%{$search}%")
                        ->orWhereHas('owner', fn ($o) => $o->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(function (Shop $shop) {
                $shop->revenue = round((float) $shop->revenue - (float) $shop->returned, 2);

                return $shop;
            });

        return Inertia::render('SuperAdmin/Shops', [
            'shops' => $shops,
            'filters' => ['search' => $search, 'status' => $status],
            'counts' => [
                'all' => Shop::count(),
                'active' => Shop::where('status', Shop::STATUS_ACTIVE)->count(),
                'inactive' => Shop::where('status', Shop::STATUS_INACTIVE)->count(),
            ],
        ]);
    }

    public function updateStatus(Request $request, Shop $shop)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([Shop::STATUS_ACTIVE, Shop::STATUS_INACTIVE])],
        ]);

        $shop->update(['status' => $data['status']]);

        $verb = $data['status'] === Shop::STATUS_ACTIVE ? 'reactivated' : 'suspended';
        log_user_activity('superadmin.shops', "Shop #{$shop->id} ({$shop->name}) {$verb}");

        return back()->with('success', "{$shop->name} {$verb}.");
    }
}
