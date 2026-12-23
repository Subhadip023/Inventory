<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequestRequest;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Shop;
use App\Services\OrderBookService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Phone orders. Anyone working in the shop may take one: it moves no stock or money. */
class OrderBookController extends Controller
{
    public function __construct(private OrderBookService $book)
    {
    }

    /** The shop being worked in; also checks that $record belongs to it. */
    private function shopId(?CustomerRequest $record = null): int
    {
        $shopId = (int) session()->get('current_shop');
        abort_unless($shopId && auth()->user()->belongsToShop($shopId), 403);
        abort_unless($record === null || (int) $record->shop_id === $shopId, 403);

        return $shopId;
    }

    public function index(Request $request)
    {
        $shopId = $this->shopId();
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $status = in_array($request->query('status'), ['supplied', 'cancelled', 'all'], true) ? $request->query('status') : 'open';

        $requests = CustomerRequest::with(['customer:id,name,phone', 'items'])
            ->where('shop_id', $shopId)
            ->when($status === 'open', fn ($q) => $q->open())
            ->when(in_array($status, ['supplied', 'cancelled'], true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                ->orWhereHas('items', fn ($i) => $i->where('name', 'like', "%{$search}%"))))
            // Open ones by when they are needed; finished ones newest first.
            ->when($status === 'open', fn ($q) => $q->orderByRaw('needed_by IS NULL, needed_by')->orderBy('id'), fn ($q) => $q->orderByDesc('id'))
            ->paginate(50)
            ->withQueryString();

        $stock = $this->book->stock($shopId);
        $requests->each(function (CustomerRequest $r) use ($stock) {
            $left = $r->items->where('left', '>', 0);
            $ready = $left->filter(fn ($i) => $stock->get($i->universal_product_id, 0) >= $i->left)->count();
            $r->setAttribute('ready', $r->isOpen() ? ['lines' => $ready, 'of' => $left->count()] : null);
        });

        return Inertia::render('OrderBook/Index', [
            'requests' => $requests,
            'filters' => ['search' => $search, 'status' => $status],
            'today' => Batch::today()->toDateString(),
        ]);
    }

    public function buying(Request $request)
    {
        $shopId = $this->shopId();

        return Inertia::render('OrderBook/Buying', [
            'items' => $this->book->buyingList($shopId),
            'today' => Batch::today()->toDateString(),
            'canEnterBills' => $request->user()->canManagePurchases($shopId),
        ]);
    }

    public function create(Request $request)
    {
        return $this->form($this->shopId());
    }

    public function store(CustomerRequestRequest $request)
    {
        $saved = $this->book->create($this->shopId(), $request->user(), $request->validated());

        return redirect()->route('order-book.show', $saved)->with('success', "Phone order {$saved->number} saved.");
    }

    public function show(CustomerRequest $customerRequest)
    {
        $shopId = $this->shopId($customerRequest);
        $customerRequest->load(['customer:id,name,phone', 'items', 'createdBy:id,name', 'orders:id,bill_no,customer_request_id,net_amount,cancelled_at,created_at']);
        $stock = $this->book->stock($shopId);
        $customerRequest->items->each(fn ($i) => $i->setAttribute('stock', $stock->get($i->universal_product_id, 0)));

        return Inertia::render('OrderBook/Show', [
            'request' => $customerRequest,
            'isOpen' => $customerRequest->isOpen(),
            'today' => Batch::today()->toDateString(),
        ]);
    }

    public function edit(CustomerRequest $customerRequest)
    {
        $shopId = $this->shopId($customerRequest);
        if (! $customerRequest->isOpen()) {
            return redirect()->route('order-book.show', $customerRequest)->with('error', 'This phone order is finished. Make a new one instead.');
        }

        return $this->form($shopId, $customerRequest->load(['customer:id,name', 'items.universalProduct:id,name,manufacturer']));
    }

    public function update(CustomerRequestRequest $request, CustomerRequest $customerRequest)
    {
        $this->shopId($customerRequest);

        try {
            $this->book->update($customerRequest, $request->validated());
        } catch (\DomainException $e) {
            return redirect()->route('order-book.show', $customerRequest)->with('error', $e->getMessage());
        }

        return redirect()->route('order-book.show', $customerRequest)->with('success', 'Phone order updated.');
    }

    public function cancel(Request $request, CustomerRequest $customerRequest)
    {
        $this->shopId($customerRequest);
        $data = $request->validate(['reason' => 'required|string|max:255']);

        try {
            $this->book->cancel($customerRequest, $data['reason']);
        } catch (\DomainException $e) {
            return redirect()->back()->withErrors(['reason' => $e->getMessage()]);
        }

        return redirect()->route('order-book.show', $customerRequest)->with('success', "Phone order {$customerRequest->number} cancelled.");
    }

    private function form(int $shopId, ?CustomerRequest $editing = null)
    {
        return Inertia::render('OrderBook/Form', [
            'editing' => $editing,
            'customers' => Customer::forShop($shopId)->orderBy('name')->get(['id', 'name', 'phone'])->each->setAppends([]),
            'stock' => (object) $this->book->stock($shopId)->all(),
            'today' => Batch::today()->toDateString(),
            'isWholesale' => Shop::findOrFail($shopId)->isWholesale(),
        ]);
    }
}
