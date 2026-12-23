<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesPurchases;
use App\Http\Requests\StorePurchaseRequest;
use App\Models\Batch;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\PurchaseService;
use App\Services\SupplierAccountService;
use App\Support\Gst;
use App\Support\OrderFilters;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PurchaseController extends Controller
{
    use ManagesPurchases;

    public function __construct(private SupplierAccountService $accounts)
    {
    }

    public function index(Request $request)
    {
        $shop = $this->shop();
        // Same rules for search text and dates as the Orders list.
        $filters = collect(OrderFilters::from($request->query())->toArray())->only(['search', 'from', 'to'])->all();
        $search = $filters['search'] ?? null;

        $query = Purchase::where('shop_id', $shop->id)
            ->when($search, fn ($q) => $q->where(fn ($q) => $q->where('bill_no', 'like', "%{$search}%")
                ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$search}%"))))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->whereDate('bill_date', '>=', $date))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->whereDate('bill_date', '<=', $date));

        $live = (clone $query)->notCancelled()
            ->selectRaw('COUNT(*) as bills, COALESCE(SUM(taxable_amount), 0) as taxable, COALESCE(SUM(tax_amount), 0) as gst, COALESCE(SUM(net_amount), 0) as net')
            ->toBase()->first();

        $account = $this->accounts->settle(Supplier::where('shop_id', $shop->id)->pluck('id'));
        $purchases = $query->with('supplier:id,name')->withCount('items')
            ->orderByDesc('bill_date')->orderByDesc('id')->paginate(50)->withQueryString();
        $purchases->each(fn (Purchase $p) => $p->setAttribute('paid', $account['paid'][$p->id] ?? 0));

        return Inertia::render('Purchases/Index', [
            'purchases' => $purchases,
            'filters' => (object) $filters,
            'presets' => OrderFilters::presets(),
            'summary' => [
                'bills' => (int) $live->bills,
                'taxable' => round((float) $live->taxable, 2),
                'gst' => round((float) $live->gst, 2),
                'net' => round((float) $live->net, 2),
                // Whole shop, whatever the filters: advances don't hide what is owed to others.
                'owed' => round(collect($account['balances'])->filter(fn ($b) => $b > 0)->sum(), 2),
            ],
        ]);
    }

    public function create(Request $request)
    {
        $shop = $this->shop();

        return Inertia::render('Purchases/Create', [
            'suppliers' => Supplier::where('shop_id', $shop->id)->orderBy('name')->get(['id', 'name', 'phone', 'dl_number']),
            'supplierId' => (int) $request->query('supplier') ?: null,
            'today' => Batch::today()->toDateString(),
            'gstSlabs' => Gst::SLABS,
            'isWholesale' => $shop->isWholesale(),
            'gstRegistered' => $shop->isGstRegistered(),
        ]);
    }

    public function store(StorePurchaseRequest $request, PurchaseService $purchases)
    {
        $shop = $this->shop();
        $data = $request->validated();

        try {
            $purchase = $purchases->record($shop, Supplier::findOrFail($data['supplier_id']), $request->user(), $data);
        } catch (\DomainException $e) {
            return redirect()->back()->withErrors(['bill' => $e->getMessage()]);
        }

        return redirect()->route('purchases.show', $purchase)->with('success', "Bill {$purchase->bill_no} saved. Its stock is in your batches.");
    }

    public function show(Purchase $purchase)
    {
        $this->shop($purchase);
        $purchase->load(['supplier', 'items.product.universalProduct:id,name,manufacturer', 'createdBy:id,name', 'cancelledBy:id,name']);

        return Inertia::render('Purchases/Show', [
            'purchase' => $purchase,
            'paid' => $this->accounts->settle([$purchase->supplier_id])['paid'][$purchase->id] ?? 0,
        ]);
    }

    public function cancel(Request $request, Purchase $purchase, PurchaseService $purchases)
    {
        $this->shop($purchase);
        $data = $request->validate(['reason' => 'required|string|max:255']);

        try {
            $purchases->cancel($purchase, $request->user(), $data['reason']);
        } catch (\DomainException $e) {
            return redirect()->back()->withErrors(['reason' => $e->getMessage()]);
        }

        return redirect()->route('purchases.show', $purchase)->with('success', "Bill {$purchase->bill_no} cancelled. Its stock is out of your batches.");
    }
}
