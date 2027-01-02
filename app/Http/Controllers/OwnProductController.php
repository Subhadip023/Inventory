<?php

namespace App\Http\Controllers;

use App\Http\Requests\OwnProductRequest;
use App\Models\MedicineCategory;
use App\Models\Shop;
use App\Models\UniversalProduct;
use App\Services\OwnProductService;
use App\Support\Gst;
use Illuminate\Validation\ValidationException;

/**
 * Shop owner: products the catalogue doesn't have. Answers in JSON, so the form
 * can open over a half-filled purchase bill without losing it.
 */
class OwnProductController extends Controller
{
    public function __construct(private OwnProductService $products)
    {
    }

    /** What the form can choose from. */
    public function create()
    {
        $this->ownShop();

        return response()->json([
            'categories' => MedicineCategory::orderBy('name')->get(['id', 'name']),
            'gstSlabs' => Gst::SLABS,
        ]);
    }

    public function store(OwnProductRequest $request)
    {
        $shop = $this->ownShop();
        $product = $this->orFail(fn () => $this->products->add($shop, $request->validated()));
        log_user_activity('universal_products', "Added own product {$product->name}");

        return response()->json(['data' => $product], 201);
    }

    public function update(OwnProductRequest $request, UniversalProduct $universalProduct)
    {
        // Once approved it is every shop's product: only a super admin changes it.
        abort_unless($universalProduct->isPrivateTo($this->ownShop()->id), 403, 'Only your own private products can be changed.');
        $this->orFail(fn () => $this->products->update($universalProduct, $request->validated()));
        log_user_activity('universal_products', "Changed own product {$universalProduct->name}");

        return response()->json(['data' => $universalProduct]);
    }

    private function ownShop(): Shop
    {
        $shopId = (int) session()->get('current_shop');
        abort_unless(auth()->user()->ownsShop($shopId), 403, 'Only the owner can add products of their own.');

        return Shop::findOrFail($shopId);
    }

    private function orFail(callable $save)
    {
        try {
            return $save();
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }
    }
}
