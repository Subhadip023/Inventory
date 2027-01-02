<?php

namespace App\Http\Controllers;

use App\Models\UniversalProduct;
use App\Models\MedicineCategory;
use App\Services\OwnProductService;
use App\Http\Requests\StoreUniversalProductRequest;
use App\Http\Requests\UpdateUniversalProductRequest;
use Inertia\Inertia;
use Illuminate\Http\Request;

class UniversalProductController extends Controller
{
    public function index(Request $request)
    {
        $query = UniversalProduct::with(['medicineCategory', 'manufacturerRef:id,is_active', 'shop:id,name']);

        if ($search = $request->input('search')) {
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('salt_composition', 'like', "%{$search}%")
                  ->orWhere('manufacturer', 'like', "%{$search}%");
            });
        }

        if ($catId = $request->input('medicine_category_id')) {
            if ($catId !== 'all') {
                $query->where('medicine_category_id', $catId);
            }
        }

        if (($manufacturerId = $request->input('manufacturer_id')) && $manufacturerId !== 'all') {
            $query->where('manufacturer_id', $manufacturerId);
        }

        $verified = $request->input('verified');
        if ($verified === '1' || $verified === '0') {
            $query->where('verified', (bool) $verified);
        }

        if ($request->input('visibility') === 'private') {
            $query->where('is_active', false);
        }

        $perPage = $request->input('per_page', 10);
        $perPage = match (true) {
            $perPage === 'all' => max(1, (clone $query)->count()),
            (int) $perPage > 0 => min((int) $perPage, 500),
            default => 10,
        };

        $products = $query->orderBy('id', 'desc')->paginate($perPage)->withQueryString();

        // Rate suggested by the HSN rules, so the list can flag products whose GST looks wrong.
        $rules = \App\Models\HsnGstRate::all();
        $products->getCollection()->transform(function ($p) use ($rules) {
            $p->suggested_gst = \App\Models\HsnGstRate::pick($rules, $p->hsn_code)?->gst_rate;

            return $p;
        });
        $allCategory = MedicineCategory::orderBy('name')->get();
        // Only the chosen manufacturer, to label the filter; the picker searches on demand.
        $selectedManufacturer = $request->filled('manufacturer_id') && $request->input('manufacturer_id') !== 'all'
            ? \App\Models\Manufacturer::find($request->input('manufacturer_id'), ['id', 'name'])
            : null;

        log_user_activity('universal_products', 'User visited universal products page');

        return Inertia::render('UniversalProduct/Index', [
            'universalProducts' => $products,
            'allCategory' => $allCategory,
            'selectedManufacturer' => $selectedManufacturer,
            'filterData' => $request->all(),
            'gstSlabs' => \App\Support\Gst::SLABS,
            'importLimits' => \App\Http\Controllers\UniversalProductImportController::limits(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreUniversalProductRequest $request)
    {
        $data = $request->validated();
        $this->refuseDisabledManufacturer($data['manufacturer'] ?? null);
        $data['slug'] = UniversalProduct::uniqueSlug($data['name'], $data['manufacturer'] ?? null);

        UniversalProduct::create($data);
        log_user_activity('universal_products', 'User created universal product');

        return redirect()->back()->with('success', 'Universal Product created successfully.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateUniversalProductRequest $request, UniversalProduct $universalProduct)
    {
        $data = $request->validated();
        if (array_key_exists('manufacturer', $data)) {
            $this->refuseDisabledManufacturer($data['manufacturer'], $universalProduct);
        }
        if (isset($data['name'])) {
            $data['slug'] = UniversalProduct::uniqueSlug($data['name'], $data['manufacturer'] ?? $universalProduct->manufacturer, $universalProduct->id);
        }

        $universalProduct->update($data);
        log_user_activity('universal_products', 'User updated universal product');

        return redirect()->back()->with('success', 'Universal Product updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(UniversalProduct $universalProduct)
    {
        log_user_activity('universal_products', 'User deleted universal product');
        $universalProduct->delete();

        return redirect()->back()->with('success', 'Universal Product deleted successfully.');
    }

    public function changeVarifyStatus(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:universal_products,id',
        ]);

        $product = UniversalProduct::findOrFail($request->id);
        $product->update(['verified' => !$product->verified]);

        log_user_activity('universal_products', 'User changed universal product status');
        return redirect()->back()->with('success', 'Product verification status updated successfully.');
    }

    /** Show a shop's private product to every shop. */
    public function approve(UniversalProduct $universalProduct, OwnProductService $products)
    {
        abort_if($universalProduct->is_active, 404);
        try {
            $products->approve($universalProduct);
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
        log_user_activity('universal_products', "Approved {$universalProduct->name} for every shop");

        return redirect()->back()->with('success', "{$universalProduct->name} is now in the list of every shop.");
    }

    public function search(Request $request)
    {
        $request->validate(['search' => 'nullable|string|max:100']);
        $search = trim((string) $request->input('search'));

        // An empty term used to dump the entire catalogue in one response.
        if (mb_strlen($search) < 2) {
            return response()->json(['data' => []]);
        }

        // A shop's private products are only for its own members.
        $shopId = (int) session()->get('current_shop');
        $shopId = $request->user()->belongsToShop($shopId) ? $shopId : 0;

        $results = UniversalProduct::with('medicineCategory')
            ->availableTo($shopId)
            ->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('salt_composition', 'like', "%{$search}%");
            })
            // Shops pick products here: hide those of manufacturers that no longer sell.
            ->where(fn ($q) => $q->whereNull('manufacturer_id')
                ->orWhereHas('manufacturerRef', fn ($m) => $m->where('is_active', true)))
            ->orderBy('name')
            ->limit(50)
            ->get();

        return response()->json(['data' => $results]);
    }

    /**
     * A disabled manufacturer can't be given to a product. Saving a product that
     * already belongs to it (e.g. fixing its GST) is still allowed.
     */
    private function refuseDisabledManufacturer(?string $name, ?UniversalProduct $product = null): void
    {
        $m = \App\Models\Manufacturer::findByName($name);
        if ($m && ! $m->is_active && $m->id !== $product?->manufacturer_id) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'manufacturer' => "{$m->name} is disabled. Enable it under Manufacturers to use it.",
            ]);
        }
    }
}
