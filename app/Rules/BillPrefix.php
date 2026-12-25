<?php

namespace App\Rules;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Shop;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A new bill prefix must not be one that another shop of the same owner uses or
 * has used: under one GSTIN their bill numbers would repeat. Shops that never
 * chose one may all stay on INV.
 */
class BillPrefix implements ValidationRule
{
    /** Also run when the field is cleared, which goes back to INV. */
    public bool $implicit = true;

    public function __construct(private ?Shop $shop) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->shop || (string) $value === (string) $this->shop->bill_prefix) {
            return;
        }
        $prefix = $value ?: Shop::DEFAULT_BILL_PREFIX;
        $others = Shop::where('user_id', $this->shop->user_id)->whereKeyNot($this->shop->id)->get(['id', 'name', 'bill_prefix']);

        $taken = $others->first(fn (Shop $s) => $s->billPrefix() === $prefix
            || Order::where('shop_id', $s->id)->where('bill_no', 'like', $prefix.'/%')->exists()
            || OrderReturn::where('shop_id', $s->id)->where('prefix', $prefix)->exists());

        if ($taken) {
            $fail("{$prefix} is already used by {$taken->name}. Choose another one.");
        }
    }
}
