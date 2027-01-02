<?php

namespace App\Services;

use App\Models\Shop;
use App\Models\UniversalProduct;
use Illuminate\Support\Str;

/**
 * Products a shop owner adds because the catalogue has none. Only their shop
 * sees them, until a super admin approves them for every shop.
 */
class OwnProductService
{
    /** @throws \DomainException when the shop already has this product to choose from */
    public function add(Shop $shop, array $data): UniversalProduct
    {
        $this->refuseSame($shop->id, $data);

        return UniversalProduct::create($data + [
            'slug' => UniversalProduct::uniqueSlug($data['name'], $data['manufacturer'] ?? null),
            'shop_id' => $shop->id,
            'is_active' => false,
            'verified' => false,
        ]);
    }

    /** @throws \DomainException */
    public function update(UniversalProduct $product, array $data): void
    {
        $this->refuseSame($product->shop_id, $data, $product->id);
        $product->update($data + [
            'slug' => UniversalProduct::uniqueSlug($data['name'], $data['manufacturer'] ?? null, $product->id),
        ]);
    }

    /** @throws \DomainException when the catalogue already has the same product */
    public function approve(UniversalProduct $product): void
    {
        if ($same = $this->same(0, $product->name, $product->manufacturer, $product->id)) {
            throw new \DomainException("The catalogue already has {$same->name} (#{$same->id}), so this one stays private.");
        }
        $product->update(['is_active' => true, 'verified' => true]);
    }

    private function refuseSame(int $shopId, array $data, ?int $except = null): void
    {
        if ($same = $this->same($shopId, $data['name'], $data['manufacturer'] ?? null, $except)) {
            throw new \DomainException("{$same->name} is already in the list. Search for it instead.");
        }
    }

    /** One the shop can already choose with this name and manufacturer, however it is spelled. */
    private function same(int $shopId, string $name, ?string $manufacturer, ?int $except): ?UniversalProduct
    {
        // Slugs are made from both, so they find the few worth comparing.
        $slug = Str::slug(trim($name.' '.$manufacturer)) ?: 'product';
        $key = UniversalProductImport::key($name, $manufacturer);

        return UniversalProduct::availableTo($shopId)
            ->where(fn ($q) => $q->where('slug', $slug)->orWhere('slug', 'like', $slug.'-%'))
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->get(['id', 'name', 'manufacturer'])
            ->first(fn ($p) => UniversalProductImport::key($p->name, $p->manufacturer) === $key);
    }
}
