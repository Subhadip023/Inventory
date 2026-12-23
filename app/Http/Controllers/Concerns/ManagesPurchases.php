<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Purchase;
use App\Models\Shop;
use App\Models\Supplier;

/** Purchases show costs and what the shop owes: the owner, or a role with purchases.manage. */
trait ManagesPurchases
{
    /** The shop being worked in; also checks that $record belongs to it. */
    private function shop(Supplier|Purchase|null $record = null): Shop
    {
        $shopId = (int) session()->get('current_shop');
        abort_unless($shopId && auth()->user()->canManagePurchases($shopId), 403, 'Only the shop owner, or someone they allow, can see purchases.');
        abort_unless($record === null || (int) $record->shop_id === $shopId, 403);

        return Shop::findOrFail($shopId);
    }
}
