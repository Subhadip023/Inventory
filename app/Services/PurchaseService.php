<?php

namespace App\Services;

use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Shop;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PurchaseService
{
    /** A printed total this close to the lines is only rounding. */
    private const ROUNDING = 1.0;

    public function __construct(private StockService $stock)
    {
    }

    /**
     * Enter a supplier's bill: its stock goes into the batches.
     *
     * @param  array  $data  validated by StorePurchaseRequest
     *
     * @throws \DomainException with a message for the user; nothing is saved
     */
    public function record(Shop $shop, Supplier $supplier, User $by, array $data): Purchase
    {
        return DB::transaction(function () use ($shop, $supplier, $by, $data) {
            // Locked so a double click can't enter the same bill twice.
            Supplier::lockForUpdate()->findOrFail($supplier->id);
            $this->refuseDuplicate($supplier, $data['bill_no'], Carbon::parse($data['bill_date']));

            $lines = array_map(fn (array $i) => BillCalculator::line(
                (float) $i['rate'], (int) $i['quantity'], (float) $i['gst_rate'], (float) ($i['discount'] ?? 0), false
            ), $data['items']);
            $sum = fn (string $key) => round(array_sum(array_column($lines, $key)), 2);

            $other = round((float) ($data['other_amount'] ?? 0), 2);
            $exact = round($sum('total') + $other, 2);
            $net = round((float) $data['net_amount'], 2);
            if (round(abs($net - $exact), 2) > self::ROUNDING) {
                throw new \DomainException('The items add up to ₹'.number_format($exact, 2).' but you entered a bill total of ₹'.number_format($net, 2).'. Check the lines against the bill.');
            }

            $purchase = Purchase::create([
                'shop_id' => $shop->id,
                'supplier_id' => $supplier->id,
                'created_by' => $by->id,
                'bill_no' => $data['bill_no'],
                'bill_date' => $data['bill_date'],
                'discount_amount' => $sum('discount_amount'),
                'taxable_amount' => $sum('taxable_amount'),
                'tax_amount' => $sum('tax_amount'),
                'other_amount' => $other,
                'round_off' => round($net - $exact, 2),
                'net_amount' => $net,
                'note' => $data['note'] ?? null,
            ]);

            foreach ($data['items'] as $n => $item) {
                $this->receiveLine($purchase, $shop, $item, $lines[$n]);
            }

            if ((float) ($data['paid_amount'] ?? 0) > 0) {
                SupplierPayment::create([
                    'shop_id' => $shop->id,
                    'supplier_id' => $supplier->id,
                    'purchase_id' => $purchase->id,
                    'created_by' => $by->id,
                    'amount' => $data['paid_amount'],
                    'mode' => $data['payment_mode'] ?? 'cash',
                    'reference_no' => $data['payment_reference'] ?? null,
                    'paid_on' => $data['bill_date'],
                ]);
            }

            return $purchase;
        });
    }

    /**
     * Cancel a bill entered by mistake: its stock comes out again. Money paid
     * on it stays on the supplier's account.
     *
     * @throws \DomainException when some of its stock is already sold
     */
    public function cancel(Purchase $purchase, User $by, string $reason): void
    {
        DB::transaction(function () use ($purchase, $by, $reason) {
            $purchase = Purchase::with('items.product.universalProduct')->lockForUpdate()->findOrFail($purchase->id);
            if ($purchase->cancelled_at) {
                throw new \DomainException('This purchase bill is already cancelled.');
            }
            $purchase->items->each(fn (PurchaseItem $i) => $this->stock->takeOut(
                $i->batch_id, $i->units(), (float) $i->unit_cost, ($i->product?->universalProduct?->name ?? 'Item')." (batch {$i->batch_no})"
            ));
            $purchase->update(['cancelled_at' => now(), 'cancelled_by' => $by->id, 'cancel_reason' => $reason]);
        });
    }

    private function receiveLine(Purchase $purchase, Shop $shop, array $item, array $line): void
    {
        $quantity = (int) $item['quantity'];
        $free = (int) ($item['free_quantity'] ?? 0);
        // Without a GSTIN the GST paid can't be claimed back, so it is part of the cost.
        $spent = $shop->isGstRegistered() ? $line['taxable_amount'] : $line['total'];
        $unitCost = round($spent / ($quantity + $free), 2);

        $product = $this->stock->productFor($shop->id, (int) $item['universal_product_id'], (float) ($item['selling_price'] ?? $item['mrp']));
        $batch = $this->stock->receive($product, $item['batch_no'], $quantity + $free, [
            'expiry_date' => $item['expiry_date'],
            'purchase_price' => $unitCost,
            'mrp' => $item['mrp'],
            'selling_price' => $item['selling_price'] ?? null,
        ]);

        $purchase->items()->create([
            'product_id' => $product->id,
            'batch_id' => $batch->id,
            'batch_no' => $batch->batch_no,
            'expiry_date' => $item['expiry_date'],
            'quantity' => $quantity,
            'free_quantity' => $free,
            'rate' => $item['rate'],
            'mrp' => $item['mrp'],
            'discount' => $item['discount'] ?? 0,
            'gst_rate' => $item['gst_rate'],
            'discount_amount' => $line['discount_amount'],
            'taxable_amount' => $line['taxable_amount'],
            'tax_amount' => $line['tax_amount'],
            'total' => $line['total'],
            'unit_cost' => $unitCost,
        ]);
    }

    /** Suppliers start their numbers again each financial year (April to March). */
    private function refuseDuplicate(Supplier $supplier, string $billNo, Carbon $date): void
    {
        $start = Carbon::create($date->month >= 4 ? $date->year : $date->year - 1, 4, 1);
        $existing = $supplier->purchases()->notCancelled()
            ->whereRaw('LOWER(bill_no) = ?', [mb_strtolower($billNo)])
            ->whereDate('bill_date', '>=', $start->toDateString())
            ->whereDate('bill_date', '<', $start->copy()->addYear()->toDateString())
            ->first();

        if ($existing) {
            throw new \DomainException("Bill {$existing->bill_no} from {$supplier->name} is already entered, dated {$existing->bill_date->format('d M Y')}.");
        }
    }
}
