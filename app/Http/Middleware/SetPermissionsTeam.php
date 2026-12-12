<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Scope spatie/laravel-permission role checks to the active shop.
 * Team id 0 is the global (non-shop) context, e.g. the superadmin area.
 *
 * Also ends the shop session when a super admin has suspended the shop.
 */
class SetPermissionsTeam
{
    public function handle(Request $request, Closure $next): Response
    {
        $shopId = (int) $request->session()->get('current_shop');
        $user = $request->user();
        $teamId = 0;

        if ($shopId && $user) {
            $shop = $user->shops()->where('shops.id', $shopId)->first(['shops.id', 'shops.status']);

            if ($shop && $shop->status === Shop::STATUS_INACTIVE) {
                $request->session()->forget('current_shop');
                setPermissionsTeamId(0);

                if (!$request->routeIs('logout', 'home')) {
                    return redirect()->route('home')
                        ->with('error', 'This shop has been suspended. Please contact support.');
                }

                return $next($request);
            }

            $teamId = $shop ? $shopId : 0;
        }

        setPermissionsTeamId($teamId);

        return $next($request);
    }
}
