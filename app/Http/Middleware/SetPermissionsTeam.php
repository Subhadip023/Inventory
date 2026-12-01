<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Scope spatie/laravel-permission role checks to the active shop.
 * Team id 0 is the global (non-shop) context, e.g. the superadmin area.
 */
class SetPermissionsTeam
{
    public function handle(Request $request, Closure $next): Response
    {
        $shopId = (int) $request->session()->get('current_shop');
        $user = $request->user();

        setPermissionsTeamId($shopId && $user && $user->belongsToShop($shopId) ? $shopId : 0);

        return $next($request);
    }
}
