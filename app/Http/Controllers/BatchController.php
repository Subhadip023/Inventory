<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Product;
use App\Models\Shop;
use App\Services\StockService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BatchController extends Controller
{
    private function getCurrentShopId(): int
    {
        $shopId = session()->get('current_shop');
        if (!$shopId || !auth()->user()->belongsToShop((int) $shopId)) {
            abort(403, 'Unauthorized. No active store session selected.');
        }
        return (int) $shopId;
    }

    /** The shop, if this member may change its stock. */
    private function stockShopId(): int
    {
        $shopId = $this->getCurrentShopId();
        abort_unless(auth()->user()->canManageStock($shopId), 403, "You are not allowed to change this shop's stock.");

        return $shopId;
    }

    /** What the batch form needs to explain how a blank selling price is billed. */
    private function shopPricing(Shop $shop, bool $showCost): array
    {
        return [
            'is_wholesale' => $shop->isWholesale(),
            'gst_registered' => $shop->isGstRegistered(),
            'prices_from_cost' => $shop->pricesFromCost(),
            'formula_name' => $shop->activeFormula()?->name,
            'wholesale_margin' => $shop->wholesaleMargin(),
            // With the rate, this would give the cost away.
            'wholesale_markup' => $showCost ? $shop->wholesaleMarkup() : null,
        ];
    }

    /** A member who can't see the purchase price can't set it either: it stays as it is. */
    private function withoutHiddenCost(array $data, int $shopId): array
    {
        return auth()->user()->canSeeCost($shopId) ? $data : Arr::except($data, 'purchase_price');
    }

    public function index(Request $request)
    {
        $shopId = $this->getCurrentShopId();

        $query = Batch::with(['product.universalProduct.medicineCategory'])
            ->where('shop_id', $shopId);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('batch_no', 'like', "%{$search}%")
                  ->orWhereHas('product.universalProduct', function ($q2) use ($search) {
                      $q2->where('name', 'like', "%{$search}%")
                         ->orWhere('salt_composition', 'like', "%{$search}%");
                  });
            });
        }

        $batches = $query->orderBy('expiry_date', 'asc')->get();

        $shop = Shop::findOrFail($shopId);
        // The price each batch will really be billed at, so the page needs no formula of its own.
        $batches->each(function (Batch $b) use ($shop) {
            $gstRate = (float) ($b->product?->universalProduct?->gst_rate ?? 0);
            $price = $b->priceFor($shop, $b->product, $gstRate);
            $b->setAttribute('billed', $price + ['below_cost' => $b->isBelowCost($price['rate'], $shop, $gstRate)]);
        });

        $showCost = auth()->user()->canSeeCost($shopId);
        if (! $showCost) {
            $batches->each->makeHidden('purchase_price');
        }

        $products = Product::with('universalProduct')
            ->where('shop_id', $shopId)
            ->get();

        return Inertia::render('Batch/Index', [
            'batches'  => $batches,
            'products' => $products,
            'filters'  => $request->only(['search']),
            'shop'     => $this->shopPricing($shop, $showCost),
            'canManageStock' => auth()->user()->canManageStock($shopId),
            'showCost' => $showCost,
        ]);
    }

    public function store(Request $request, StockService $stock)
    {
        $shopId = $this->stockShopId();

        // The medicine is picked from the whole catalogue (universal_product_id);
        // product_id (a product the shop already has) is still accepted.
        $validated = $request->validate([
            'universal_product_id' => 'required_without:product_id|nullable|integer|exists:universal_products,id',
            'product_id'     => 'required_without:universal_product_id|nullable|integer|exists:products,id',
            'batch_no'       => 'required|string|max:100',
            'expiry_date'    => 'nullable|date',
            'quantity'       => 'required|integer|min:0',
            'purchase_price' => 'nullable|numeric|min:0',
            'mrp'            => 'nullable|numeric|min:0',
            'selling_price'  => 'nullable|numeric|min:0',
        ], [
            'universal_product_id.required_without' => 'Choose a medicine.',
        ]);

        $validated = $this->withoutHiddenCost($validated, $shopId);

        try {
            [$batch, $isNew] = DB::transaction(function () use ($validated, $shopId, $stock) {
                if (! empty($validated['universal_product_id'])) {
                    $product = $stock->productFor($shopId, (int) $validated['universal_product_id'],
                        (float) ($validated['selling_price'] ?? $validated['mrp'] ?? 0));
                } else {
                    // Verify product belongs to shop
                    $product = Product::where('id', $validated['product_id'])
                        ->where('shop_id', $shopId)
                        ->firstOrFail();
                }
                $isNew = $product->wasRecentlyCreated;

                return [$stock->receive($product, $validated['batch_no'], (int) $validated['quantity'],
                    collect($validated)->only(['expiry_date', 'purchase_price', 'mrp', 'selling_price'])->all())->setRelation('product', $product), $isNew];
            });
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['universal_product_id' => $e->getMessage()]);
        }

        return redirect()->back()->with('success', match (true) {
            $isNew => "{$batch->product->universalProduct->name} added to your products with this stock batch.",
            ! $batch->wasRecentlyCreated => "Added to batch {$batch->batch_no}: it now has {$batch->quantity}.",
            default => 'Stock batch added successfully.',
        });
    }

    public function update(Request $request, Batch $batch)
    {
        $shopId = $this->stockShopId();

        if ((int) $batch->shop_id !== $shopId) {
            abort(403, 'Unauthorized access to store batch.');
        }

        $validated = $request->validate([
            'batch_no'       => 'required|string|max:100',
            'expiry_date'    => 'nullable|date',
            'quantity'       => 'required|integer|min:0',
            'purchase_price' => 'nullable|numeric|min:0',
            'mrp'            => 'nullable|numeric|min:0',
            'selling_price'  => 'nullable|numeric|min:0',
        ]);

        $batch->update($this->withoutHiddenCost($validated, $shopId));

        return redirect()->back()->with('success', 'Stock batch updated successfully.');
    }

    public function destroy(Batch $batch)
    {
        $shopId = $this->stockShopId();

        if ((int) $batch->shop_id !== $shopId) {
            abort(403, 'Unauthorized access to store batch.');
        }

        $batch->delete();

        return redirect()->back()->with('success', 'Stock batch deleted successfully.');
    }
}
