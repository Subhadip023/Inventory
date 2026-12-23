<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    /**
     * The user must be a member of the session's shop, and the customer
     * (when given) must belong to that shop.
     */
    private function inCurrentShop(User $user, ?Customer $customer = null): bool
    {
        $shopId = (int) session()->get('current_shop');

        if (!$shopId || !$user->belongsToShop($shopId)) {
            return false;
        }

        return $customer === null || (int) $customer->shop_id === $shopId;
    }

    public function viewAny(User $user): bool
    {
        return $this->inCurrentShop($user);
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->inCurrentShop($user, $customer);
    }

    public function create(User $user): bool
    {
        return $this->inCurrentShop($user);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->inCurrentShop($user, $customer);
    }

    /**
     * Customers with bills or phone orders cannot be deleted: their history would be lost.
     */
    public function delete(User $user, Customer $customer): bool
    {
        return $this->inCurrentShop($user, $customer) && !$customer->orders()->exists() && !$customer->requests()->exists();
    }
}
