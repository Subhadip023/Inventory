<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A customer brings back some or all items of a bill, for the price they were
 * billed at. The value first comes off what is still due on the bill; money
 * beyond that is refunded or kept on the customer's account.
 */
class OrderReturnService
{
    public function __construct(private CustomerPaymentService $payments)
    {
    }

    /**
     * Lines of the bill with how many already came back. "total" is what the
     * whole line was billed at.
     *
     * @return Collection<int, array{id: int, sold: int, returned: int, gross: float, discount: float, taxable: float, tax: float, total: float}>
     */
    public function lines(Order $order): Collection
    {
        $returned = OrderReturnItem::whereIn('order_item_id', $order->orderItems->pluck('id'))
            ->groupBy('order_item_id')->selectRaw('order_item_id, SUM(quantity) as quantity')->pluck('quantity', 'order_item_id');

        return $order->orderItems->toBase()->mapWithKeys(function (OrderItem $item) use ($order, $returned) {
            $gross = round((float) $item->price * $item->quantity, 2);
            [$discount, $taxable, $total] = [(float) $item->discount_amount, (float) $item->taxable_amount, (float) $item->total];
            if ($total == 0 && $gross > 0) {
                // Bills older than per-line amounts: the line's share of the bill.
                $total = (float) $order->grand_total > 0 ? round((float) $order->net_amount * $gross / (float) $order->grand_total, 2) : $gross;
                [$discount, $taxable] = [max(0, round($gross - $total, 2)), $total];
            }

            return [$item->id => [
                'id' => $item->id,
                'sold' => (int) $item->quantity,
                'returned' => (int) ($returned[$item->id] ?? 0),
                'gross' => $gross,
                'discount' => $discount,
                'taxable' => $taxable,
                'tax' => round($total - $taxable, 2),
                'total' => $total,
            ]];
        });
    }

