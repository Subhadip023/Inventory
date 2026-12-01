<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Order;
use App\Models\Product;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\CustomerLedger;
use App\Http\Requests\StoreOrderRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    /**
     * Get active shop ID from session.
     */
    private function getCurrentShopId(): int
    {
        return (int) session()->get('current_shop');
    }

    /**
     * Take $quantity units of a product from its batches, earliest expiry first
     * (FEFO), skipping expired stock. Returns [[batch_id, qty], ...].
     *
     * @throws \RuntimeException when there is not enough sellable stock
     */
    private function allocateStock(Product $product, int $quantity): array
    {
        $batches = Batch::where('product_id', $product->id)
            ->where('shop_id', $product->shop_id)
            ->where('quantity', '>', 0)
            ->where(function ($q) {
                $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', now()->toDateString());
            })
            ->orderByRaw('expiry_date IS NULL, expiry_date ASC')
            ->lockForUpdate()
            ->get();

        if ($batches->sum('quantity') < $quantity) {
            $name = optional($product->universalProduct)->name ?? ('#'.$product->id);
            throw new \RuntimeException("Not enough stock for {$name}. Available: {$batches->sum('quantity')}, requested: {$quantity}.");
        }

        $allocations = [];
        $remaining = $quantity;
        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, $batch->quantity);
            $batch->decrement('quantity', $take);
            $allocations[] = [$batch->id, $take];
            $remaining -= $take;
        }

        return $allocations;
    }

    /**
     * Display a listing of the resource scoped to current shop.
     */
    public function index()
    {
        Gate::authorize('viewAny', Order::class);

        $currentShopId = $this->getCurrentShopId();

        $allOrder = Order::with(['customer', 'createdBy', 'payments'])
            ->where('shop_id', $currentShopId)
            ->orderBy('id', 'desc')
            ->get();

        return Inertia::render('Orders/Index', ['allOrder' => $allOrder]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        Gate::authorize('create', Order::class);

        $currentShopId = $this->getCurrentShopId();

        // Scope products strictly to the current store
        $products = Product::with(['universal_product', 'batches'])
            ->where('shop_id', $currentShopId)
            ->get();

        // Scope customers strictly to the current store
        $customers = Customer::where('shop_id', $currentShopId)->get();

        return Inertia::render('Orders/Create', [
            'products' => $products,
            'customers' => $customers
        ]);
    }

    /**
     * Store a newly created resource in storage scoped to current shop.
     */
    public function store(StoreOrderRequest $request)
    {
        Gate::authorize('create', Order::class);

        $currentShopId = $this->getCurrentShopId();
        $validated = $request->validated();
        $itemsInput = $validated['items'] ?? [];

        try {
            DB::transaction(function () use ($currentShopId, $validated, $itemsInput) {
                $this->createOrder($currentShopId, $validated, $itemsInput);
            });
        } catch (\RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('orders.index')->with('success', 'Order created successfully.');
    }

    /**
     * Persist the order, its items, payment and ledger entries. Must be
     * called inside a DB transaction.
     */
    private function createOrder(int $currentShopId, array $validated, array $itemsInput): void
    {
        $grandTotal = 0;
        $orderItems = [];

        foreach ($itemsInput as $item) {
            if (empty($item['product']) || empty($item['product']['value'])) {
                continue;
            }

            $productId = (int) $item['product']['value'];
            $quantity = isset($item['quantity']) ? (int) $item['quantity'] : 1;
            if ($quantity < 1) {
                continue;
            }

            // Security Guard: Verify product belongs strictly to current shop
            $productModel = Product::where('id', $productId)
                ->where('shop_id', $currentShopId)
                ->first();

            if (!$productModel) {
                abort(403, 'Unauthorized product selection from another store.');
            }

            // Price always comes from the server, never from the client payload.
            $price = (float) $productModel->price;
            foreach ($this->allocateStock($productModel, $quantity) as [$batchId, $qty]) {
                $orderItems[] = [
                    'product_id' => $productId,
                    'batch_id' => $batchId,
                    'quantity' => $qty,
                    'price' => $price,
                ];
            }
            $grandTotal += $price * $quantity;
        }

        if (empty($orderItems)) {
            throw new \RuntimeException('Add at least one product to the order.');
        }

        $tax = (float) ($validated['tax'] ?? 0);
        $discount = (float) ($validated['discount'] ?? 0);
        $netAmount = $grandTotal + ($grandTotal * $tax / 100) - ($grandTotal * $discount / 100);

        $customerId = !empty($validated['customer_id']) ? (int) $validated['customer_id'] : null;

        // Verify customer belongs to current shop if provided
        if ($customerId) {
            $customerModel = Customer::where('id', $customerId)
                ->where('shop_id', $currentShopId)
                ->first();

            if (!$customerModel) {
                abort(403, 'Unauthorized customer selection from another store.');
            }
        }

        $order = Order::create([
            'shop_id' => $currentShopId,
            'customer_id' => $customerId,
            'created_by' => auth()->id(),
            'grand_total' => $grandTotal,
            'discount' => $discount,
            'tax' => $tax,
            'net_amount' => $netAmount,
            'paid_amount' => 0,
            'payment_status' => 'unpaid',
            'status' => 'Pending',
        ]);

        if (!empty($orderItems)) {
            $order->orderItems()->createMany($orderItems);
        }

        // Payment Handling
        $initialPaidAmount = isset($validated['paid_amount']) ? (float) $validated['paid_amount'] : $netAmount;
        if ($initialPaidAmount > round($netAmount, 2)) {
            throw new \RuntimeException('Paid amount cannot exceed the bill total.');
        }

        if ($initialPaidAmount > 0) {
            Payment::create([
                'shop_id' => $currentShopId,
                'order_id' => $order->id,
                'customer_id' => $customerId,
                'amount' => $initialPaidAmount,
                'mode' => $validated['payment_mode'] ?? 'cash',
                'reference_no' => $validated['payment_reference'] ?? null,
            ]);
        }

        // Sync payment_status & paid_amount on order
        $order->recalculatePaymentStatus();

        // Customer Ledger entries (Wholesale/Credit Tracking)
        if ($customerId) {
            // Positive entry: Sale debt incurred
            CustomerLedger::create([
                'shop_id' => $currentShopId,
                'customer_id' => $customerId,
                'order_id' => $order->id,
                'type' => 'sale',
                'amount' => $netAmount,
                'note' => 'Bill #' . $order->id . ' sale',
            ]);

            // Negative entry: Payment received
            if ($initialPaidAmount > 0) {
                CustomerLedger::create([
                    'shop_id' => $currentShopId,
                    'customer_id' => $customerId,
                    'order_id' => $order->id,
                    'type' => 'payment',
                    'amount' => -1 * $initialPaidAmount,
                    'note' => 'Bill #' . $order->id . ' initial payment',
                ]);
            }
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Order $order)
    {
        Gate::authorize('view', $order);

        $order->load(['createdBy', 'customer', 'payments', 'ledgerEntries', 'orderItems.product.universal_product']);

        return Inertia::render('Orders/Show', ['order' => $order]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Order $order)
    {
        Gate::authorize('delete', $order);

        DB::transaction(function () use ($order) {
            // Put sold stock back into the batches it came from.
            foreach ($order->orderItems()->whereNotNull('batch_id')->get() as $item) {
                Batch::withTrashed()->where('id', $item->batch_id)->increment('quantity', $item->quantity);
            }
            // Ledger rows are nullOnDelete, so they would otherwise survive as
            // orphaned debts/payments. Payments and items cascade.
            $order->ledgerEntries()->delete();
            $order->delete();
        });

        return redirect()->route('orders.index')->with('success', 'Order deleted successfully.');
    }
}
