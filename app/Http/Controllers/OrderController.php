<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\CustomerLedger;
use App\Http\Requests\CancelOrderRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Repositories\CityRepository;
use App\Repositories\StateRepository;
use App\Services\BillCalculator;
use App\Services\BillProfitService;
use App\Services\CustomerPaymentService;
use App\Services\OrderCancellationService;
use App\Support\OrderFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    /** Bills per page; also the most that can be printed in one go. */
    private const PER_PAGE = 50;

    /**
     * Get active shop ID from session.
     */
    private function getCurrentShopId(): int
    {
        return (int) session()->get('current_shop');
    }

    /**
     * Take $quantity units of a product from its batches, earliest expiry first
     * (FEFO), skipping expired stock. Returns [[Batch, qty], ...].
     *
     * @throws \RuntimeException when there is not enough sellable stock
     */
    private function allocateStock(Product $product, int $quantity): array
    {
        $batches = Batch::where('product_id', $product->id)
            ->where('shop_id', $product->shop_id)
            ->inStock()
            ->notExpired()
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
            $allocations[] = [$batch, $take];
            $remaining -= $take;
        }

        return $allocations;
    }

    /**
     * The shop owner may always bill over a credit limit; other members need
     * the orders.override_credit permission (scoped to this shop's roles).
     */
    private function canOverrideCredit(int $shopId): bool
    {
        $user = auth()->user();

        return $user->ownsShop($shopId) || $user->checkPermissionTo('orders.override_credit');
    }

    /**
     * Credit a customer may run up: their limit when one is set. A limit of 0
     * means no credit in a wholesale shop and no limit in a retail shop.
     * Null = unlimited.
     */
    private static function creditCeiling(Shop $shop, Customer $customer): ?float
    {
        $limit = round((float) $customer->credit_limit, 2);
        if ($limit > 0) {
            return $limit;
        }

        return $shop->isWholesale() ? 0.0 : null;
    }

    /**
     * Display a listing of the resource scoped to current shop.
     */
    public function index(Request $request, BillProfitService $profit)
    {
        Gate::authorize('viewAny', Order::class);

        $currentShopId = $this->getCurrentShopId();
        $filters = OrderFilters::from($request->query());
        $shopOrders = fn () => Order::where('shop_id', $currentShopId);
        $filtered = $filters->apply($shopOrders());

        $orders = $filtered->clone()->with(['customer', 'createdBy:id,name'])
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $showProfit = auth()->user()->canManageProfit($currentShopId);
        $since = fn (string $preset) => $shopOrders()->where('created_at', '>=', OrderFilters::startOfDay(OrderFilters::presets()[$preset][0]));

        return Inertia::render('Orders/Index', [
            'orders' => $orders,
            'filters' => (object) $filters->toArray(),
            'presets' => OrderFilters::presets(),
            // Everyone who has made a bill here, even if they have left since.
            'staff' => User::withTrashed()->whereIn('id', $shopOrders()->select('created_by'))->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name]),
            // What the filtered bills add up to, over all pages.
            'summary' => $filters->isEmpty() ? null : $this->totalsOf($filtered),
            // The rest is null for members who may not see profit.
            'profits' => $showProfit ? $profit->forShop($currentShopId, $shopOrders()->whereIn('id', $orders->pluck('id'))) : null,
            'filteredProfit' => $showProfit && !$filters->isEmpty() ? $profit->summary($currentShopId, $filtered) : null,
            'profitPeriods' => $showProfit && $filters->isEmpty() ? [
                'today' => $profit->summary($currentShopId, $since('Today')),
                'month' => $profit->summary($currentShopId, $since('This month')),
            ] : null,
        ]);
    }

    /** Cancelled bills are counted but add nothing to the amounts. */
    private function totalsOf(Builder $orders): array
    {
        $live = $orders->clone()->notCancelled()->toBase()
            ->selectRaw("COUNT(*) as bills, SUM(net_amount) as amount,
                SUM(CASE WHEN payment_status != 'paid' AND net_amount > paid_amount THEN net_amount - paid_amount ELSE 0 END) as due")
            ->first();

        return [
            'bills' => (int) $live->bills,
            'cancelled' => $orders->clone()->whereNotNull('cancelled_at')->count(),
            'amount' => round((float) $live->amount, 2),
            'due' => round((float) $live->due, 2),
        ];
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        Gate::authorize('create', Order::class);

        $currentShopId = $this->getCurrentShopId();

        $shop = Shop::findOrFail($currentShopId);
        $canManageProfit = auth()->user()->canManageProfit($currentShopId);

        // Only stock that can be sold: in stock, not expired, earliest expiry
        // first (the same order allocateStock() uses), with each batch's price.
        $products = Product::with([
                'universalProduct',
                'batches' => fn ($q) => $q->inStock()->notExpired()->orderByRaw('expiry_date IS NULL, expiry_date ASC')->orderBy('id'),
            ])
            ->where('shop_id', $currentShopId)
            ->where('is_active', true)
            ->get()
            ->filter(fn (Product $p) => $p->batches->isNotEmpty())
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => optional($p->universalProduct)->name ?? ('Product #'.$p->id),
                'manufacturer' => optional($p->universalProduct)->manufacturer,
                'gst_rate' => $shop->chargeableGstRate((float) (optional($p->universalProduct)->gst_rate ?? 0)),
                'batches' => $p->batches->map(function ($b) use ($p, $shop, $canManageProfit) {
                    $price = $b->priceFor($shop, $p, (float) (optional($p->universalProduct)->gst_rate ?? 0));

                    return [
                        'id' => $b->id,
                        'batch_no' => $b->batch_no,
                        'expiry_date' => $b->expiry_date?->toDateString(),
                        'quantity' => $b->quantity,
                        'rate' => $price['rate'],
                        'rate_source' => $price['source'],
                        // A flag, not the cost itself: cashiers need not see purchase prices.
                        'below_cost' => $shop->isWholesale() && $b->isBelowCost($price['rate']),
                        'mrp' => $b->mrp !== null ? (float) $b->mrp : null,
                    ] + ($canManageProfit ? ['cost' => $b->purchase_price !== null ? (float) $b->purchase_price : null] : []);
                })->values(),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $customers = Customer::forShop($currentShopId)
            ->withSum('ledgerEntries', 'amount')
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'dl_number', 'credit_limit'])
            ->map(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'phone' => $c->phone,
                'dl_number' => $c->dl_number,
                'credit_limit' => (float) $c->credit_limit,
                // Null = unlimited credit.
                'credit_ceiling' => self::creditCeiling($shop, $c),
                'balance' => $c->current_balance,
            ]);

        return Inertia::render('Orders/Create', [
            'products' => $products,
            'copy' => $this->copyOf((int) $request->query('copy'), $products),
            'customers' => $customers,
            'pricesIncludeTax' => $shop->pricesIncludeTax(),
            'shopType' => $shop->type_name,
            'isWholesale' => $shop->isWholesale(),
            'gstRegistered' => $shop->isGstRegistered(),
            'wholesaleMargin' => $shop->wholesaleMargin(),
            'pricesFromCost' => $shop->pricesFromCost(),
            'usesFormula' => $shop->activeFormula() !== null,
            'canOverrideCredit' => $this->canOverrideCredit($currentShopId),
            'canManageProfit' => $canManageProfit,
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
        $shop = Shop::findOrFail($currentShopId);
        $pricesIncludeTax = $shop->pricesIncludeTax();
        $discount = (float) ($validated['discount'] ?? 0);

        $customerId = !empty($validated['customer_id']) ? (int) $validated['customer_id'] : null;
        $customerModel = null;
        if ($customerId) {
            // Locked so two bills at once can't both squeeze under the credit limit.
            $customerModel = Customer::where('id', $customerId)
                ->where('shop_id', $currentShopId)
                ->lockForUpdate()
                ->first();

            if (!$customerModel) {
                abort(403, 'Unauthorized customer selection from another store.');
            }
        }

        // A wholesaler may only supply licensed buyers (Drugs and Cosmetics Rules).
        if ($shop->isWholesale()) {
            if (!$customerModel) {
                throw new \RuntimeException('Wholesale bills need a customer. Select the buyer, or add them with their drug licence number.');
            }
            if (blank($customerModel->dl_number)) {
                throw new \RuntimeException("{$customerModel->name} has no drug licence number. Add it on their customer page before billing.");
            }
        }

        $orderItems = [];
        $lines = [];
        $belowCost = [];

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
            $productModel = Product::with('universalProduct')
                ->where('id', $productId)
                ->where('shop_id', $currentShopId)
                ->first();

            if (!$productModel) {
                abort(403, 'Unauthorized product selection from another store.');
            }

            // The product's own rate is still used to take GST out of the MRP, so
            // selling rates are the same whether or not the shop is registered.
            $gstRate = (float) (optional($productModel->universalProduct)->gst_rate ?? 0);
            $chargedGstRate = $shop->chargeableGstRate($gstRate);

            // Prices always come from the server, never from the client payload:
            // each batch is billed at its own selling price (falling back to MRP,
            // then the product's price).
            foreach ($this->allocateStock($productModel, $quantity) as [$batch, $qty]) {
                $rate = $batch->priceFor($shop, $productModel, $gstRate)['rate'];
                if ($rate === null) {
                    $name = optional($productModel->universalProduct)->name ?? ('#'.$productModel->id);
                    throw new \RuntimeException("No price set for {$name} (batch {$batch->batch_no}). Add a selling price or MRP to the batch.");
                }

                $line = BillCalculator::line($rate, $qty, $chargedGstRate, $discount, $pricesIncludeTax);
                $lines[] = $line;
                $cost = $batch->purchase_price !== null ? (float) $batch->purchase_price : null;
                if (BillProfitService::losesMoney($line['taxable_amount'], $qty, $cost)) {
                    $belowCost[] = (optional($productModel->universalProduct)->name ?? ('#'.$productModel->id))." (batch {$batch->batch_no})";
                }
                $orderItems[] = [
                    'product_id' => $productId,
                    'batch_id' => $batch->id,
                    'quantity' => $qty,
                    'price' => $rate,
                    'cost_price' => $cost,
                    'mrp' => $batch->mrp,
                    'gst_rate' => $chargedGstRate,
                    'discount_amount' => $line['discount_amount'],
                    'taxable_amount' => $line['taxable_amount'],
                    'tax_amount' => $line['tax_amount'],
                    'total' => $line['total'],
                ];
            }
        }

        if (empty($orderItems)) {
            throw new \RuntimeException('Add at least one product to the order.');
        }

        // Selling at a loss, usually through the discount, needs approval.
        if ($belowCost) {
            $names = implode(', ', $belowCost);
            if (!auth()->user()->canManageProfit($currentShopId)) {
                throw new \RuntimeException("Below cost: {$names}. Lower the discount, or ask the shop owner to make this bill.");
            }
            if (empty($validated['approve_below_cost'])) {
                throw new \RuntimeException("Below cost: {$names}. Lower the discount, or approve selling at a loss.");
            }
        }

        $totals = BillCalculator::totals($lines);
        $netAmount = $totals['net_amount'];

        // Payment and credit checks, before anything is written.
        $initialPaidAmount = isset($validated['paid_amount']) ? round((float) $validated['paid_amount'], 2) : $netAmount;
        if ($initialPaidAmount > $netAmount) {
            throw new \RuntimeException('Paid amount cannot exceed the bill total.');
        }
        // A guest bill has no ledger to carry a balance, so it must be settled now.
        if (!$customerId && $initialPaidAmount < $netAmount) {
            throw new \RuntimeException('Select a customer to bill on credit. Guest bills must be paid in full (₹'.number_format($netAmount, 2).').');
        }

        $creditOverrideBy = null;
        $due = round($netAmount - $initialPaidAmount, 2);
        if ($customerModel && $due > 0) {
            $ceiling = self::creditCeiling($shop, $customerModel);
            $newBalance = round($customerModel->current_balance + $due, 2);

            if ($ceiling !== null && $newBalance > $ceiling) {
                $why = $ceiling > 0
                    ? "This bill takes {$customerModel->name} to ₹".number_format($newBalance, 2).', over their credit limit of ₹'.number_format($ceiling, 2).'.'
                    : "{$customerModel->name} has no credit limit set, so this bill must be paid in full.";

                if (empty($validated['override_credit'])) {
                    throw new \RuntimeException($why.' Take more payment now, raise their limit, or ask the owner to approve.');
                }
                if (!$this->canOverrideCredit($currentShopId)) {
                    throw new \RuntimeException($why.' Only the shop owner can approve going over the limit.');
                }
                $creditOverrideBy = auth()->id();
            }
        }

        $order = Order::create([
            'shop_id' => $currentShopId,
            'customer_id' => $customerId,
            'created_by' => auth()->id(),
            'credit_override_by' => $creditOverrideBy,
            'below_cost_approved_by' => $belowCost ? auth()->id() : null,
            'grand_total' => $totals['sub_total'],
            'discount' => $discount,
            'prices_include_tax' => $pricesIncludeTax,
            'discount_amount' => $totals['discount_amount'],
            'taxable_amount' => $totals['taxable_amount'],
            'tax_amount' => $totals['tax_amount'],
            'round_off' => $totals['round_off'],
            'net_amount' => $netAmount,
            'paid_amount' => 0,
            'payment_status' => 'unpaid',
            'status' => 'Pending',
        ]);

        if (!empty($orderItems)) {
            $order->orderItems()->createMany($orderItems);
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

            // An advance from an earlier bill covers this one before it counts as unpaid.
            app(CustomerPaymentService::class)->applyAdvance($customerModel);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Order $order, BillProfitService $profit)
    {
        Gate::authorize('view', $order);

        $order->load(['createdBy', 'creditOverrideBy:id,name', 'belowCostApprovedBy:id,name', 'cancelledBy:id,name', 'customer', 'payments', 'ledgerEntries', 'orderItems.product.universal_product']);

        // Worked out on its own copy, so the page's order doesn't gain batch costs.
        $showProfit = auth()->user()->canManageProfit((int) $order->shop_id);

        return Inertia::render('Orders/Show', [
            'order' => $order,
            'canCancel' => !$order->isCancelled() && Gate::allows('cancel', $order),
            // A cancelled bill earned nothing.
            'profit' => $showProfit && !$order->isCancelled() ? $profit->forOrder(Order::findOrFail($order->id)) : null,
        ]);
    }

    /**
     * Printable tax invoice for an order.
     */
    public function invoice(Order $order)
    {
        Gate::authorize('view', $order);

        return Inertia::render('Orders/Invoice', $this->invoiceData($order));
    }

    /**
     * Several invoices on one page, to print them in one go.
     * ?ids=1,2,3 — only this shop's orders; at most 50 at a time.
     */
    public function invoices(Request $request)
    {
        Gate::authorize('viewAny', Order::class);

        $ids = collect(explode(',', (string) $request->query('ids')))
            ->map(fn ($id) => (int) trim($id))
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->take(self::PER_PAGE);

        $orders = Order::where('shop_id', $this->getCurrentShopId())
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get();

        if ($orders->isEmpty()) {
            return redirect()->route('orders.index')->with('error', 'Select at least one bill to print.');
        }

        $invoices = $orders->map(function (Order $order) {
            Gate::authorize('view', $order);

            return $this->invoiceData($order);
        })->values();

        return Inertia::render('Orders/Invoices', ['invoices' => $invoices]);
    }

    /**
     * Everything the printed invoice needs for one order.
     */
    private function invoiceData(Order $order): array
    {
        $order->load(['shop', 'customer', 'createdBy', 'payments', 'orderItems.product.universalProduct', 'orderItems.batch']);
        $shop = $order->shop;

        $address = collect([
            trim(($shop->street_number ?? '').' '.($shop->street_name ?? '')),
            $shop->landmark,
            CityRepository::get_city_name($shop->city),
            trim(StateRepository::get_state_name($shop->state).' '.($shop->pincode ?? '')),
        ])->map(fn ($p) => trim((string) $p))->filter()->implode(', ');

        $items = $order->orderItems->map(function ($item) {
            $up = optional($item->product)->universalProduct;
            $batch = $item->batch;

            return [
                'id' => $item->id,
                'name' => $up->name ?? ('Product #'.$item->product_id),
                'manufacturer' => $up->manufacturer ?? null,
                'hsn' => $up->hsn_code ?? null,
                'schedule' => ($up && $up->drug_schedule !== 'OTC') ? $up->drug_schedule : null,
                'batch_no' => $batch->batch_no ?? null,
                'expiry' => optional($batch?->expiry_date)->format('m/y'),
                'mrp' => $item->mrp !== null ? (float) $item->mrp : ($batch?->mrp !== null ? (float) $batch->mrp : null),
                'quantity' => (int) $item->quantity,
                'rate' => (float) $item->price,
                'gst_rate' => (float) $item->gst_rate,
                'discount' => (float) $item->discount_amount,
                'taxable' => (float) $item->taxable_amount,
                'tax' => (float) $item->tax_amount,
                'amount' => (float) $item->total,
            ];
        })->values();

        // GST summary per rate. Intra-state supply assumed: split equally into CGST + SGST.
        $gstSummary = $items->groupBy('gst_rate')->map(function ($rows, $rate) {
            $tax = round($rows->sum('tax'), 2);
            $cgst = round($tax / 2, 2);

            return [
                'rate' => (float) $rate,
                'taxable' => round($rows->sum('taxable'), 2),
                'cgst' => $cgst,
                'sgst' => round($tax - $cgst, 2),
                'tax' => $tax,
            ];
        })->sortBy('rate')->values();

        // Bills that already charged GST keep showing it, even without a GSTIN,
        // so a reprint always adds up to what the customer paid.
        $showGst = $shop->isGstRegistered() || (float) $order->tax_amount > 0;

        $net = (float) $order->net_amount;
        $paid = (float) $order->paid_amount;

        return [
            'invoice' => [
                'number' => 'INV-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT),
                'order_id' => $order->id,
                'date' => $order->created_at,
                'billed_by' => optional($order->createdBy)->name,
                'payment_status' => $order->payment_status,
                'cancelled_at' => $order->cancelled_at,
                'payment_modes' => $order->payments->pluck('mode')->unique()->values(),
            ],
            'shop' => [
                'name' => $shop->name,
                'type' => $shop->type_name,
                'address' => $address,
                'phone' => $shop->shop_phone_number,
                'email' => $shop->shop_email,
                'gst_number' => $shop->gst_number,
                'dl_number' => $shop->registration_number,
                'upi_id' => $shop->reg_upi_id,
                'logo' => $shop->logo ? '/storage/'.$shop->logo : null,
            ],
            'customer' => $order->customer ? $order->customer->only(['id', 'name', 'phone', 'address', 'gst_number', 'dl_number']) : null,
            'items' => $items,
            'gst_summary' => $showGst ? $gstSummary : [],
            'totals' => [
                'show_gst' => $showGst,
                'prices_include_tax' => (bool) $order->prices_include_tax,
                'subtotal' => (float) $order->grand_total,
                'discount_percent' => (float) $order->discount,
                'discount' => (float) $order->discount_amount,
                'taxable' => (float) $order->taxable_amount,
                'tax' => (float) $order->tax_amount,
                'round_off' => (float) $order->round_off,
                'net' => $net,
                'paid' => $paid,
                'due' => $order->isCancelled() ? 0 : max(0, round($net - $paid, 2)),
                'total_quantity' => $items->sum('quantity'),
                // "Customer's sales value": what the lines would cost at MRP.
                'mrp_value' => round($items->sum(fn ($i) => ($i['mrp'] ?? 0) * $i['quantity']), 2),
            ],
        ];
    }

    /**
     * Cancel a wrong bill. It stays on record; see OrderCancellationService.
     */
    public function cancel(CancelOrderRequest $request, Order $order, OrderCancellationService $cancellation)
    {
        $data = $request->validated();

        try {
            $notReturned = $cancellation->cancel($order, $request->user(), $data['reason'], $data['paid_action'] ?? null, $data['refund_mode'] ?? null);
        } catch (\RuntimeException $e) {
            return redirect()->back()->withErrors(['paid_action' => $e->getMessage()])->with('error', $e->getMessage());
        }

        $message = "Bill #{$order->id} cancelled.";

        return $notReturned > 0
            ? redirect()->route('orders.show', $order)->with('warning', "{$message} {$notReturned} unit(s) could not be put back: their batch no longer exists. Add them on Stock / Batches.")
            : redirect()->route('orders.show', $order)->with('success', "{$message} Stock is back in its batches.");
    }

    /**
     * What New Bill starts with when correcting an earlier bill (?copy=id).
     * Prices are not copied: the new bill uses today's.
     */
    private function copyOf(int $orderId, Collection $products): ?array
    {
        $order = $orderId > 0 ? Order::with('orderItems.product.universalProduct')->find($orderId) : null;
        if (!$order || Gate::denies('view', $order)) {
            return null;
        }
        $lines = $order->orderItems->toBase()->groupBy('product_id');
        $sellable = $products->pluck('id');

        return [
            'order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'discount' => (float) $order->discount,
            'items' => $lines->only($sellable->all())
                ->map(fn ($rows, $id) => ['product_id' => (int) $id, 'quantity' => $rows->sum('quantity')])->values(),
            'missing' => $lines->except($sellable->all())
                ->map(fn ($rows, $id) => $rows->first()->product?->universalProduct?->name ?? "Product #{$id}")->values(),
        ];
    }
}
