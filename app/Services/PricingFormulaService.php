<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\PricingFormula;
use App\Models\PricingFormulaChange;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;

/** Saves a shop's pricing formulas with their history, and previews their effect. */
class PricingFormulaService
{
    /** Rows sent to the preview; the counts always cover every batch. */
    private const PREVIEW_ROWS = 100;

    public function save(Shop $shop, array $data, ?PricingFormula $formula = null): PricingFormula
    {
        return DB::transaction(function () use ($shop, $data, $formula) {
            $action = $formula ? 'edited' : 'added';
            $formula ??= new PricingFormula(['shop_id' => $shop->id]);
            $formula->fill($data)->save();
            $this->record($formula, $action);

            return $formula;
        });
    }

    public function delete(PricingFormula $formula): void
    {
        DB::transaction(function () use ($formula) {
            $formula->delete();
            $this->record($formula, 'deleted');
        });
    }

    public function activate(Shop $shop, PricingFormula $formula): void
    {
        DB::transaction(function () use ($shop, $formula) {
            $this->clearActive($shop);
            $formula->update(['is_active' => true]);
            $shop->update(['wholesale_pricing' => Shop::PRICING_CUSTOM_FORMULA]);
            $this->record($formula, 'started');
        });
    }

    /** Back to MRP less margin (in a retail shop, back to MRP). */
    public function deactivate(Shop $shop): void
    {
        DB::transaction(function () use ($shop) {
            $formula = $shop->activeFormula();
            $this->clearActive($shop);
            if ($formula) {
                $shop->update(['wholesale_pricing' => Shop::PRICING_MRP_LESS_MARGIN]);
                $this->record($formula, 'stopped');
            }
        });
    }

    /**
     * What each sellable batch without a typed rate costs the buyer now, and
     * what it would cost with this formula. Problems come first.
     */
    public function preview(Shop $shop, string $expression): array
    {
        $trial = clone $shop;
        $trial->wholesale_pricing = Shop::PRICING_CUSTOM_FORMULA;
        $trial->setRelation('formula', new PricingFormula(['expression' => $expression]));

        $rows = Batch::with('product.universalProduct')
            ->where('shop_id', $shop->id)
            ->where(fn ($q) => $q->whereNull('selling_price')->orWhere('selling_price', '<=', 0))
            ->inStock()->notExpired()->get()
            ->map(function (Batch $b) use ($shop, $trial) {
                $item = $b->product?->universalProduct;
                $gst = (float) ($item?->gst_rate ?? 0);
                $old = $b->priceFor($shop, $b->product, $gst)['rate'];
                $new = $b->priceFor($trial, $b->product, $gst);

                return [
                    'id' => $b->id,
                    'name' => $item?->name ?? 'Product #'.$b->product_id,
                    'batch_no' => $b->batch_no,
                    'cost' => $b->purchase_price !== null ? (float) $b->purchase_price : null,
                    'mrp' => $b->mrp !== null ? (float) $b->mrp : null,
                    'old' => $old,
                    'new' => $new['rate'],
                    'changed' => $old !== $new['rate'],
                    'below_cost' => $b->isBelowCost($new['rate'], $shop, $gst),
                    'fallback' => $new['source'] !== 'custom_formula',
                ];
            });

        return [
            'total' => $rows->count(),
            'changed' => $rows->where('changed', true)->count(),
            'below_cost' => $rows->where('below_cost', true)->count(),
            'fallback' => $rows->where('fallback', true)->count(),
            'rows' => $rows->sortByDesc(fn ($r) => [$r['below_cost'], $r['fallback'], $r['changed']])
                ->take(self::PREVIEW_ROWS)->values(),
        ];
    }

    private function clearActive(Shop $shop): void
    {
        $shop->pricingFormulas()->where('is_active', true)->update(['is_active' => false]);
    }

    private function record(PricingFormula $formula, string $action): void
    {
        PricingFormulaChange::create([
            'shop_id' => $formula->shop_id, 'user_id' => auth()->id(), 'action' => $action,
            'name' => $formula->name, 'expression' => $formula->expression,
        ]);
    }
}
