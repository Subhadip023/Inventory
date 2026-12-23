<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerPaymentRequest;
use App\Http\Requests\StoreCustomerRequest;
use App\Models\Customer;
use App\Models\Shop;
use App\Services\CustomerPaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CustomerController extends Controller
{
    public function __construct(private CustomerPaymentService $payments)
    {
    }

    private function currentShopId(): int
    {
        return (int) session()->get('current_shop');
    }

    private function isWholesaleShop(): bool
    {
        return (bool) optional(Shop::find($this->currentShopId()))->isWholesale();
    }

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Customer::class);

        $search = trim((string) $request->input('search', ''));

        $customers = Customer::forShop($this->currentShopId())
            ->withSum('ledgerEntries', 'amount')
            ->withCount(['orders' => fn ($q) => $q->notCancelled()])
            ->withMax(['orders' => fn ($q) => $q->notCancelled()], 'created_at')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('gst_number', 'like', "%{$search}%")
                        ->orWhere('dl_number', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Customers/Index', [
            'customers' => $customers,
            'filters' => ['search' => $search],
            'isWholesale' => $this->isWholesaleShop(),
        ]);
    }

    public function store(StoreCustomerRequest $request)
    {
        Gate::authorize('create', Customer::class);

        $customer = Customer::create($request->validated() + ['shop_id' => $this->currentShopId()]);

        return redirect()->back()->with('success', "Customer {$customer->name} added.");
    }

    public function show(Customer $customer)
    {
        Gate::authorize('view', $customer);

        $orders = $customer->orders()
            ->withCount('orderItems')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'bill_no', 'customer_id', 'net_amount', 'returned_amount', 'paid_amount', 'payment_status', 'created_at', 'cancelled_at']);

        // Statement with a running balance, computed oldest first and shown newest first.
        $balance = 0.0;
        $ledger = $customer->ledgerEntries()
            ->orderBy('created_at')
            ->orderBy('id')
            ->with('order:id,bill_no')
            ->get(['id', 'order_id', 'type', 'amount', 'note', 'created_at'])
            ->map(function ($entry) use (&$balance) {
                $balance = round($balance + (float) $entry->amount, 2);
                $entry->setAttribute('balance', $balance);

                return $entry;
            })
            ->reverse()
            ->values();

        // Cancelling a bill adds adjustments: a credit undoes the bill, a debit is money refunded.
        $sum = fn (callable $pick) => $ledger->filter($pick)->sum(fn ($e) => (float) $e->amount);
        $sales = $sum(fn ($e) => $e->type === 'sale' || ($e->type === 'adjustment' && $e->amount < 0));
        $paid = -1 * $sum(fn ($e) => $e->type === 'payment' || ($e->type === 'adjustment' && $e->amount > 0));
        $live = $orders->whereNull('cancelled_at');

        return Inertia::render('Customers/Show', [
            'customer' => $customer->only(['id', 'name', 'phone', 'address', 'state_code', 'gst_number', 'dl_number', 'credit_limit', 'created_at']),
            'isWholesale' => $this->isWholesaleShop(),
            'summary' => [
                'total_billed' => round($sales, 2),
                'total_paid' => round($paid, 2),
                'balance' => $balance,
                'outstanding' => $this->payments->outstanding($customer),
                'orders_count' => $live->count(),
                'last_purchase_at' => optional($live->first())->created_at,
            ],
            'orders' => $orders,
            'ledger' => $ledger,
            'canDelete' => Gate::allows('delete', $customer),
        ]);
    }

    public function update(StoreCustomerRequest $request, Customer $customer)
    {
        Gate::authorize('update', $customer);

        $customer->update($request->validated());

        return redirect()->back()->with('success', 'Customer details updated.');
    }

    public function destroy(Customer $customer)
    {
        if (Gate::denies('delete', $customer)) {
            abort_unless(Gate::allows('view', $customer), 403);

            return redirect()->back()->with('error', 'Customers with bills or phone orders cannot be deleted; their history must be kept.');
        }

        $customer->delete();

        return redirect()->route('customers.index')->with('success', 'Customer deleted.');
    }

    public function storePayment(StoreCustomerPaymentRequest $request, Customer $customer)
    {
        Gate::authorize('update', $customer);

        $data = $request->validated();

        try {
            $bills = $this->payments->receive($customer, (float) $data['amount'], $data['mode'], $data['reference_no'] ?? null);
        } catch (\RuntimeException $e) {
            return redirect()->back()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->back()->with('success', '₹'.number_format((float) $data['amount'], 2)." received and applied to {$bills} bill(s).");
    }
}
