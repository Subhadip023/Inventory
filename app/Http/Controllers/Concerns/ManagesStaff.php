<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Shop;
use App\Models\User;
use Spatie\Permission\Models\Role;

/** Only the owner decides who works in the shop and what they may do. */
trait ManagesStaff
{
    private function shop(): Shop
    {
        $shopId = (int) session()->get('current_shop');
        abort_unless($shopId && auth()->user()->ownsShop($shopId), 403, 'Only the shop owner can manage staff.');

        return Shop::findOrFail($shopId);
    }

    /** A worker of this shop, never its owner. */
    private function ensureWorker(Shop $shop, User $user): void
    {
        abort_unless($user->belongsToShop($shop->id), 404);
        abort_if($user->ownsShop($shop->id), 403, "The owner's access can't be changed.");
    }

    private function ensureOwnRole(Shop $shop, Role $role): void
    {
        abort_unless((int) $role->shop_id === $shop->id, 404);
    }
}
