<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrderBookTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $staff;

    private Shop $shop;

    private Customer $customer;

    private Batch $dolo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->shop = $this->makeShop($this->owner);
        $this->staff = User::factory()->create();
        $this->shop->users()->attach($this->staff->id, ['role' => ShopUser::Shop_ROLES['staff']]);
        $this->customer = $this->makeCustomer('Asha Medical');
        $this->dolo = $this->makeBatch('Dolo 650', 40);
    }

    private function makeShop(User $owner): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $owner->id, 'type' => Shop::TYPE_WHOLESALE]);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    private function makeCustomer(string $name): Customer
    {
        return Customer::create(['shop_id' => $this->shop->id, 'name' => $name, 'dl_number' => 'DL-1', 'credit_limit' => 0]);
    }

    private function makeBatch(string $name, int $quantity, array $attrs = []): Batch
    {
        $item = UniversalProduct::factory()->create(['name' => $name, 'gst_rate' => 5]);
        $product = Product::factory()->create(['shop_id' => $this->shop->id, 'universal_product_id' => $item->id, 'is_active' => true]);

        return Batch::create($attrs + [
            'shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'B1', 'quantity' => $quantity,
            'expiry_date' => now()->addYear(), 'purchase_price' => 10, 'selling_price' => 15, 'mrp' => 20,
        ]);
    }

    private function in(?User $as = null)
    {
        return $this->actingAs($as ?? $this->staff)->withSession(['current_shop' => $this->shop->id]);
    }

    private function line(Batch $batch, int $quantity, array $attrs = []): array
    {
        return $attrs + ['universal_product_id' => $batch->product->universal_product_id, 'quantity' => $quantity];
    }

    private function phoneOrder(array $items, array $attrs = []): CustomerRequest
    {
        $this->in()->post('/order-book', $attrs + ['customer_id' => $this->customer->id, 'items' => $items])->assertSessionHasNoErrors();

        return CustomerRequest::latest('id')->firstOrFail();
    }

    private function bill(CustomerRequest $for, Batch $batch, int $quantity, ?Customer $customer = null)
    {
        return $this->in()->post('/orders', [
            'customer_id' => ($customer ?? $this->customer)->id, 'customer_request_id' => $for->id, 'discount' => 0,
            'items' => [['product' => ['value' => $batch->product_id], 'quantity' => $quantity]],
        ]);
    }

    public function test_staff_can_note_a_phone_order_without_touching_stock(): void
    {
        $tomorrow = now()->addDay()->toDateString();
        $order = $this->phoneOrder([$this->line($this->dolo, 100, ['promised_price' => 14]), ['name' => 'New cough syrup', 'quantity' => 5]], ['needed_by' => $tomorrow]);

        $this->assertSame([1, 'waiting', $tomorrow], [$order->number, $order->status, $order->needed_by->toDateString()]);
        $this->assertSame(['Dolo 650', 'New cough syrup'], $order->items->pluck('name')->all());
        $this->assertSame(40, $this->dolo->fresh()->quantity);
        $this->assertSame(2, $this->phoneOrder([$this->line($this->dolo, 1)])->number);

        $this->in()->get("/order-book/{$order->id}")->assertInertia(fn (Assert $p) => $p->component('OrderBook/Show')
            ->where('request.items.0.stock', 40)->where('request.items.1.stock', 0)->where('isOpen', true));
    }

    public function test_make_bill_starts_with_what_is_in_stock(): void
    {
        $order = $this->phoneOrder([$this->line($this->dolo, 100, ['promised_price' => 14]), ['name' => 'New cough syrup', 'quantity' => 5]]);

        $this->in()->get("/orders/create?request={$order->id}")->assertInertia(fn (Assert $p) => $p
            ->where('copy.customer_id', $this->customer->id)
            ->where('copy.items', [['product_id' => $this->dolo->product_id, 'quantity' => 40]])
            ->where('copy.missing', ['Dolo 650 × 60', 'New cough syrup × 5'])
            ->where('copy.promised.0.promised_price', '14.00'));
    }

    public function test_bills_supply_it_bit_by_bit_and_cancelling_one_reopens_it(): void
    {
        $order = $this->phoneOrder([$this->line($this->dolo, 60)]);

        $this->bill($order, $this->dolo, 40)->assertSessionMissing('error');
        $this->assertSame(['partial', 20], [$order->fresh()->status, $order->items()->first()->left]);

        $this->dolo->update(['quantity' => 30]);
        $this->bill($order, $this->dolo, 30)->assertSessionMissing('error'); // ten more than asked
        $this->assertSame(['supplied', 0], [$order->fresh()->status, $order->items()->first()->left]);

        $last = Order::latest('id')->first();
        $this->in($this->owner)->post("/orders/{$last->id}/cancel", ['reason' => 'Wrong', 'paid_action' => 'refund'])->assertSessionHasNoErrors();
        $this->assertSame(['partial', 20], [$order->fresh()->status, $order->items()->first()->left]);

        // Copying the cancelled bill supplies the same phone order.
        $this->in()->get("/orders/create?copy={$last->id}")->assertInertia(fn (Assert $p) => $p->where('copy.request.id', $order->id));
    }

    public function test_a_finished_or_someone_elses_phone_order_cannot_be_billed(): void
    {
        $order = $this->phoneOrder([$this->line($this->dolo, 10)]);
        $this->bill($order, $this->dolo, 10, $this->makeCustomer('Other'))->assertSessionHas('error');
        $this->bill($order, $this->dolo, 10)->assertSessionMissing('error');
        $this->bill($order, $this->dolo, 10)->assertSessionHas('error');

        $this->assertSame(1, Order::count());
        $this->assertSame(30, $this->dolo->fresh()->quantity);
    }

    public function test_buying_list_adds_everyone_up_and_takes_off_stock(): void
    {
        $crocin = $this->makeBatch('Crocin', 500);
        $this->makeBatch('Expired', 100, ['expiry_date' => now()->subDay()]);
        $expired = Batch::latest('id')->first();
        foreach ([50, 30, 20] as $n => $quantity) {
            $this->customer = $this->makeCustomer("Shop {$n}");
            $this->phoneOrder([$this->line($this->dolo, $quantity)], ['needed_by' => now()->addDays(5 - $n)->toDateString()]);
        }
        $this->phoneOrder([$this->line($crocin, 5), $this->line($expired, 7), ['name' => 'Syrup X', 'quantity' => 2]]);
        $this->phoneOrder([['name' => 'syrup x', 'quantity' => 3]]);
        $gone = $this->phoneOrder([$this->line($this->dolo, 999)]);
        $this->in()->post("/order-book/{$gone->id}/cancel", ['reason' => 'Changed mind'])->assertSessionHasNoErrors();

        $this->in()->get('/order-book/buying')->assertInertia(fn (Assert $p) => $p->component('OrderBook/Buying')->has('items', 4)
            ->where('items.0.name', 'Dolo 650')->where('items.0.needed', 100)->where('items.0.stock', 40)->where('items.0.buy', 60)
            ->where('items.0.needed_by', now()->addDays(3)->toDateString())->has('items.0.for', 3)
            ->where('items.1.name', 'Expired')->where('items.1.buy', 7)
            ->where('items.2.name', 'Syrup X')->where('items.2.buy', 5)->where('items.2.in_catalogue', false)
            ->where('items.3.name', 'Crocin')->where('items.3.buy', 0));
    }

    public function test_it_can_be_edited_while_open(): void
    {
        $order = $this->phoneOrder([$this->line($this->dolo, 60)]);
        $this->bill($order, $this->dolo, 40);

        $this->in()->put("/order-book/{$order->id}", ['items' => [$this->line($this->dolo, 40)]])->assertSessionHasNoErrors();
        $this->assertSame('supplied', $order->fresh()->status);
        $this->in()->put("/order-book/{$order->id}", ['items' => [$this->line($this->dolo, 90)]])->assertSessionHas('error');
        $this->assertSame(40, $order->items()->sole()->quantity);
    }

    public function test_list_shows_open_ones_first_needed_first(): void
    {
        $later = $this->phoneOrder([$this->line($this->dolo, 10)], ['needed_by' => now()->addDays(9)->toDateString()]);
        $noDate = $this->phoneOrder([$this->line($this->dolo, 90)]);
        $soon = $this->phoneOrder([$this->line($this->dolo, 10)], ['needed_by' => now()->addDay()->toDateString()]);
        $done = $this->phoneOrder([$this->line($this->dolo, 1)]);
        $this->bill($done, $this->dolo, 1);

        $this->in()->get('/order-book')->assertInertia(fn (Assert $p) => $p->has('requests.data', 3)->where('order_book_count', 3)
            ->where('requests.data.0.id', $soon->id)->where('requests.data.1.id', $later->id)->where('requests.data.2.id', $noDate->id)
            ->where('requests.data.0.ready', ['lines' => 1, 'of' => 1])->where('requests.data.2.ready', ['lines' => 0, 'of' => 1]));
        $this->in()->get('/order-book?status=supplied')->assertInertia(fn (Assert $p) => $p->has('requests.data', 1));
        $this->in()->get('/order-book?status=all&search=dolo')->assertInertia(fn (Assert $p) => $p->has('requests.data', 4));
        $this->in()->get('/order-book?search=nobody')->assertInertia(fn (Assert $p) => $p->has('requests.data', 0));
    }

    public function test_bad_phone_orders_are_refused(): void
    {
        foreach ([
            'customer_id' => ['customer_id' => null],
            'needed_by' => ['needed_by' => now()->subDays(3)->toDateString()],
            'items' => ['items' => []],
            'items.0.quantity' => ['items' => [$this->line($this->dolo, 0)]],
            'items.0.name' => ['items' => [['quantity' => 5]]],
            'items.1.universal_product_id' => ['items' => [$this->line($this->dolo, 1), $this->line($this->dolo, 2)]],
        ] as $error => $attrs) {
            $this->in()->post('/order-book', $attrs + ['customer_id' => $this->customer->id, 'items' => [$this->line($this->dolo, 1)]])->assertSessionHasErrors($error);
        }
        $this->assertDatabaseCount('customer_requests', 0);
    }

    public function test_another_shop_is_out_of_reach(): void
    {
        $order = $this->phoneOrder([$this->line($this->dolo, 10)]);
        $other = User::factory()->create();
        $otherShop = $this->makeShop($other);
        $as = fn () => $this->actingAs($other)->withSession(['current_shop' => $otherShop->id]);

        $as()->get("/order-book/{$order->id}")->assertForbidden();
        $as()->put("/order-book/{$order->id}", ['items' => [$this->line($this->dolo, 1)]])->assertForbidden();
        $as()->post("/order-book/{$order->id}/cancel", ['reason' => 'x'])->assertForbidden();
        $as()->get('/order-book/buying')->assertInertia(fn (Assert $p) => $p->has('items', 0));
        $as()->post('/order-book', ['customer_id' => $this->customer->id, 'items' => [$this->line($this->dolo, 1)]])->assertSessionHasErrors('customer_id');
        $as()->get("/orders/create?request={$order->id}")->assertInertia(fn (Assert $p) => $p->where('copy', null));
        $this->assertFalse($this->owner->can('delete', $this->customer));
    }
}
