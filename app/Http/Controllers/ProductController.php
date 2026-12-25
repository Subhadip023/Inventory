<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Support\Unit;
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
     * Abort unless this member may change products and the product belongs to
     * the active shop (prevents IDOR).
     */
    private function ensureOwnProduct(Product $product): void
    {
        abort_unless(auth()->user()->canManageStock($this->currentShopId()), 403, "You are not allowed to change this shop's products.");
        if ((int) $product->shop_id !== $this->currentShopId()) {
            abort(403, 'Unauthorized access to product.');
        }
    }

    public function index()
    {
        $shopId = $this->currentShopId();
        // Never the whole batch: it holds the purchase price.
        $products = Product::with(['universal_product', 'batches:id,product_id,quantity'])
            ->where('shop_id', $shopId)
            ->get();

        return Inertia::render('Product/Index', [
            'products' => $products,
            'canManageStock' => auth()->user()->canManageStock($shopId),
        ]);
    }

    public function edit(Product $product)
    {
        $this->ensureOwnProduct($product);
        $product->load(['universal_product', 'batches:id,product_id,quantity']);

        return Inertia::render('Product/Edit', [
            'product' => $product,
            'unit' => $product->unitName(),
            'units' => Unit::ALL,
        ]);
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
