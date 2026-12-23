<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    /**
     * Helper to verify session shop match.
     */
    private function belongsToCurrentShop(?Order $order = null): bool
    {
        $currentShopId = (int) session()->get('current_shop');
        $user = auth()->user();

        // The session value alone is not proof of access: a user removed from
        // a shop would otherwise keep access until their session expired.
        if (!$currentShopId || !$user || !$user->belongsToShop($currentShopId)) {
            return false;
        }

        if ($order !== null) {
            return (int) $order->shop_id === (int) $currentShopId;
        }

        return true;
    }

    /**
     * Determine whether the user can view any orders for current shop.
     */
    public function viewAny(User $user): bool
    {
        return $this->belongsToCurrentShop();
    }

    /**
     * Determine whether the user can view the specific order.
     */
    public function view(User $user, Order $order): bool
    {
        return $this->belongsToCurrentShop($order);
    }

    /**
     * Determine whether the user can create orders.
     */
    public function create(User $user): bool
    {
        return $this->belongsToCurrentShop();
    }

    /**
     * Determine whether the user can update the order.
     */
    public function update(User $user, Order $order): bool
    {
        return $this->belongsToCurrentShop($order);
    }

    /**
     * Determine whether the user can delete the order.
     */
    public function delete(User $user, Order $order): bool
    {
        // Bills are cancelled, never deleted: a missing number can't be explained.
        return false;
    }

    /**
     * Cancelling moves stock and money, so only the shop owner may do it.
     */
    public function cancel(User $user, Order $order): bool
    {
        return $this->belongsToCurrentShop($order) && $user->ownsShop((int) $order->shop_id);
    }

    /**
     * Returns hand out money, so staff need the permission for it.
     */
    public function returnItems(User $user, Order $order): bool
    {
        return $this->belongsToCurrentShop($order) && $user->canReturnItems((int) $order->shop_id);
    }

    /**
     * Determine whether the user can restore the order.
     */
    public function restore(User $user, Order $order): bool
    {
        return $this->belongsToCurrentShop($order);
    }

    /**
     * Determine whether the user can permanently delete the order.
     */
    public function forceDelete(User $user, Order $order): bool
    {
        return $this->belongsToCurrentShop($order);
    }
}
