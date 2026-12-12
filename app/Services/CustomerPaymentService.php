<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Order;
use App\Models\Payment;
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
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function outstanding(Customer $customer): float
    {
        return round($this->unpaidOrders($customer)->sum(fn (Order $o) => $this->due($o)), 2);
    }

    private function due(Order $order): float
    {
        return max(0, round((float) $order->net_amount - (float) $order->paid_amount, 2));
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
                    'note' => 'Payment received for Bill #'.$order->id.' ('.$mode.')',
                ]);

                $order->recalculatePaymentStatus();

                $remaining = round($remaining - $part, 2);
                $applied++;
            }

            return $applied;
        });
    }
}
