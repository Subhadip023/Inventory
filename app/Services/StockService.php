<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Product;
use App\Models\UniversalProduct;

/**
 * Stock coming in, whether typed on Stock / Batches or from a purchase bill.
 * Call inside a transaction.
 */
class StockService
{
    /**
     * The shop's product for a catalogue medicine, added if the shop has none.
     * $price is the fallback billing price of a new one.
     *
     * @throws \DomainException when the shop can't choose it, or its manufacturer stopped selling
     */
    public function productFor(int $shopId, int $universalProductId, float $price): Product
    {
        $item = UniversalProduct::with('manufacturerRef')->availableTo($shopId)->find($universalProductId);
        if (! $item) {
            throw new \DomainException("This medicine isn't in your list. Choose it again.");
        }
        $product = Product::where('shop_id', $shopId)->where('universal_product_id', $item->id)->first();

        if (! $product) {
            // New to this shop: a manufacturer that stopped selling can't be stocked.
            if ($item->manufacturerRef && ! $item->manufacturerRef->is_active) {
                throw new \DomainException("{$item->manufacturerRef->name} products are no longer available.");
            }
            $product = Product::forShop($shopId, $item, $price);
        }

        return $product->setRelation('universalProduct', $item);
    }

    /**
     * Put units into a batch. One the shop already has gets them on top of what
     * is left, at the average cost; details left blank stay as they were.
     *
     * @param  array{expiry_date?: ?string, purchase_price?: mixed, mrp?: mixed, selling_price?: mixed}  $details
     *
     * @throws \DomainException when the batch on the shelf has another expiry date or MRP
     */
    public function receive(Product $product, string $batchNo, int $units, array $details): Batch
    {
        $batchNo = trim($batchNo);
        $details = array_filter($details, fn ($v) => $v !== null && $v !== '');
        // Deleted ones too: the batch number stays taken.
        $batch = Batch::withTrashed()->where('product_id', $product->id)
            ->whereRaw('LOWER(batch_no) = ?', [mb_strtolower($batchNo)])
            ->lockForUpdate()
            ->first();

        if (! $batch) {
            return Batch::create($details + [
                'shop_id' => $product->shop_id, 'product_id' => $product->id, 'batch_no' => $batchNo, 'quantity' => $units,
            ]);
        }

        if ($batch->trashed()) {
            // Back with only what came in now, not the stock it had when it was deleted.
            $batch->restore();
            $batch->quantity = 0;
        }

        $left = (int) $batch->quantity;
        if ($left > 0) {
            $this->refuseMismatch($batch, $product, $details);
            if (isset($details['purchase_price']) && $batch->purchase_price !== null && $units > 0) {
                $details['purchase_price'] = round(
                    ($left * (float) $batch->purchase_price + $units * (float) $details['purchase_price']) / ($left + $units), 2);
            }
        }
        $batch->fill($details + ['quantity' => $left + $units])->save();

        return $batch;
    }

    /**
     * Take units of a cancelled purchase out again.
     *
     * @throws \DomainException when some of them are already gone
     */
    public function takeOut(?int $batchId, int $units, float $unitCost, string $label): void
    {
        $batch = $batchId ? Batch::lockForUpdate()->find($batchId) : null;
        $left = (int) $batch?->quantity;
        if ($left < $units) {
            throw new \DomainException("{$label}: {$units} came in on this bill but only {$left} are left, so the bill can't be cancelled.");
        }

        $remaining = $left - $units;
        $batch->quantity = $remaining;
        // Undo the averaging that receive() did.
        $value = $left * (float) $batch->purchase_price - $units * $unitCost;
        if ($remaining > 0 && $value > 0) {
            $batch->purchase_price = round($value / $remaining, 2);
        }
        $batch->save();
    }

    /** One batch has one expiry date and one MRP, so a difference is a typing mistake or a wrong batch number. */
    private function refuseMismatch(Batch $batch, Product $product, array $details): void
    {
        $name = $product->universalProduct?->name ?? "Product #{$product->id}";
        $expiry = $batch->expiry_date?->toDateString();

        if ($expiry && isset($details['expiry_date']) && substr((string) $details['expiry_date'], 0, 10) !== $expiry) {
            throw new \DomainException("{$name}, batch {$batch->batch_no}: your stock of it expires on {$batch->expiry_date->format('d M Y')}. Check the batch number and expiry date.");
        }
        if ($batch->mrp !== null && isset($details['mrp']) && abs((float) $batch->mrp - (float) $details['mrp']) >= 0.01) {
            throw new \DomainException("{$name}, batch {$batch->batch_no}: your stock of it has MRP ₹".number_format((float) $batch->mrp, 2).'. Check the batch number and MRP.');
        }
    }
}
