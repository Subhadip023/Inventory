<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrderCancellationService
{
    public function __construct(private CustomerPaymentService $payments, private OrderBookService $orderBook)
    {
    }

    /**
     * Cancel a bill: stock goes back to its batches, the amount comes off the
     * customer's balance, and money already paid is refunded or kept as an
     * advance. The bill, its items and its payments stay on record.
     *
     * @param  ?string  $paidAction  'refund' or 'advance'; needed when something was paid
     * @return int units that could not be put back because their batch is gone
     *
     * @throws \RuntimeException when the bill can't be cancelled this way
     */
    public function cancel(Order $order, User $by, string $reason, ?string $paidAction = null, ?string $refundMode = null): int
    {
        return DB::transaction(function () use ($order, $by, $reason, $paidAction, $refundMode) {
            // Locked so two clicks can't put the stock back twice.
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->isCancelled()) {
                throw new \RuntimeException("Bill {$order->bill_no} is already cancelled.");
            }
            if ($order->returns()->exists()) {
                throw new \RuntimeException("Bill {$order->bill_no} has returned items. Return the remaining items instead of cancelling it.");
            }

            $customer = $order->customer_id ? Customer::lockForUpdate()->find($order->customer_id) : null;
            $paid = round((float) $order->paid_amount, 2);
            $refund = 0.0;
            if ($paid > 0) {
                if (!in_array($paidAction, ['refund', 'advance'], true)) {
                    throw new \RuntimeException('Choose what happens to the ₹'.number_format($paid, 2).' already paid.');
                }
                if ($paidAction === 'advance' && !$customer) {
                    throw new \RuntimeException('A guest bill has no customer account to keep an advance on. Refund the money.');
                }
                $refund = $paidAction === 'refund' ? $paid : 0.0;
            }

            $notReturned = $this->returnStock($order);

            if ($customer) {
                // Leave only the money that came in for this bill. For a normal bill
                // that takes off its full amount; an old bill that was never
                // entered in the ledger has nothing to take off.
                $received = round($paid - (float) $order->advance_used, 2);
                $inLedger = round((float) $order->ledgerEntries()->sum('amount'), 2);
                $this->adjust($order, -1 * $received - $inLedger, "Bill {$order->bill_no} cancelled: {$reason}");
                if ($refund > 0) {
                    $this->adjust($order, $refund, "Refund for cancelled Bill {$order->bill_no} (".($refundMode ?? 'cash').')');
                }
            }

            $order->update([
                'status' => 'Cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $by->id,
                'cancel_reason' => $reason,
                'refund_amount' => $refund,
                'refund_mode' => $refund > 0 ? ($refundMode ?? 'cash') : null,
            ]);

            // The customer is waiting for these goods again.
            if ($order->customerRequest) {
                $this->orderBook->refresh($order->customerRequest);
            }

            // Money kept as an advance pays the customer's other open bills first.
            if ($customer) {
                $this->payments->applyAdvance($customer);
            }

            return $notReturned;
        });
    }

    private function returnStock(Order $order): int
    {
        $notReturned = 0;
        foreach ($order->orderItems as $item) {
            if (!Batch::putBack($item->batch_id, $item->quantity)) {
                $notReturned += $item->quantity;
            }
        }

        return $notReturned;
    }

    private function adjust(Order $order, float $amount, string $note): void
    {
        if (round($amount, 2) == 0) {
            return;
        }
        CustomerLedger::create([
            'shop_id' => $order->shop_id,
            'customer_id' => $order->customer_id,
            'order_id' => $order->id,
            'type' => 'adjustment',
            'amount' => round($amount, 2),
            'note' => $note,
        ]);
    }
}
