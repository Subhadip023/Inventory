<?php

namespace App\Http\Middleware;

use App\Services\ExpiryReportService;
use Illuminate\Http\Request;
use Inertia\Middleware;
use App\Models\CustomerRequest;
use App\Models\Shop;
use App\Models\UserSetting;
use App\Models\UserStatus;
use Illuminate\Support\Facades\Cache;
class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        // Asks a User method about the current shop.
        $may = fn (string $can) => function () use ($request, $can) {
            $shopId = (int) session()->get('current_shop');

            return $shopId > 0 && ($request->user()?->{$can}($shopId) ?? false);
        };

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
                
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
                'warning' => fn () => $request->session()->get('warning'),
                
            ],
            'current_shop'=>session()->get('current_shop') ?? null,
            // Expired + expiring-within-30-days batch count for the store sidebar.
            'expiry_alert_count' => function () use ($request) {
                $shopId = (int) session()->get('current_shop');
                $user = $request->user();
                if (!$shopId || !$user || !$user->belongsToShop($shopId)) {
                    return null;
                }

                return app(ExpiryReportService::class)->attentionCount($shopId);
            },
            // Shows "Pricing formulas" in the store sidebar.
            'can_manage_pricing' => function () use ($request) {
                $shop = Shop::find((int) session()->get('current_shop'));

                return $shop !== null && ($request->user()?->canManagePricing($shop) ?? false);
            },
            // Phone orders still to be supplied, for the store sidebar.
            'order_book_count' => function () use ($request) {
                $shopId = (int) session()->get('current_shop');

                return $shopId && $request->user()?->belongsToShop($shopId)
                    ? CustomerRequest::where('shop_id', $shopId)->open()->count()
                    : null;
            },
            // What the store sidebar and shared forms may show. The server checks each again.
            'can_manage_purchases' => $may('canManagePurchases'),
            'can_manage_finance' => $may('canManageFinance'),
            'can_manage_staff' => $may('ownsShop'),
            'can_add_own_products' => $may('ownsShop'),
            'can_override_credit' => $may('canOverrideCredit'),
            // From the database, so it is the same after signing in again or on another device.
            'theme_mode' => fn () => ($request->user() ? UserSetting::where('user_id', $request->user()->id)->value('theme') : null) ?? 'light',
            // Rarely changes; don't query it on every request.
            'user_status'=>fn () => Cache::remember('user_statuses', 600, fn () => UserStatus::all()),
        ];
    }
}
