<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesPurchases;
use App\Http\Requests\StoreSupplierPaymentRequest;
use App\Http\Requests\StoreSupplierRequest;
use App\Models\Batch;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\SupplierAccountService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SupplierController extends Controller
{
    use ManagesPurchases;

    public function __construct(private SupplierAccountService $accounts)
    {
    }

    public function index(Request $request)
    {
        $shop = $this->shop();
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $suppliers = Supplier::where('shop_id', $shop->id)
            ->withCount(['purchases' => fn ($q) => $q->notCancelled()])
            ->withMax(['purchases' => fn ($q) => $q->notCancelled()], 'bill_date')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('gst_number', 'like', "%{$search}%")
                ->orWhere('dl_number', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $balances = $this->accounts->settle($suppliers->pluck('id'))['balances'];
        $suppliers->each(fn (Supplier $s) => $s->setAttribute('balance', $balances[$s->id]));

        return Inertia::render('Suppliers/Index', [
            'suppliers' => $suppliers,
            'filters' => ['search' => $search],
            'isWholesale' => $shop->isWholesale(),
        ]);
    }

    public function store(StoreSupplierRequest $request)
    {
        $supplier = Supplier::create($request->validated() + ['shop_id' => $this->shop()->id]);

        return redirect()->back()->with('success', "Supplier {$supplier->name} added.");
    }

    public function show(Supplier $supplier)
    {
        $shop = $this->shop($supplier);
        ['balances' => $balances, 'paid' => $paid] = $this->accounts->settle([$supplier->id]);
        $purchases = $supplier->purchases()->orderByDesc('bill_date')->orderByDesc('id')->get();
        $live = $purchases->whereNull('cancelled_at');

        return Inertia::render('Suppliers/Show', [
            'supplier' => $supplier,
            'isWholesale' => $shop->isWholesale(),
            'summary' => [
                'purchased' => round((float) $live->sum('net_amount'), 2),
                'gst' => round((float) $live->sum('tax_amount'), 2),
                'bills' => $live->count(),
                'balance' => $balances[$supplier->id],
            ],
            'purchases' => $purchases->each(fn ($p) => $p->setAttribute('paid', $paid[$p->id] ?? 0)),
            'payments' => $supplier->payments()->with('purchase:id,bill_no')->orderByDesc('paid_on')->orderByDesc('id')->get(),
            'today' => Batch::today()->toDateString(),
            'canDelete' => ! $supplier->isUsed(),
        ]);
    }

    public function update(StoreSupplierRequest $request, Supplier $supplier)
    {
        $this->shop($supplier);
        $supplier->update($request->validated());

        return redirect()->back()->with('success', 'Supplier details updated.');
    }

    public function destroy(Supplier $supplier)
    {
        $this->shop($supplier);
        if ($supplier->isUsed()) {
            return redirect()->back()->with('error', 'Suppliers with bills or payments cannot be deleted; their history must be kept.');
        }
        $supplier->delete();

        return redirect()->route('suppliers.index')->with('success', 'Supplier deleted.');
    }

    public function storePayment(StoreSupplierPaymentRequest $request, Supplier $supplier)
    {
        $this->shop($supplier);
        $payment = $supplier->payments()->create($request->validated() + ['shop_id' => $supplier->shop_id, 'created_by' => $request->user()->id]);

        return redirect()->back()->with('success', '₹'.number_format((float) $payment->amount, 2)." paid to {$supplier->name} recorded.");
    }

    /** Take a wrongly entered payment off the account. */
    public function destroyPayment(Supplier $supplier, SupplierPayment $payment)
    {
        $this->shop($supplier);
        abort_unless((int) $payment->supplier_id === (int) $supplier->id, 404);
        $payment->delete();

        return redirect()->back()->with('success', 'Payment of ₹'.number_format((float) $payment->amount, 2).' removed.');
    }
}
