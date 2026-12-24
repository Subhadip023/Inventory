<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Support\OrderFilters;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Unpaid bills on both sides, by how old they are: who owes the shop, and whom it owes. */
class DuesService
{
    public function __construct(private SupplierAccountService $suppliers)
    {
    }

    /** Customers with unpaid bills, the longest waiting first. */
    public function customers(int $shopId): Collection
    {
        $bills = Order::where('shop_id', $shopId)->notCancelled()->whereIn('payment_status', ['unpaid', 'partial'])
            ->with('customer:id,name,phone')
            ->get(['id', 'customer_id', 'net_amount', 'returned_amount', 'paid_amount', 'cancelled_at', 'created_at']);

        return $this->rows($bills->groupBy('customer_id'), fn (Order $o) => $o->due(), fn (Order $o) => OrderFilters::dayOf($o->created_at), 'customer');
    }

    /** Suppliers with unpaid bills, the longest waiting first. */
    public function suppliers(int $shopId): Collection
    {
        $paid = $this->suppliers->settle(Supplier::where('shop_id', $shopId)->pluck('id'))['paid'];
        $bills = Purchase::where('shop_id', $shopId)->notCancelled()->with('supplier:id,name,phone')->get(['id', 'supplier_id', 'bill_date', 'net_amount']);

        return $this->rows($bills->groupBy('supplier_id'), fn (Purchase $p) => round((float) $p->net_amount - ($paid[$p->id] ?? 0), 2),
            fn (Purchase $p) => $p->bill_date->toDateString(), 'supplier');
    }

    /** Money customers have left with the shop for later bills. */
    public function customerAdvances(int $shopId): float
    {
        return round(Customer::forShop($shopId)->withSum('ledgerEntries', 'amount')->get(['id'])
            ->sum(fn (Customer $c) => max(0, -1 * $c->current_balance)), 2);
    }

    /**
     * @param  Collection  $groups  bills grouped by who they are with
     * @param  string  $party  the relation that holds the name and phone
     */
    private function rows(Collection $groups, callable $due, callable $day, string $party): Collection
    {
        $today = Batch::today()->toDateString();

        return $groups->map(function (Collection $bills) use ($due, $day, $party, $today) {
            $open = $bills->toBase()->map(fn ($b) => ['due' => $due($b), 'days' => (int) Carbon::parse($day($b))->diffInDays($today), 'day' => $day($b)])
                ->filter(fn ($b) => $b['due'] > 0);
            $who = $bills->first()->{$party};
            $between = fn (int $from, int $to) => round($open->filter(fn ($b) => $b['days'] >= $from && $b['days'] <= $to)->sum('due'), 2);

            return $open->isEmpty() ? null : [
                'id' => $who?->id,
                'name' => $who?->name ?? 'Guest bills',
                'phone' => $who?->phone,
                'bills' => $open->count(),
                'due' => round($open->sum('due'), 2),
                'oldest' => $open->min('day'),
                'days' => $open->max('days'),
                'up_to_30' => $between(PHP_INT_MIN, 30),
                'up_to_60' => $between(31, 60),
                'over_60' => $between(61, PHP_INT_MAX),
            ];
        })->filter()->sortBy([['days', 'desc'], ['due', 'desc']])->values();
    }
}
