<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Product;
use App\Models\Shop;
use App\Models\UniversalProduct;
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

    /** What the batch form needs to explain how a blank selling price is billed. */
    private function shopPricing(Shop $shop): array
    {
        return [
            'is_wholesale' => $shop->isWholesale(),
            'gst_registered' => $shop->isGstRegistered(),
            'prices_from_cost' => $shop->pricesFromCost(),
            'formula_name' => $shop->activeFormula()?->name,
            'wholesale_margin' => $shop->wholesaleMargin(),
            'wholesale_markup' => $shop->wholesaleMarkup(),
        ];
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
        if ($shop->isWholesale()) {
            // The rate each batch will really be billed at, so the page needs no formula of its own.
            $batches->each(function (Batch $b) use ($shop) {
                $price = $b->priceFor($shop, $b->product, (float) ($b->product?->universalProduct?->gst_rate ?? 0));
                $b->setAttribute('wholesale', $price + ['below_cost' => $b->isBelowCost($price['rate'])]);
            });
        }

        $products = Product::with('universalProduct')
            ->where('shop_id', $shopId)
            ->get();

        return Inertia::render('Batch/Index', [
            'batches'  => $batches,
            'products' => $products,
            'filters'  => $request->only(['search']),
            'shop'     => $this->shopPricing($shop),
        ]);
    }

    public function store(Request $request)
    {
        $shopId = $this->getCurrentShopId();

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

        $added = DB::transaction(function () use ($validated, $shopId) {
            $isNew = false;
            if (! empty($validated['universal_product_id'])) {
                $item = UniversalProduct::with('manufacturerRef')->findOrFail($validated['universal_product_id']);
                $product = Product::where('shop_id', $shopId)->where('universal_product_id', $item->id)->first();

                if (! $product) {
                    // New to this shop: a manufacturer that stopped selling can't be stocked.
                    if ($item->manufacturerRef && ! $item->manufacturerRef->is_active) {
                        throw ValidationException::withMessages([
                            'universal_product_id' => "{$item->manufacturerRef->name} products are no longer available.",
                        ]);
                    }
                    $price = (float) ($validated['selling_price'] ?? $validated['mrp'] ?? 0);
                    $product = Product::forShop($shopId, $item, $price);
                    $isNew = true;
                }
            } else {
                // Verify product belongs to shop
                $product = Product::where('id', $validated['product_id'])
                    ->where('shop_id', $shopId)
                    ->firstOrFail();
            }

            $data = collect($validated)->except(['universal_product_id', 'product_id'])->all();
            Batch::updateOrCreate(
                ['shop_id' => $shopId, 'product_id' => $product->id, 'batch_no' => $validated['batch_no']],
                $data + ['shop_id' => $shopId, 'product_id' => $product->id]
            );

            return $isNew ? $product->universalProduct->name : null;
        });

        return redirect()->back()->with('success', $added
            ? "{$added} added to your products with this stock batch."
            : 'Stock batch added successfully.');
    }

    public function update(Request $request, Batch $batch)
    {
        $shopId = $this->getCurrentShopId();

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

        $batch->update($validated);

        return redirect()->back()->with('success', 'Stock batch updated successfully.');
    }

    public function destroy(Batch $batch)
    {
        $shopId = $this->getCurrentShopId();

        if ((int) $batch->shop_id !== $shopId) {
            abort(403, 'Unauthorized access to store batch.');
        }

        $batch->delete();

        return redirect()->back()->with('success', 'Stock batch deleted successfully.');
    }
}
