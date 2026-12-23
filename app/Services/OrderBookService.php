<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\CustomerRequest;
use App\Models\CustomerRequestItem;
use App\Models\OrderItem;
use App\Models\Shop;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderBookService
{
    /** @param array $data validated by CustomerRequestRequest */
    public function create(int $shopId, User $by, array $data): CustomerRequest
    {
        return DB::transaction(function () use ($shopId, $by, $data) {
            // Locked so two calls taken at once can't get the same number.
            Shop::lockForUpdate()->findOrFail($shopId);
            $request = CustomerRequest::create([
                'shop_id' => $shopId,
                'customer_id' => $data['customer_id'],
                'created_by' => $by->id,
                'number' => 1 + (int) CustomerRequest::where('shop_id', $shopId)->max('number'),
                'needed_by' => $data['needed_by'] ?? null,
                'note' => $data['note'] ?? null,
            ]);
            $this->saveItems($request, $data['items']);

            return $request;
        });
    }

    /** @throws \DomainException when it is already finished */
    public function update(CustomerRequest $request, array $data): void
    {
        DB::transaction(function () use ($request, $data) {
            $request = $this->lockOpen($request);
            $request->update(['needed_by' => $data['needed_by'] ?? null, 'note' => $data['note'] ?? null]);
            $request->items()->delete();
            $this->saveItems($request, $data['items']);
            $this->refresh($request);
        });
    }

    /** @throws \DomainException when it is already finished */
    public function cancel(CustomerRequest $request, string $reason): void
    {
        DB::transaction(fn () => $this->lockOpen($request)->update(['status' => 'cancelled', 'cancel_reason' => $reason]));
    }

    /** @throws \DomainException when it is already finished */
    public function lockOpen(CustomerRequest $request): CustomerRequest
    {
        $request = CustomerRequest::lockForUpdate()->findOrFail($request->id);
        if (! $request->isOpen()) {
            throw new \DomainException("Phone order {$request->number} is already {$request->status}.");
        }

        return $request;
    }

    /**
     * Count again what the request's bills have supplied. Called whenever one is
     * made or cancelled, so a cancelled bill puts the request back to waiting.
     */
    public function refresh(CustomerRequest $request): void
    {
        $supplied = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.customer_request_id', $request->id)
            ->whereNull('orders.cancelled_at')
            ->groupBy('products.universal_product_id')
            ->selectRaw('products.universal_product_id as id, SUM(order_items.quantity) as units')
            ->pluck('units', 'id');

        $items = $request->items()->get();
        foreach ($items as $item) {
            $item->update(['supplied_quantity' => min($item->quantity, (int) $supplied->get($item->universal_product_id, 0))]);
        }

        if ($request->status !== 'cancelled') {
            $request->update(['status' => match (true) {
                $items->sum('left') === 0 => 'supplied',
                $items->sum('supplied_quantity') > 0 => 'partial',
                default => 'waiting',
            }]);
        }
    }

    /**
     * Units that can be sold now, by catalogue medicine: in stock, not expired,
     * and of an active product, like the New Bill page.
     *
     * @return Collection<int, int>
     */
    public function stock(int $shopId): Collection
    {
        return Batch::query()->inStock()->notExpired()
            ->join('products', 'products.id', '=', 'batches.product_id')
            ->where('batches.shop_id', $shopId)
            ->where('products.is_active', true)
            ->whereNull('products.deleted_at')
            ->groupBy('products.universal_product_id')
            ->selectRaw('products.universal_product_id as id, SUM(batches.quantity) as units')
            ->pluck('units', 'id')
            ->map(fn ($units) => (int) $units);
    }

    /**
     * Everything open requests still need, against the stock: what to buy first on top.
     *
     * @return Collection<int, array{name: string, manufacturer: ?string, in_catalogue: bool, needed: int, stock: int, buy: int, needed_by: ?string, for: Collection}>
     */
    public function buyingList(int $shopId): Collection
    {
        $stock = $this->stock($shopId);

        return CustomerRequestItem::with(['request.customer:id,name', 'universalProduct:id,name,manufacturer'])
            ->whereHas('request', fn ($q) => $q->where('shop_id', $shopId)->open())
            ->get()
            ->filter(fn (CustomerRequestItem $i) => $i->left > 0)
            ->groupBy(fn (CustomerRequestItem $i) => $i->universal_product_id ?? 'typed:'.mb_strtolower($i->name))
            ->map(function (Collection $items) use ($stock) {
                $first = $items->first();
                $needed = $items->sum('left');
                $have = (int) $stock->get($first->universal_product_id, 0);

                return [
                    'name' => $first->universalProduct->name ?? $first->name,
                    'manufacturer' => $first->universalProduct?->manufacturer,
                    'in_catalogue' => $first->universal_product_id !== null,
                    'needed' => $needed,
                    'stock' => $have,
                    'buy' => max(0, $needed - $have),
                    'needed_by' => $items->map(fn ($i) => $i->request->needed_by?->toDateString())->filter()->min(),
                    'for' => $items->map(fn ($i) => [
                        'request_id' => $i->request->id, 'customer' => $i->request->customer->name, 'left' => $i->left,
                    ])->values(),
                ];
            })
            ->sortBy([fn ($a, $b) => ($b['buy'] > 0) <=> ($a['buy'] > 0), fn ($a, $b) => ($a['needed_by'] ?? '9999') <=> ($b['needed_by'] ?? '9999'), fn ($a, $b) => strcasecmp($a['name'], $b['name'])])
            ->values();
    }

    private function saveItems(CustomerRequest $request, array $items): void
    {
        $names = UniversalProduct::whereIn('id', array_filter(array_column($items, 'universal_product_id')))->pluck('name', 'id');
        foreach ($items as $item) {
            $id = $item['universal_product_id'] ?? null;
            $request->items()->create([
                'universal_product_id' => $id,
                'name' => $id ? $names[$id] : $item['name'],
                'quantity' => $item['quantity'],
                'promised_price' => $item['promised_price'] ?? null,
            ]);
        }
    }
}
