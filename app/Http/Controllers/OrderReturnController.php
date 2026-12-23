<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderReturnRequest;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Services\InvoiceDataService;
use App\Services\OrderReturnService;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class OrderReturnController extends Controller
{
    public function store(StoreOrderReturnRequest $request, Order $order, OrderReturnService $returns)
    {
        $data = $request->validated();

        try {
            [$return, $lost] = $returns->process($order, $request->user(), $data['items'], $data['reason'], $data['paid_action'] ?? null, $data['refund_mode'] ?? null);
        } catch (\RuntimeException $e) {
            return redirect()->back()->withErrors(['return' => $e->getMessage()])->with('error', $e->getMessage());
        }

        $money = fn ($v) => '₹'.number_format((float) $v, 2);
        $message = "{$return->label} saved: {$money($return->net_amount)} returned."
            .((float) $return->refund_amount > 0 ? " Give the customer {$money($return->refund_amount)}." : '');

        return $lost > 0
            ? redirect()->route('orders.show', $order)->with('warning', "{$message} {$lost} unit(s) could not go back to stock: their batch no longer exists. Add them on Stock / Batches.")
            : redirect()->route('orders.show', $order)->with('success', $message);
    }

    /** Printable return slip, or credit note when GST was charged. */
    public function show(OrderReturn $orderReturn, InvoiceDataService $invoices)
    {
        Gate::authorize('view', $orderReturn->order);

        return Inertia::render('Orders/Invoice', $invoices->forReturn($orderReturn));
    }
}
