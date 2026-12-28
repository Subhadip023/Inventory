<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use App\Models\Shop;
use App\Repositories\CityRepository;
use App\Repositories\StateRepository;
use App\Support\GstState;
use Illuminate\Support\Collection;

/** Data for printed bills and return slips (Components/Invoice/InvoiceSheet). */
class InvoiceDataService
{
    /** Earlier unpaid bills named on a bill, so the list stays on one or two lines. */
    private const PREVIOUS_BILLS = 3;

    private const ITEM = ['product.universalProduct', 'batch'];

    /**
     * Everything the printed invoice needs for one order.
     */
    public function forOrder(Order $order): array
    {
        $order->load(['shop', 'customer', 'createdBy', 'payments', ...array_map(fn ($r) => "orderItems.{$r}", self::ITEM)]);
        $items = $order->orderItems->map(fn (OrderItem $item) => $this->line($item, (int) $item->quantity, $item))->values();

        return $this->sheet($order, $items, (float) $order->tax_amount, [
            'number' => $order->bill_no,
            'order_id' => $order->id,
            'date' => $order->created_at,
            'billed_by' => optional($order->createdBy)->name,
            'payment_status' => $order->payment_status,
            'cancelled_at' => $order->cancelled_at,
            'note' => $order->bill_note,
            'payment_modes' => $order->payments->pluck('mode')->unique()->values(),
        ], [
            'subtotal' => (float) $order->grand_total,
            'discount' => (float) $order->discount_amount,
            'taxable' => (float) $order->taxable_amount,
            'round_off' => (float) $order->round_off,
            'net' => (float) $order->net_amount,
            'returned' => (float) $order->returned_amount,
            'paid' => (float) $order->paid_amount,
            'due' => $order->due(),
            // Part of "paid" that came from money the customer already had with the shop.
            'advance_used' => min((float) $order->advance_used, (float) $order->paid_amount),
            'previous' => $this->previousBalance($order),
            // "Customer's sales value": what the lines would cost at MRP.
            'mrp_value' => round($items->sum(fn ($i) => ($i['mrp'] ?? 0) * $i['quantity']), 2),
        ]);
    }

    /**
     * What the customer owed on earlier bills when this one was made, and how much of
     * that has been settled since: a reprint must not ask for money already paid.
     */
    private function previousBalance(Order $order): ?array
    {
        $dues = collect($order->previous_dues);
        if ($dues->isEmpty() || $order->isCancelled()) {
            return null;
        }
        $now = Order::where('shop_id', $order->shop_id)->findMany($dues->pluck('id'))->keyBy('id');

        return [
            'bills' => $dues->take(self::PREVIOUS_BILLS)->map(fn ($d) => ['due' => (float) $d['due']] + $d)->all(),
            'more' => max(0, $dues->count() - self::PREVIOUS_BILLS),
            'amount' => round($dues->sum('due'), 2),
            'settled' => round($dues->sum(fn ($d) => $d['due'] - min($d['due'], $now->get($d['id'])?->due() ?? 0)), 2),
        ];
    }

    /** The same sheet for a return: a credit note when GST is involved, else a return slip. */
    public function forReturn(OrderReturn $return): array
    {
        $return->load(['createdBy', 'order.shop', 'order.customer', ...array_map(fn ($r) => "items.orderItem.{$r}", self::ITEM)]);
        $order = $return->order;
        $items = $return->items->map(fn (OrderReturnItem $row) => $this->line($row->orderItem, $row->quantity, $row))->values();
        [$net, $refund, $kept] = [(float) $return->net_amount, (float) $return->refund_amount, (float) $return->kept_amount];

        $sheet = $this->sheet($order, $items, (float) $return->tax_amount, [
            'number' => $return->label,
            'order_id' => $order->id,
            'date' => $return->created_at,
            'billed_by' => optional($return->createdBy)->name,
            'payment_modes' => [],
            'against' => ['number' => $order->bill_no, 'date' => $order->created_at],
            'reason' => $return->reason,
        ], [
            'subtotal' => (float) $return->grand_total,
            'discount' => (float) $return->discount_amount,
            'taxable' => (float) $return->taxable_amount,
            'round_off' => (float) $return->round_off,
            'net' => $net,
            'returned' => 0,
            'paid' => 0,
            'due' => 0,
            'mrp_value' => 0,
            'settled' => collect([
                ['label' => 'Taken off balance due', 'value' => round($net - $refund - $kept, 2)],
                ['label' => 'Refunded ('.($return->refund_mode === 'online' ? 'online/UPI' : 'cash').')', 'value' => $refund],
                ['label' => 'Kept on account', 'value' => $kept],
            ])->filter(fn ($r) => $r['value'] > 0)->values(),
        ]);
        $sheet['invoice']['title'] = $sheet['totals']['show_gst'] ? 'Credit Note' : 'Return Slip';

        return $sheet;
    }

    private function sheet(Order $order, Collection $items, float $tax, array $document, array $totals): array
    {
        $shop = $order->shop;

        // By the GSTIN the bill was made under, so registering later changes no earlier
        // bill. Bills that charged GST always show it, to add up to what was paid.
        $showGst = $order->seller_gstin !== null || $tax > 0;

        return [
            'invoice' => $document,
            'place_of_supply' => $showGst ? GstState::label($order->place_of_supply) : null,
            // IGST in place of CGST + SGST. Returns follow their bill.
            'is_interstate' => (bool) $order->is_interstate,
            'shop' => ['gst_number' => $order->seller_gstin] + $this->shopDetails($shop),
            'customer' => $order->customer ? $order->customer->only(['id', 'name', 'phone', 'address', 'gst_number', 'dl_number']) : null,
            'items' => $items,
            'gst_summary' => $showGst ? $this->gstSummary($items) : [],
            'totals' => $totals + [
                'show_gst' => $showGst,
                'prices_include_tax' => (bool) $order->prices_include_tax,
                'discount_percent' => (float) $order->discount,
                'tax' => $tax,
                'total_quantity' => $items->sum('quantity'),
            ],
        ];
    }

    /** One line; $amounts is the bill's item or the returned part of it. */
    private function line(OrderItem $item, int $quantity, OrderItem|OrderReturnItem $amounts): array
    {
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
            'quantity' => $quantity,
            'unit' => $item->unit,
            'rate' => (float) $item->price,
            'gst_rate' => (float) $item->gst_rate,
            'discount' => (float) $amounts->discount_amount,
            'taxable' => (float) $amounts->taxable_amount,
            'tax' => (float) $amounts->tax_amount,
            'amount' => (float) $amounts->total,
        ];
    }

    private function gstSummary(Collection $items): Collection
    {
        // GST per rate, split equally into CGST + SGST. A sale to another state prints the whole as IGST.
        return $items->groupBy('gst_rate')->map(function ($rows, $rate) {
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
    }

    private function shopDetails(Shop $shop): array
    {
        $address = collect([
            trim(($shop->street_number ?? '').' '.($shop->street_name ?? '')),
            $shop->landmark,
            CityRepository::get_city_name($shop->city),
            trim(StateRepository::get_state_name($shop->state).' '.($shop->pincode ?? '')),
        ])->map(fn ($p) => trim((string) $p))->filter()->implode(', ');

        return [
            'name' => $shop->name,
            'type' => $shop->type_name,
            'address' => $address,
            'phone' => $shop->shop_phone_number,
            'email' => $shop->shop_email,
            'dl_number' => $shop->registration_number,
            'upi_id' => $shop->reg_upi_id,
            'logo' => $shop->logo ? '/storage/'.$shop->logo : null,
        ];
    }
}
