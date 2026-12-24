<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CashEntry;
use App\Models\Debt;
use App\Models\Shop;

/** The shop's money: the owner, or a role with finance.manage. */
trait ManagesFinance
{
    /** The shop being worked in; also checks that $record belongs to it. */
    private function shop(CashEntry|Debt|null $record = null): Shop
    {
        $shopId = (int) session()->get('current_shop');
        abort_unless($shopId && auth()->user()->canManageFinance($shopId), 403, 'Only the shop owner, or someone they allow, can see the shop\'s money.');
        abort_unless($record === null || (int) $record->shop_id === $shopId, 404);

        return Shop::findOrFail($shopId);
    }
}
