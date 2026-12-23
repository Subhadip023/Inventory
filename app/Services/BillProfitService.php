<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Profit on bills: what the goods sold for after discount and without GST,
 * less what they cost. The rupee round-off is left out.
 *
 * Bills made before costs were stored use the batch's current purchase price
 * and are marked "estimated". When a cost is not known at all, or the bill
 * predates per-line amounts, profit is null rather than a guess.
 */
class BillProfitService
{
    /** Whether a line sells for less than it cost. False when the cost is not known. */
    public static function losesMoney(float $taxableAmount, int $quantity, ?float $unitCost): bool
    {
        return $unitCost !== null && $taxableAmount < round($unitCost * $quantity, 2);
    }

    /**
     * Profit for each of a shop's bills, keyed by order id, with the items that
     * came back taken off. Cancelled bills are left out.
     *
     * @param  ?Builder  $orders  only these orders
     * @return Collection<int, array{sales: float, cost: float, profit: ?float, margin: ?float, estimated: bool}>
     */
    public function forShop(int $shopId, ?Builder $orders = null): Collection
    {
        $returned = $this->returned(OrderReturn::where('shop_id', $shopId)
            ->when($orders, fn ($q) => $q->whereIn('order_id', $orders->clone()->reorder()->select('id'))));

        return $this->sold($shopId, $orders)->map(fn ($r, $id) => $returned->has($id) ? self::figures(
            $r['sales'] - $returned[$id]['sales'], $r['cost'] - $returned[$id]['cost'], $r['profit'] !== null, $r['estimated']
        ) : $r);
    }

    /**
     * What came back in these returns, per bill. Goods that can't be sold again
     * give no cost back: that is the shop's loss.
     *
     * @return Collection<int, array{sales: float, cost: float}>
     */
    private function returned(Builder $returns): Collection
    {
        return DB::table('order_return_items as r')
            ->join('order_returns as n', 'n.id', '=', 'r.order_return_id')
            ->join('order_items as i', 'i.id', '=', 'r.order_item_id')
            ->leftJoin('batches as b', 'b.id', '=', 'i.batch_id')
            ->whereIn('r.order_return_id', $returns->clone()->select('id')->toBase())
            ->groupBy('n.order_id')
            ->selectRaw('n.order_id,
                SUM(r.taxable_amount) as sales,
                SUM(CASE WHEN r.restock THEN ROUND(r.quantity * COALESCE(i.cost_price, b.purchase_price, 0), 2) ELSE 0 END) as cost')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->order_id => ['sales' => (float) $r->sales, 'cost' => (float) $r->cost]]);
    }

    /** The bills as they were sold, before any returns. */
    private function sold(int $shopId, ?Builder $orders = null): Collection
    {
        return DB::table('order_items as i')
            ->join('orders as o', 'o.id', '=', 'i.order_id')
            ->leftJoin('batches as b', 'b.id', '=', 'i.batch_id')
            ->where('o.shop_id', $shopId)
            ->whereNull('o.cancelled_at')
            ->when($orders, fn ($q) => $q->whereIn('i.order_id', $orders->clone()->reorder()->select('id')->toBase()))
            ->groupBy('i.order_id')
            ->selectRaw('i.order_id,
                SUM(i.taxable_amount) as sales,
                SUM(ROUND(i.quantity * COALESCE(i.cost_price, b.purchase_price, 0), 2)) as cost,
                SUM(CASE WHEN COALESCE(i.cost_price, b.purchase_price) IS NULL OR i.total = 0 THEN 1 ELSE 0 END) as unknown_lines,
                SUM(CASE WHEN i.cost_price IS NULL THEN 1 ELSE 0 END) as estimated_lines')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->order_id => self::figures(
                (float) $r->sales, (float) $r->cost, $r->unknown_lines == 0, $r->estimated_lines > 0
            )]);
    }

    /**
     * One bill: the total, and each line keyed by order item id.
     *
     * @return array{total: array, items: array<int, array>}
     */
    public function forOrder(Order $order): array
    {
        $order->loadMissing(['orderItems.batch', 'orderItems.returnItems']);

        $items = $order->orderItems->mapWithKeys(function (OrderItem $item) {
            $cost = $item->cost_price ?? $item->batch?->purchase_price;
            $kept = $item->quantity - $item->returnItems->where('restock', true)->sum('quantity');

            return [$item->id => self::figures(
                (float) $item->taxable_amount - $item->returnItems->sum(fn ($r) => (float) $r->taxable_amount),
                round((float) $cost * $kept, 2),
                $cost !== null && (float) $item->total > 0,
                $item->cost_price === null,
            )];
        });

        return [
            'total' => self::figures(
                $items->sum('sales'),
                $items->sum('cost'),
                $items->isNotEmpty() && $items->every(fn ($i) => $i['profit'] !== null),
                $items->contains('estimated', true),
            ),
            'items' => $items->all(),
        ];
    }

    /**
     * Profit on a set of a shop's bills. Cancelled bills don't count. Bills whose
     * profit is not known are counted in "left_out", not in the figures.
     *
     * @param  Builder  $returns  returns to take off, whichever bills they are on
     */
    public function summary(int $shopId, Builder $orders, Builder $returns): array
    {
        $bills = $orders->clone()->notCancelled()->count();
        $isKnown = fn ($r) => $r['profit'] !== null;
        $known = $this->sold($shopId, $orders)->filter($isKnown);

        // A bill left out when it was sold is left out when it comes back too.
        $returned = $this->returned($returns);
        $returned = $returned->isEmpty() ? $returned
            : $returned->intersectByKeys($this->sold($shopId, Order::whereIn('id', $returned->keys()))->filter($isKnown));

        return self::figures($known->sum('sales') - $returned->sum('sales'), $known->sum('cost') - $returned->sum('cost'), true, $known->contains('estimated', true))
            + ['bills' => $bills, 'left_out' => $bills - $known->count()];
    }

    private static function figures(float $sales, float $cost, bool $known, bool $estimated): array
    {
        $profit = $known ? round($sales - $cost, 2) : null;

        return [
            'sales' => round($sales, 2),
            'cost' => round($cost, 2),
            'profit' => $profit,
            'margin' => $profit !== null && $sales > 0 ? round($profit / $sales * 100, 1) : null,
            'estimated' => $known && $estimated,
        ];
    }
}
