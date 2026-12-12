<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->shop = $this->makeShop($this->owner);
    }

    private function makeShop(User $owner): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $owner->id]);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    private function actingInShop(?User $user = null, ?Shop $shop = null)
    {
        return $this->actingAs($user ?? $this->owner)
            ->withSession(['current_shop' => ($shop ?? $this->shop)->id]);
    }

    private function customer(array $attrs = [], ?Shop $shop = null): Customer
    {
        return Customer::create($attrs + ['shop_id' => ($shop ?? $this->shop)->id, 'name' => 'Ravi Medicals']);
    }

    /** Bill the customer through the real order flow. */
    private function bill(Customer $customer, int $qty, float $price, float $paid): Order
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id, 'price' => $price]);
        Batch::create(['shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'B'.$product->id, 'quantity' => 1000]);

        $this->actingInShop()->post('/orders', [
            'customer_id' => $customer->id,
            'items' => [['product' => ['value' => $product->id], 'quantity' => $qty]],
            'tax' => 0, 'discount' => 0, 'paid_amount' => $paid,
        ])->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    public function test_customer_can_be_created_and_input_is_normalised(): void
    {
        $this->actingInShop()->post('/customers', [
            'name' => 'Asha Pharma',
            'phone' => '98765 43210',
            'gst_number' => '19abcde1234f1z5',
            'dl_number' => 'wb-kol-1234',
        ])->assertSessionHasNoErrors();

        $c = Customer::firstOrFail();
        $this->assertSame($this->shop->id, (int) $c->shop_id);
        $this->assertSame('9876543210', $c->phone);
        $this->assertSame('19ABCDE1234F1Z5', $c->gst_number);
        $this->assertSame('WB-KOL-1234', $c->dl_number);
        $this->assertSame('0.00', $c->credit_limit);
    }

    public function test_phone_is_unique_per_shop_only(): void
    {
        $this->customer(['phone' => '9876543210']);

        $this->actingInShop()->post('/customers', ['name' => 'Dup', 'phone' => '9876543210'])
            ->assertSessionHasErrors('phone');

        // Same phone is fine in a different shop.
        $otherOwner = User::factory()->create();
        $otherShop = $this->makeShop($otherOwner);
        $this->actingInShop($otherOwner, $otherShop)->post('/customers', ['name' => 'Other', 'phone' => '9876543210'])
            ->assertSessionHasNoErrors();

        // Updating a customer keeps its own phone.
        $c = Customer::where('shop_id', $this->shop->id)->firstOrFail();
        $this->actingInShop()->put("/customers/{$c->id}", ['name' => 'Renamed', 'phone' => '9876543210'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $c->fresh()->name);
    }

    public function test_list_is_scoped_to_shop_and_searchable(): void
    {
        $this->customer(['name' => 'Asha Pharma', 'phone' => '9000000001']);
        $this->customer(['name' => 'Ravi Medicals', 'phone' => '9000000002']);
        $otherShop = $this->makeShop(User::factory()->create());
        $this->customer(['name' => 'Asha Other Shop'], $otherShop);

        $this->actingInShop()->get('/customers')->assertInertia(fn (Assert $page) => $page
            ->component('Customers/Index')
            ->has('customers.data', 2));

        $this->actingInShop()->get('/customers?search=asha')->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 1)
            ->where('customers.data.0.name', 'Asha Pharma'));
    }

    public function test_cannot_access_another_shops_customer(): void
    {
        $otherShop = $this->makeShop(User::factory()->create());
        $foreign = $this->customer(['name' => 'Foreign'], $otherShop);

        $this->actingInShop()->get("/customers/{$foreign->id}")->assertForbidden();
        $this->actingInShop()->put("/customers/{$foreign->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->actingInShop()->post("/customers/{$foreign->id}/payments", ['amount' => 1, 'mode' => 'cash'])->assertForbidden();
        $this->actingInShop()->delete("/customers/{$foreign->id}")->assertForbidden();

        $this->assertSame('Foreign', $foreign->fresh()->name);
    }

    public function test_non_member_cannot_list_customers(): void
    {
        $this->actingInShop(User::factory()->create())->get('/customers')->assertForbidden();
    }

    public function test_history_shows_bills_statement_and_balance(): void
    {
        $c = $this->customer();
        $this->bill($c, 2, 50, 40);   // 100 billed, 40 paid
        $this->bill($c, 1, 30, 30);   // 30 billed, paid in full

        $this->actingInShop()->get("/customers/{$c->id}")->assertInertia(fn (Assert $page) => $page
            ->component('Customers/Show')
            ->where('summary.total_billed', 130)
            ->where('summary.total_paid', 70)
            ->where('summary.balance', 60)
            ->where('summary.outstanding', 60)
            ->where('summary.orders_count', 2)
            ->has('orders', 2)
            ->has('ledger', 4)
            // Newest first; running balance ends at the current balance.
            ->where('ledger.0.balance', 60));
    }

    public function test_payment_is_applied_to_oldest_bills_first(): void
    {
        $c = $this->customer();
        $first = $this->bill($c, 1, 100, 0);
        $second = $this->bill($c, 1, 80, 0);

        $this->actingInShop()->post("/customers/{$c->id}/payments", ['amount' => 130, 'mode' => 'online', 'reference_no' => 'UPI123'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('paid', $first->fresh()->payment_status);
        $this->assertSame('partial', $second->fresh()->payment_status);
        $this->assertSame('30.00', $second->fresh()->paid_amount);
        $this->assertSame(2, Payment::where('customer_id', $c->id)->where('reference_no', 'UPI123')->count());
        $this->assertEquals(50.0, $c->fresh()->current_balance);
        $this->assertEquals(-130.0, (float) CustomerLedger::where('customer_id', $c->id)->where('type', 'payment')->sum('amount'));
    }

    public function test_payment_cannot_exceed_outstanding(): void
    {
        $c = $this->customer();
        $this->bill($c, 1, 100, 60);

        $this->actingInShop()->post("/customers/{$c->id}/payments", ['amount' => 40.01, 'mode' => 'cash'])
            ->assertSessionHasErrors('amount');

        $this->assertEquals(40.0, $c->fresh()->current_balance);
    }

    public function test_customer_with_bills_cannot_be_deleted(): void
    {
        $c = $this->customer();
        $this->bill($c, 1, 10, 10);

        $this->actingInShop()->delete("/customers/{$c->id}")->assertSessionHas('error');
        $this->assertModelExists($c);

        $fresh = $this->customer(['name' => 'No bills']);
        $this->actingInShop()->delete("/customers/{$fresh->id}")->assertRedirect(route('customers.index'));
        $this->assertModelMissing($fresh);
    }
}
