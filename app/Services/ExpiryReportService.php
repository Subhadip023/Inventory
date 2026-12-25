<?php

namespace App\Services;

use App\Models\Batch;
use Illuminate\Support\Collection;

/**
 * Expiry figures for a shop's in-stock batches. Only batches with quantity > 0
 * are counted: an expired batch with no stock left needs no action.
 */
class ExpiryReportService
{
    private function base(int $shopId)
    {
        return Batch::where('shop_id', $shopId)->inStock();
    }

    /**
     * Per-bucket totals: batches, units, value at purchase price (left out
     * without $showCost) and at MRP.
     *
     * @return array<string, array{batches:int, units:int, cost_value?:float, mrp_value:float}>
     */
    public function summary(int $shopId, bool $showCost = true): array
    {
        $summary = [];
        foreach (array_keys(Batch::EXPIRY_BUCKETS) as $bucket) {
            $row = $this->base($shopId)
                ->inExpiryBucket($bucket)
                ->selectRaw('COUNT(*) as batches, COALESCE(SUM(quantity), 0) as units,
                    COALESCE(SUM(quantity * COALESCE(purchase_price, 0)), 0) as cost_value,
                    COALESCE(SUM(quantity * COALESCE(mrp, 0)), 0) as mrp_value')
                ->toBase()
                ->first();

            $summary[$bucket] = [
                'batches' => (int) $row->batches,
                'units' => (int) $row->units,
                'mrp_value' => round((float) $row->mrp_value, 2),
            ] + ($showCost ? ['cost_value' => round((float) $row->cost_value, 2)] : []);
        }

        return $summary;
    }

    /** In-stock batches with no expiry date entered (cannot be tracked). */
    public function missingExpiryCount(int $shopId): int
    {
        return $this->base($shopId)->whereNull('expiry_date')->count();
    }

    /** Expired + expiring within 30 days: the number shown on the sidebar. */
    public function attentionCount(int $shopId): int
    {
        return $this->base($shopId)->needsExpiryAttention()->count();
    }

    /**
     * Batch rows for a bucket (or all buckets up to 90 days when null),
     * soonest expiry first.
     */
    public function batches(int $shopId, ?string $bucket = null, ?string $search = null, ?int $limit = null, bool $showCost = true): Collection
    {
        $query = $this->base($shopId)
            ->with('product.universalProduct')
            ->when($bucket, fn ($q) => $q->inExpiryBucket($bucket), function ($q) {
                $q->whereNotNull('expiry_date')
                    ->whereDate('expiry_date', '<=', Batch::today()->addDays(Batch::EXPIRY_BUCKETS['90'][1])->toDateString());
            })
            ->when($search, function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('batch_no', 'like', "%{$search}%")
                        ->orWhereHas('product.universalProduct', fn ($p) => $p
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('manufacturer', 'like', "%{$search}%"));
                });
            })
            ->orderBy('expiry_date')
            ->orderBy('id')
            ->when($limit, fn ($q) => $q->limit($limit));

        return $query->get()->map(function (Batch $b) use ($showCost) {
            $up = optional($b->product)->universalProduct;

            return [
                'id' => $b->id,
                'product' => $up->name ?? ('Product #'.$b->product_id),
                'manufacturer' => $up->manufacturer ?? null,
                'batch_no' => $b->batch_no,
                'expiry_date' => $b->expiry_date?->toDateString(),
                'days_left' => $b->daysToExpiry(),
                'quantity' => $b->quantity,
                'mrp' => $b->mrp !== null ? (float) $b->mrp : null,
            ] + ($showCost ? [
                'purchase_price' => $b->purchase_price !== null ? (float) $b->purchase_price : null,
                'cost_value' => round($b->quantity * (float) $b->purchase_price, 2),
            ] : []);
        });
    }
}
