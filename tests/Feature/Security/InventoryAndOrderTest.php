<?php

namespace Tests\Feature\Security;

use App\Models\Batch;
use App\Models\CustomerLedger;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryAndOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->shop = Shop::factory()->create(['user_id' => $this->owner->id]);
        $this->shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);
    }

    private function actingInShop(?User $user = null, ?Shop $shop = null)
    {
        return $this->actingAs($user ?? $this->owner)
            ->withSession(['current_shop' => ($shop ?? $this->shop)->id]);
    }

    private function productWithStock(int $qty, float $price = 10.0, ?Shop $shop = null): Product
    {
        $shop ??= $this->shop;
        $product = Product::factory()->create(['shop_id' => $shop->id, 'price' => $price]);
        Batch::create(['shop_id' => $shop->id, 'product_id' => $product->id, 'batch_no' => 'B1', 'quantity' => $qty]);

        return $product;
    }

    public function test_product_can_be_created_with_opening_stock(): void
    {
        $up = UniversalProduct::factory()->create();

        // Products are added with their first stock batch.
        $this->actingInShop()->post(route('batches.store'), [
            'universal_product_id' => $up->id,
            'batch_no' => 'OPENING', 'selling_price' => 12.5, 'quantity' => 7,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $product = Product::where('universal_product_id', $up->id)->firstOrFail();
        $this->assertSame($up->id, $product->universal_product_id);
        $this->assertSame($this->shop->id, (int) $product->shop_id);
        $this->assertSame('12.50', $product->price);
        $this->assertSame(7, $product->quantity);
    }

    public function test_session_shop_is_not_trusted_without_membership(): void
    {
        $outsider = User::factory()->create();

        $this->actingInShop($outsider)->get('/store/products')->assertForbidden();
        $this->actingInShop($outsider)->get('/orders')->assertForbidden();
        $this->actingInShop($outsider)->get('/store/batches')->assertForbidden();
    }

    public function test_cannot_edit_or_delete_product_from_another_shop(): void
    {
        $otherOwner = User::factory()->create();
        $otherShop = Shop::factory()->create(['user_id' => $otherOwner->id]);
        $otherShop->users()->attach($otherOwner->id, ['role' => ShopUser::Shop_ROLES['owner']]);
        $foreign = $this->productWithStock(5, 10, $otherShop);

        $this->actingInShop()->get("/store/products/{$foreign->id}/edit")->assertForbidden();
        $this->actingInShop()->put("/store/products/{$foreign->id}", ['sku' => 'x', 'price' => 0])->assertForbidden();
        $this->actingInShop()->delete("/store/products/{$foreign->id}")->assertForbidden();

        $this->assertNotSoftDeleted($foreign);
    }

    public function test_order_uses_server_price_and_decrements_stock(): void
    {
        $product = $this->productWithStock(10, 25.0);

        $this->actingInShop()->post('/orders', [
            // Client-sent price must be ignored.
            'items' => [['product' => ['value' => $product->id, 'price' => 0.01], 'quantity' => 4]],
            'tax' => 0, 'discount' => 0,
        ])->assertRedirect(route('orders.index'));

        $order = Order::firstOrFail();
        $this->assertSame('100.00', $order->grand_total);
        $this->assertSame(6, $product->fresh()->quantity);
        $this->assertSame('paid', $order->payment_status);
    }

    public function test_order_cannot_oversell_stock(): void
    {
        $product = $this->productWithStock(2);

        $this->actingInShop()->post('/orders', [
            'items' => [['product' => ['value' => $product->id], 'quantity' => 5]],
            'tax' => 0, 'discount' => 0,
        ])->assertSessionHas('error');

        $this->assertSame(0, Order::count());
        $this->assertSame(2, $product->fresh()->quantity);
    }

    public function test_expired_batches_are_not_sold(): void
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id, 'price' => 5]);
        Batch::create(['shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'OLD',
            'quantity' => 10, 'expiry_date' => now()->subDay()]);

        $this->actingInShop()->post('/orders', [
            'items' => [['product' => ['value' => $product->id], 'quantity' => 1]],
            'tax' => 0, 'discount' => 0,
        ])->assertSessionHas('error');

        $this->assertSame(0, Order::count());
    }

    public function test_discount_and_overpayment_are_bounded_and_tax_is_not_client_controlled(): void
    {
        $product = $this->productWithStock(10, 10);
        $item = [['product' => ['value' => $product->id], 'quantity' => 1]];

        $this->actingInShop()->post('/orders', ['items' => $item, 'discount' => 95])
            ->assertSessionHasErrors('discount');

        $this->actingInShop()->post('/orders', ['items' => $item, 'discount' => 0, 'paid_amount' => 999])
            ->assertSessionHas('error');

        $this->assertSame(0, Order::count());
        $this->assertSame(10, $product->fresh()->quantity);

        // A client-sent tax rate is ignored; GST comes from the catalogue (none here).
        $this->actingInShop()->post('/orders', ['items' => $item, 'tax' => 5000, 'discount' => 0])
            ->assertSessionHasNoErrors();
        $this->assertSame('10.00', Order::firstOrFail()->net_amount);
    }

    public function test_cancelling_order_restores_stock_and_clears_balance(): void
    {
        $product = $this->productWithStock(10, 10);
        $customer = \App\Models\Customer::create(['shop_id' => $this->shop->id, 'name' => 'C']);

        $this->actingInShop()->post('/orders', [
            'customer_id' => $customer->id,
            'items' => [['product' => ['value' => $product->id], 'quantity' => 3]],
            'tax' => 0, 'discount' => 0, 'paid_amount' => 10,
        ])->assertRedirect(route('orders.index'));

        $order = Order::firstOrFail();
        $this->assertSame(7, $product->fresh()->quantity);
        $this->assertSame(2, CustomerLedger::where('order_id', $order->id)->count());

        $this->actingInShop()->post("/orders/{$order->id}/cancel", ['reason' => 'Wrong bill', 'paid_action' => 'refund'])->assertRedirect(route('orders.show', $order));

        $this->assertSame(10, $product->fresh()->quantity);
        // The history stays; it just adds up to nothing owed.
        $this->assertSame(4, CustomerLedger::where('order_id', $order->id)->count());
        $this->assertSame(0.0, $customer->fresh()->current_balance);
    }
}
