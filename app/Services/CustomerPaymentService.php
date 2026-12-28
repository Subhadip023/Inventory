<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Order;
use App\Models\Payment;
use App\Support\OrderFilters;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CustomerPaymentService
{
    /**
     * Unpaid or partly paid bills of the customer, oldest first.
     */
    public function unpaidOrders(Customer $customer): Collection
    {
        return $this->unpaidQuery($customer)->get();
    }

    private function unpaidQuery(Customer $customer)
    {
        return Order::where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->id)
            ->notCancelled()
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function outstanding(Customer $customer): float
    {
        return round($this->unpaidOrders($customer)->sum(fn (Order $o) => $this->due($o)), 2);
    }

    /** What the customer owes on earlier bills, to keep on a new one. Null when nothing. */
    public function duesForBill(Customer $customer): ?array
    {
        return $this->unpaidOrders($customer)->filter(fn (Order $o) => $this->due($o) > 0)->map(fn (Order $o) => [
            'id' => $o->id,
            'number' => $o->bill_no,
            'date' => OrderFilters::dayOf($o->created_at),
            'due' => $this->due($o),
        ])->values()->all() ?: null;
    }

    private function due(Order $order): float
    {
        return $order->due();
    }

    /**
     * Settle open bills, oldest first, from money the customer already has with
     * the shop. The balance already counts that money, so no payment or ledger
     * entry is made: this only stops a covered bill from showing as unpaid.
     *
     * Bills that were never entered in the ledger are ignored on both sides.
     * Otherwise what is owed on them would look like an advance and be wiped.
     */
    public function applyAdvance(Customer $customer): void
    {
        DB::transaction(function () use ($customer) {
            $inLedger = $customer->ledgerEntries()->where('type', 'sale')->whereNotNull('order_id')->pluck('order_id');
            $orders = $this->unpaidQuery($customer)->whereIn('id', $inLedger)->lockForUpdate()->get();
            // Cancelling puts a bill's entries right, so those count too.
            $cancelled = $customer->orders()->whereNotNull('cancelled_at')->pluck('id');
            $balance = round((float) $customer->ledgerEntries()
                ->where(fn ($q) => $q->whereNull('order_id')->orWhereIn('order_id', $inLedger->merge($cancelled)))
                ->sum('amount'), 2);
            // Whatever the open bills add up to beyond the balance is covered by an advance.
            $advance = round($orders->sum(fn (Order $o) => $this->due($o)) - $balance, 2);

            foreach ($orders as $order) {
                $part = min($advance, $this->due($order));
                if ($part <= 0) {
                    break;
                }
                $order->update(['advance_used' => round((float) $order->advance_used + $part, 2)]);
                $order->recalculatePaymentStatus();
                $advance = round($advance - $part, 2);
            }
        });
    }

    /**
     * Receive a payment against the customer's balance. It is applied to
     * unpaid bills oldest first; each part is stored as a payment on that bill
     * and as a ledger entry, so bill statuses and the ledger stay in step.
     *
     * @return int number of bills the payment was applied to
     *
     * @throws \RuntimeException when the amount exceeds what is owed
     */
    public function receive(Customer $customer, float $amount, string $mode, ?string $reference): int
    {
        return DB::transaction(function () use ($customer, $amount, $mode, $reference) {
            $orders = $this->unpaidQuery($customer)->lockForUpdate()->get();

            $amount = round($amount, 2);
            $owed = round($orders->sum(fn (Order $o) => $this->due($o)), 2);

            if ($owed <= 0) {
                throw new \RuntimeException('This customer has no unpaid bills.');
            }
            if ($amount > $owed) {
                throw new \RuntimeException('Payment of ₹'.number_format($amount, 2).' is more than the ₹'.number_format($owed, 2).' owed.');
            }

            $remaining = $amount;
            $applied = 0;

            foreach ($orders as $order) {
                if ($remaining <= 0) {
                    break;
                }
                $part = min($remaining, $this->due($order));
                if ($part <= 0) {
                    continue;
                }

                Payment::create([
                    'shop_id' => $customer->shop_id,
                    'order_id' => $order->id,
                    'customer_id' => $customer->id,
                    'amount' => $part,
                    'mode' => $mode,
                    'reference_no' => $reference,
                ]);

                CustomerLedger::create([
                    'shop_id' => $customer->shop_id,
                    'customer_id' => $customer->id,
                    'order_id' => $order->id,
                    'type' => 'payment',
                    'amount' => -1 * $part,
                    'note' => 'Payment received for Bill '.$order->bill_no.' ('.$mode.')',
                ]);

                $order->recalculatePaymentStatus();

                $remaining = round($remaining - $part, 2);
                $applied++;
            }

            return $applied;
        });
    }
}
