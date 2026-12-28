<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\CustomerLedger;
use App\Models\CustomerRequest;
use App\Http\Requests\CancelOrderRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Services\BillCalculator;
use App\Services\BillProfitService;
use App\Services\CustomerPaymentService;
use App\Services\InvoiceDataService;
use App\Services\OrderBookService;
use App\Services\OrderCancellationService;
use App\Services\OrderReturnService;
use App\Support\GstState;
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
        $isDefaultView = OrderFilters::isDefaultView($request->query());
        $filters = $isDefaultView ? OrderFilters::today() : OrderFilters::from($request->query());
        $shopOrders = fn () => Order::where('shop_id', $currentShopId);
        $filtered = $filters->apply($shopOrders());

        $orders = $filtered->clone()->with(['customer', 'createdBy:id,name'])
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $showProfit = auth()->user()->canManageProfit($currentShopId);
        // Returns count on the day they happen, whenever the bill was made.
        $shopReturns = fn () => OrderReturn::where('shop_id', $currentShopId);
        $filteredReturns = $filters->applyToReturns($shopReturns());
        $since = function (string $preset) use ($profit, $currentShopId, $shopOrders, $shopReturns) {
            $from = OrderFilters::startOfDay(OrderFilters::presets()[$preset][0]);

            return $profit->summary($currentShopId, $shopOrders()->where('created_at', '>=', $from), $shopReturns()->where('created_at', '>=', $from));
        };

        return Inertia::render('Orders/Index', [
            'orders' => $orders,
            'filters' => (object) $filters->toArray(),
            'isDefaultView' => $isDefaultView,
            'presets' => OrderFilters::presets(),
            // Everyone who has made a bill here, even if they have left since.
            'staff' => User::withTrashed()->whereIn('id', $shopOrders()->select('created_by'))->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name]),
            // What the filtered bills add up to, over all pages.
            'summary' => $filters->isEmpty() ? null : $this->totalsOf($filtered, $filteredReturns),
            // The rest is null for members who may not see profit.
            'profits' => $showProfit ? $profit->forShop($currentShopId, $shopOrders()->whereIn('id', $orders->pluck('id'))) : null,
            'filteredProfit' => $showProfit && !$filters->isEmpty() && !$isDefaultView ? $profit->summary($currentShopId, $filtered, $filteredReturns) : null,
            'profitPeriods' => $showProfit && ($filters->isEmpty() || $isDefaultView) ? [
                'today' => $since('Today'),
                'month' => $since('This month'),
            ] : null,
        ]);
    }

    /** Cancelled bills are counted but add nothing to the amounts. */
    private function totalsOf(Builder $orders, Builder $returns): array
    {
        $live = $orders->clone()->notCancelled()->toBase()
            ->selectRaw("COUNT(*) as bills, SUM(net_amount) as amount,
                SUM(CASE WHEN payment_status != 'paid' AND net_amount - returned_amount > paid_amount THEN net_amount - returned_amount - paid_amount ELSE 0 END) as due")
            ->first();

        return [
            'bills' => (int) $live->bills,
            'cancelled' => $orders->clone()->whereNotNull('cancelled_at')->count(),
            'amount' => round((float) $live->amount, 2),
            'returned' => round((float) $returns->clone()->sum('net_amount'), 2),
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
                'universalProduct.medicineCategory',
                'batches' => fn ($q) => $q->inStock()->notExpired()->orderByRaw('expiry_date IS NULL, expiry_date ASC')->orderBy('id'),
            ])
            ->where('shop_id', $currentShopId)
            ->where('is_active', true)
            ->get()
            ->filter(fn (Product $p) => $p->batches->isNotEmpty())
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'universal_product_id' => $p->universal_product_id,
                'name' => optional($p->universalProduct)->name ?? ('Product #'.$p->id),
                'manufacturer' => optional($p->universalProduct)->manufacturer,
                'unit' => $p->unitName(),
                'gst_rate' => $shop->chargeableGstRate((float) (optional($p->universalProduct)->gst_rate ?? 0)),
                'batches' => $p->batches->map(function ($b) use ($p, $shop, $canManageProfit) {
                    $gstRate = (float) (optional($p->universalProduct)->gst_rate ?? 0);
                    $price = $b->priceFor($shop, $p, $gstRate);

                    return [
                        'id' => $b->id,
                        'batch_no' => $b->batch_no,
                        'expiry_date' => $b->expiry_date?->toDateString(),
                        'quantity' => $b->quantity,
                        'rate' => $price['rate'],
                        'rate_source' => $price['source'],
                        // A flag, not the cost itself: cashiers need not see purchase prices.
                        'below_cost' => $b->isBelowCost($price['rate'], $shop, $gstRate),
                        'mrp' => $b->mrp !== null ? (float) $b->mrp : null,
                    ] + ($canManageProfit ? ['cost' => $b->purchase_price !== null ? (float) $b->purchase_price : null] : []);
                })->values(),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $owed = Order::where('shop_id', $currentShopId)->notCancelled()->where('payment_status', '!=', 'paid')
            ->whereNotNull('customer_id')->whereRaw('net_amount - returned_amount > paid_amount')
            ->groupBy('customer_id')->selectRaw('customer_id, SUM(net_amount - returned_amount - paid_amount) as owed')->pluck('owed', 'customer_id');
        $customers = Customer::forShop($currentShopId)
            ->withSum('ledgerEntries', 'amount')
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'state_code', 'dl_number', 'credit_limit'])
            ->map(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'phone' => $c->phone,
                'dl_number' => $c->dl_number,
                'state' => GstState::name($c->state_code),
                'interstate' => $shop->isInterstate($c->state_code),
                'credit_limit' => (float) $c->credit_limit,
                // Null = unlimited credit.
                'credit_ceiling' => self::creditCeiling($shop, $c),
                'balance' => $c->current_balance,
                // Unpaid on earlier bills: a payment on this bill may cover them too.
                'owed' => round((float) ($owed[$c->id] ?? 0), 2),
            ]);

        return Inertia::render('Orders/Create', [
            'products' => $products,
            'copy' => $this->fromRequest((int) $request->query('request'), $products) ?? $this->copyOf((int) $request->query('copy'), $products),
            'customers' => $customers,
            'pricesIncludeTax' => $shop->pricesIncludeTax(),
            'shopType' => $shop->type_name,
            'isWholesale' => $shop->isWholesale(),
            'gstRegistered' => $shop->isGstRegistered(),
            'wholesaleMargin' => $shop->wholesaleMargin(),
            'pricesFromCost' => $shop->pricesFromCost(),
            'usesFormula' => $shop->activeFormula() !== null,
            'canOverrideCredit' => auth()->user()->canOverrideCredit($currentShopId),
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
        $discount = round((float) ($validated['discount'] ?? 0), 2);
        $discountInRupees = ($validated['discount_type'] ?? 'percent') === 'amount';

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

        $phoneOrder = $this->phoneOrder((int) ($validated['customer_request_id'] ?? 0), $currentShopId, $customerId);

        $sold = [];
        $names = [];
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

                $sold[] = [
                    'product_id' => $productId,
                    'batch_id' => $batch->id,
                    'quantity' => $qty,
                    'unit' => $productModel->unitName(),
                    'price' => $rate,
                    'cost_price' => $batch->purchase_price !== null ? (float) $batch->purchase_price : null,
                    'mrp' => $batch->mrp,
                    'gst_rate' => $chargedGstRate,
                ];
                $names[] = (optional($productModel->universalProduct)->name ?? ('#'.$productModel->id))." (batch {$batch->batch_no})";
            }
        }

        // A discount in rupees is shared over the lines, so it needs all of them first.
        $gross = array_map(fn ($item) => round($item['price'] * $item['quantity'], 2), $sold);
        if ($discountInRupees && $discount > round(array_sum($gross) * BillCalculator::MAX_DISCOUNT / 100, 2)) {
            throw new \RuntimeException('The discount is more than '.BillCalculator::MAX_DISCOUNT.'% of the bill.');
        }
        $shares = $discountInRupees ? BillCalculator::shareDiscount($gross, $discount) : [];
        foreach ($sold as $i => $item) {
            $line = BillCalculator::line($item['price'], $item['quantity'], $item['gst_rate'], $discount, $pricesIncludeTax, $shares[$i] ?? null);
            $lines[] = $line;
            if (BillProfitService::losesMoney($line['taxable_amount'], $item['quantity'], $item['cost_price'])) {
                $belowCost[] = $names[$i];
            }
            $orderItems[] = $item + [
                'discount_amount' => $line['discount_amount'],
                'taxable_amount' => $line['taxable_amount'],
                'tax_amount' => $line['tax_amount'],
                'total' => $line['total'],
            ];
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
        // More than the bill pays off the customer's earlier bills.
        $forOldBills = round(max(0, $initialPaidAmount - $netAmount), 2);
        if ($forOldBills > 0) {
            $owed = $customerModel ? app(CustomerPaymentService::class)->outstanding($customerModel) : 0.0;
            if ($owed <= 0) {
                throw new \RuntimeException('Paid amount cannot exceed the bill total.');
            }
            if ($forOldBills > $owed) {
                throw new \RuntimeException('₹'.number_format($initialPaidAmount, 2)." is more than {$customerModel->name} owes: ₹".number_format($netAmount, 2).' for this bill and ₹'.number_format($owed, 2).' for earlier ones.');
            }
            $initialPaidAmount = $netAmount;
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
                if (!auth()->user()->canOverrideCredit($currentShopId)) {
                    throw new \RuntimeException($why.' Only the shop owner can approve going over the limit.');
                }
                $creditOverrideBy = auth()->id();
            }
        }

        $order = Order::create([
            'shop_id' => $currentShopId,
            'customer_id' => $customerId,
            // Where the goods go: over the counter, that is the shop itself.
            'place_of_supply' => $customerModel ? $customerModel->state_code : $shop->gstStateCode(),
            'is_interstate' => $shop->isInterstate($customerModel?->state_code),
            'seller_gstin' => $shop->gst_number ?: null,
            'bill_note' => $shop->bill_note,
            'previous_dues' => $customerModel ? app(CustomerPaymentService::class)->duesForBill($customerModel) : null,
            'customer_request_id' => $phoneOrder?->id,
            'created_by' => auth()->id(),
            'credit_override_by' => $creditOverrideBy,
            'below_cost_approved_by' => $belowCost ? auth()->id() : null,
            'grand_total' => $totals['sub_total'],
            // The % given. A discount in rupees has none: only discount_amount.
            'discount' => $discountInRupees ? 0 : $discount,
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
        if ($phoneOrder) {
            app(OrderBookService::class)->refresh($phoneOrder);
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
                'note' => 'Bill ' . $order->bill_no . ' sale',
            ]);

            // Negative entry: Payment received
            if ($initialPaidAmount > 0) {
                CustomerLedger::create([
                    'shop_id' => $currentShopId,
                    'customer_id' => $customerId,
                    'order_id' => $order->id,
                    'type' => 'payment',
                    'amount' => -1 * $initialPaidAmount,
                    'note' => 'Bill ' . $order->bill_no . ' initial payment',
                ]);
            }

            // An advance from an earlier bill covers this one before it counts as unpaid.
            app(CustomerPaymentService::class)->applyAdvance($customerModel);

            if ($forOldBills > 0) {
                app(CustomerPaymentService::class)->receive($customerModel, $forOldBills, $validated['payment_mode'] ?? 'cash', $validated['payment_reference'] ?? null);
            }
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Order $order, BillProfitService $profit, OrderReturnService $returns)
    {
        Gate::authorize('view', $order);

        $order->load(['createdBy', 'creditOverrideBy:id,name', 'belowCostApprovedBy:id,name', 'cancelledBy:id,name', 'customer', 'payments', 'ledgerEntries', 'orderItems.product.universal_product',
            // Never the whole batch: it holds the purchase price.
            'orderItems.batch:id,batch_no,expiry_date', 'returns.items', 'returns.createdBy:id,name']);
        $lines = $returns->lines($order);

        // Worked out on its own copy, so the page's order doesn't gain batch costs.
        $showProfit = auth()->user()->canManageProfit((int) $order->shop_id);

        return Inertia::render('Orders/Show', [
            'order' => $order,
            'lines' => $lines,
            'placeOfSupply' => $order->seller_gstin ? GstState::label($order->place_of_supply) : null,
            'canReturn' => !$order->isCancelled() && $lines->contains(fn ($l) => $l['returned'] < $l['sold']) && Gate::allows('returnItems', $order),
            'canCancel' => !$order->isCancelled() && $order->returns->isEmpty() && Gate::allows('cancel', $order),
            // A cancelled bill earned nothing.
            'profit' => $showProfit && !$order->isCancelled() ? $profit->forOrder(Order::findOrFail($order->id)) : null,
        ]);
    }

    /**
     * Printable tax invoice for an order.
     */
    public function invoice(Order $order, InvoiceDataService $invoices)
    {
        Gate::authorize('view', $order);

        return Inertia::render('Orders/Invoice', $invoices->forOrder($order));
    }

    /**
     * Several invoices on one page, to print them in one go.
     * ?ids=1,2,3 — only this shop's orders; at most 50 at a time.
     */
    public function invoices(Request $request, InvoiceDataService $invoices)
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

        $sheets = $orders->map(function (Order $order) use ($invoices) {
            Gate::authorize('view', $order);

            return $invoices->forOrder($order);
        })->values();

        return Inertia::render('Orders/Invoices', ['invoices' => $sheets]);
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

        $message = "Bill {$order->bill_no} cancelled.";

        return $notReturned > 0
            ? redirect()->route('orders.show', $order)->with('warning', "{$message} {$notReturned} unit(s) could not be put back: their batch no longer exists. Add them on Stock / Batches.")
            : redirect()->route('orders.show', $order)->with('success', "{$message} Stock is back in its batches.");
    }

    /** The open phone order a new bill supplies, locked, or null when it isn't for one. */
    private function phoneOrder(int $id, int $shopId, ?int $customerId): ?CustomerRequest
    {
        if ($id === 0) {
            return null;
        }
        $phoneOrder = CustomerRequest::where('shop_id', $shopId)->where('customer_id', $customerId)->find($id);
        if (!$phoneOrder) {
            throw new \RuntimeException('That phone order belongs to another customer. Open it again and press Make bill.');
        }

        try {
            return app(OrderBookService::class)->lockOpen($phoneOrder);
        } catch (\DomainException $e) {
            throw new \RuntimeException($e->getMessage().' Someone may have billed it already.');
        }
    }

    /**
     * What New Bill starts with when supplying a phone order (?request=id): what
     * is still to be supplied, as far as the stock goes.
     */
    private function fromRequest(int $requestId, Collection $products): ?array
    {
        $phoneOrder = $requestId > 0
            ? CustomerRequest::with('items')->where('shop_id', $this->getCurrentShopId())->open()->find($requestId)
            : null;
        if (!$phoneOrder) {
            return null;
        }
        $products = $products->keyBy('universal_product_id');
        $items = $missing = [];
        foreach ($phoneOrder->items->where('left', '>', 0) as $item) {
            $product = $products->get($item->universal_product_id);
            $quantity = min($item->left, $product ? $product['batches']->sum('quantity') : 0);
            if ($quantity > 0) {
                $items[] = ['product_id' => $product['id'], 'quantity' => $quantity];
            }
            if ($quantity < $item->left) {
                $missing[] = "{$item->name} × ".($item->left - $quantity);
            }
        }

        return [
            'request' => $phoneOrder->only(['id', 'number', 'note']),
            'promised' => $phoneOrder->items->whereNotNull('promised_price')->map->only(['name', 'promised_price'])->values(),
            'customer_id' => $phoneOrder->customer_id,
            'discount_type' => 'percent',
            'discount' => 0,
            'items' => $items,
            'missing' => $missing,
        ];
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
            'bill_no' => $order->bill_no,
            'customer_id' => $order->customer_id,
            // The corrected bill supplies the same phone order.
            'request' => $order->customerRequest?->isOpen() ? $order->customerRequest->only(['id', 'number']) : null,
            ...((float) $order->discount == 0 && (float) $order->discount_amount > 0
                ? ['discount_type' => 'amount', 'discount' => (float) $order->discount_amount]
                : ['discount_type' => 'percent', 'discount' => (float) $order->discount]),
            'items' => $lines->only($sellable->all())
                ->map(fn ($rows, $id) => ['product_id' => (int) $id, 'quantity' => $rows->sum('quantity')])->values(),
            'missing' => $lines->except($sellable->all())
                ->map(fn ($rows, $id) => $rows->first()->product?->universalProduct?->name ?? "Product #{$id}")->values(),
        ];
    }
}