    /**
     * @param  array<int, array{order_item_id: int, quantity: int, restock: bool}>  $items
     * @param  ?string  $paidAction  'refund' or 'advance'; needed when money is left over
     * @return array{0: OrderReturn, 1: int} the return, and units that could not go back to stock because their batch is gone
     *
     * @throws \RuntimeException when the items can't be returned this way
     */
    public function process(Order $order, User $by, array $items, string $reason, ?string $paidAction = null, ?string $refundMode = null): array
    {
        return DB::transaction(function () use ($order, $by, $items, $reason, $paidAction, $refundMode) {
            // Locked so two clicks can't return the same items twice.
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->isCancelled()) {
                throw new \RuntimeException("Bill {$order->bill_no} is cancelled, so nothing can be returned on it.");
            }
            $customer = $order->customer_id ? Customer::lockForUpdate()->find($order->customer_id) : null;

            [$rows, $everything] = $this->price($order, $items);
            $sum = fn (string $key) => round(array_sum(array_column($rows, $key)), 2);
            $exact = $sum('total');
            // Whole rupees, like bills. The last return gives back whatever is
            // left, so a fully returned bill always ends at exactly zero.
            $left = round((float) $order->net_amount - (float) $order->returned_amount, 2);
            $net = $everything ? $left : min(round($exact), $left);

            $owedAfter = round($left - $net, 2);
            $extra = max(0, round((float) $order->paid_amount - $owedAfter, 2));
            if ($extra > 0 && !in_array($paidAction, ['refund', 'advance'], true)) {
                throw new \RuntimeException('Choose what happens to the ₹'.number_format($extra, 2).' the customer gets back.');
            }
            if ($extra > 0 && $paidAction === 'advance' && !$customer) {
                throw new \RuntimeException('A guest has no customer account to keep money on. Refund it.');
            }
            $refund = $paidAction === 'refund' ? $extra : 0.0;
            $kept = round($extra - $refund, 2);

            // Locked so two returns at once don't take the same number.
            Shop::lockForUpdate()->findOrFail($order->shop_id);
            $return = OrderReturn::create([
                'shop_id' => $order->shop_id,
                'order_id' => $order->id,
                'created_by' => $by->id,
                'number' => (int) OrderReturn::where('shop_id', $order->shop_id)->lockForUpdate()->max('number') + 1,
                'reason' => $reason,
                'grand_total' => $sum('gross'),
                'discount_amount' => $sum('discount_amount'),
                'taxable_amount' => $sum('taxable_amount'),
                'tax_amount' => $sum('tax_amount'),
                'round_off' => round($net - $exact, 2),
                'net_amount' => $net,
                'refund_amount' => $refund,
                'refund_mode' => $refund > 0 ? ($refundMode ?? 'cash') : null,
                'kept_amount' => $kept,
            ]);
            $return->items()->createMany($rows);

            $lost = 0;
            foreach ($rows as $row) {
                if ($row['restock'] && !Batch::putBack($order->orderItems->find($row['order_item_id'])->batch_id, $row['quantity'])) {
                    $lost += $row['quantity'];
                }
            }

            $order->update(['returned_amount' => round((float) $order->returned_amount + $net, 2)]);
            $order->recalculatePaymentStatus();

            if ($customer) {
                $this->enterInLedger($order, $return);
                // Money kept on the account pays the customer's other open bills first.
                $this->payments->applyAdvance($customer);
            }

            return [$return, $lost];
        });
    }

    /**
     * What each returned item is worth.
     *
     * @return array{0: array<int, array>, 1: bool} the rows, and whether nothing of the bill is left after this
     */
    private function price(Order $order, array $items): array
    {
        $order->load('orderItems.product.universalProduct');
        $lines = $this->lines($order);
        $rows = [];

        foreach ($items as $wanted) {
            $id = (int) $wanted['order_item_id'];
            $quantity = (int) $wanted['quantity'];
            $line = $lines->get($id);
            if (!$line) {
                throw new \RuntimeException('One of these items is not on this bill.');
            }
            $available = $line['sold'] - $line['returned'];
            if ($quantity < 1 || $quantity > $available) {
                $name = $order->orderItems->find($id)->product?->universalProduct?->name ?? "item #{$id}";
                throw new \RuntimeException("{$name}: {$quantity} can't be returned, {$available} left on this bill.");
            }

            // Share of the line up to now, less what earlier returns took. That
            // way paise lost in rounding never add up over several returns.
            $share = fn (string $key) => round(
                round($line[$key] * ($line['returned'] + $quantity) / $line['sold'], 2) - round($line[$key] * $line['returned'] / $line['sold'], 2), 2
            );
            $rows[] = [
                'order_item_id' => $id,
                'quantity' => $quantity,
                'restock' => (bool) $wanted['restock'],
                'gross' => $share('gross'),
                'discount_amount' => $share('discount'),
                'taxable_amount' => $share('taxable'),
                'tax_amount' => round($share('total') - $share('taxable'), 2),
                'total' => $share('total'),
            ];
        }

        $leftOver = $lines->sum(fn ($l) => $l['sold'] - $l['returned']) - array_sum(array_column($rows, 'quantity'));

        return [$rows, $leftOver === 0];
    }

    private function enterInLedger(Order $order, OrderReturn $return): void
    {
        $name = "{$return->label}, Bill {$order->bill_no}";

        // An old bill that was never charged to the account gets no credit for
        // what was still due on it, only for money the shop now holds.
        if (!$order->ledgerEntries()->where('type', 'sale')->exists()) {
            $this->adjust($order, -1 * (float) $return->kept_amount, "Money kept from return {$name}", false);

            return;
        }

        $this->adjust($order, -1 * (float) $return->net_amount, "Items returned: {$name}");
        $this->adjust($order, (float) $return->refund_amount, "Refund for return {$name} ({$return->refund_mode})");
    }

    private function adjust(Order $order, float $amount, string $note, bool $onBill = true): void
    {
        if (round($amount, 2) == 0) {
            return;
        }
        CustomerLedger::create([
            'shop_id' => $order->shop_id,
            'customer_id' => $order->customer_id,
            'order_id' => $onBill ? $order->id : null,
            'type' => 'adjustment',
            'amount' => round($amount, 2),
            'note' => $note,
        ]);
    }
}
