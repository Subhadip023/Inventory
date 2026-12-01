<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Batch;
use App\Models\Product;
use App\Models\UniversalProduct;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ProductController extends Controller
{
    /**
     * Active shop from the session. Read per request (never in the
     * constructor) and verified against the user's shop membership.
     */
    private function currentShopId(): int
    {
        $shopId = (int) session()->get('current_shop');
        if (!$shopId || !auth()->user()->belongsToShop($shopId)) {
            abort(403, 'No active store selected.');
        }

        return $shopId;
    }

    /**
     * Abort unless the product belongs to the active shop (prevents IDOR).
     */
    private function ensureOwnProduct(Product $product): void
    {
        if ((int) $product->shop_id !== $this->currentShopId()) {
            abort(403, 'Unauthorized access to product.');
        }
    }

    public function index()
    {
        $products = Product::with(['universal_product', 'batches'])
            ->where('shop_id', $this->currentShopId())
            ->get();

        return Inertia::render('Product/Index', ['products' => $products]);
    }

    public function create()
    {
        $this->currentShopId();

        return Inertia::render('Product/Create');
    }

    public function store(StoreProductRequest $request)
    {
        $shopId = $this->currentShopId();
        $validated = $request->validated();
        $univData = $validated['universal_product'];

        try {
            DB::transaction(function () use ($validated, $univData, $shopId) {
                if (is_array($univData) && isset($univData['value']) && is_numeric($univData['value'])) {
                    $universalProductId = UniversalProduct::findOrFail((int) $univData['value'])->id;
                } else {
                    $productName = trim(is_array($univData) ? ($univData['label'] ?? $univData['value'] ?? '') : (string) $univData);
                    $universalProduct = UniversalProduct::firstOrCreate(
                        ['name' => $productName],
                        [
                            'slug' => Str::slug($productName.'-'.uniqid()),
                            'description' => $validated['description'] ?? null,
                            'verified' => false,
                        ]
                    );
                    $universalProductId = $universalProduct->id;
                }

                $product = Product::create([
                    'universal_product_id' => $universalProductId,
                    'shop_id' => $shopId,
                    'sku' => $validated['sku'],
                    'price' => $validated['price'],
                ]);

                // Stock lives in batches; record the initial quantity as an opening batch.
                if ((int) $validated['quantity'] > 0) {
                    Batch::create([
                        'shop_id' => $shopId,
                        'product_id' => $product->id,
                        'batch_no' => 'OPENING',
                        'quantity' => (int) $validated['quantity'],
                        'selling_price' => $validated['price'],
                    ]);
                }
            });
        } catch (\Throwable $e) {
            logger()->error('Product creation failed: '.$e->getMessage());

            // Never echo raw exception messages (SQL, paths) back to the user.
            return redirect()->back()->with('error', 'Failed to create product.');
        }

        return redirect()->route('products.index')->with('success', 'Product created successfully.');
    }

    public function edit(Product $product)
    {
        $this->ensureOwnProduct($product);
        $product->load(['universal_product', 'batches']);

        return Inertia::render('Product/Edit', ['product' => $product]);
    }

    public function update(UpdateProductRequest $request, Product $product)
    {
        $this->ensureOwnProduct($product);
        $product->update($request->validated());

        return redirect()->route('products.index')->with('success', 'Product updated successfully.');
    }

    public function destroy(Product $product)
    {
        $this->ensureOwnProduct($product);
        $product->delete();

        return redirect()->route('products.index')->with('success', 'Product deleted successfully.');
    }
}
