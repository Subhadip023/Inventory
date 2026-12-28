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

    public function test_a_bill_shows_what_was_owed_before_it(): void
    {
        $customer = $this->customer(['credit_limit' => 5000]);
        $totals = fn (Order $o) => $this->actingInShop()->get("/orders/{$o->id}/invoice")->viewData('page')['props']['totals'];

        $first = $this->bill($customer, 1, 200, 0);
        $this->bill($this->customer(['name' => 'Other', 'credit_limit' => 5000]), 1, 999, 0);
        $this->bill($customer, 1, 50, 50); // paid: nothing owed on it
        $second = $this->bill($customer, 1, 400, 100);
        $this->assertNull($totals($first)['previous']);

        $third = $this->bill($customer, 1, 500, 0);
        $previous = $totals($third)['previous'];
        $this->assertEquals([500, 0, 0], [$previous['amount'], $previous['settled'], $previous['more']]);
        $this->assertSame([$first->bill_no, $second->bill_no], array_column($previous['bills'], 'number'));
        $this->assertEquals([200, 300], array_column($previous['bills'], 'due'));
        // Not part of the bill, so not a sale again.
        $this->assertEquals([500, 500], [$totals($third)['net'], $totals($third)['due']]);

        // Paid later, oldest first: the bill keeps the old balance and says it is settled.
        $this->actingInShop()->post("/customers/{$customer->id}/payments", ['amount' => 250, 'mode' => 'cash'])->assertSessionHasNoErrors();
        $this->assertEquals([500, 250], [$totals($third)['previous']['amount'], $totals($third)['previous']['settled']]);
        $this->actingInShop()->post("/customers/{$customer->id}/payments", ['amount' => 750, 'mode' => 'cash'])->assertSessionHasNoErrors();
        $this->assertEquals([500, 500, 0], [$totals($third)['previous']['amount'], $totals($third)['previous']['settled'], $totals($third)['due']]);
        $this->assertNull($totals($this->bill($customer, 1, 10, 0))['previous']);

        // Many old bills: three are named. A cancelled one is owed no more, and asks for nothing.
        foreach ([20, 30, 40] as $price) {
            $last = $this->bill($customer, 1, $price, 0);
        }
        $many = $this->bill($customer, 1, 5, 0);
        $this->assertEquals([100, 1, 3], [$totals($many)['previous']['amount'], $totals($many)['previous']['more'], count($totals($many)['previous']['bills'])]);
        $this->actingInShop()->post("/orders/{$last->id}/cancel", ['reason' => 'Wrong'])->assertSessionHasNoErrors();
        $this->assertEquals(40, $totals($many)['previous']['settled']);
        $this->assertNull($totals($last)['previous']);
    }

    public function test_a_bill_shows_the_advance_used_on_it(): void
    {
        $customer = $this->customer(['credit_limit' => 5000]);
        $paid = $this->bill($customer, 1, 200, 200);
        $this->actingInShop()->post("/orders/{$paid->id}/cancel", ['reason' => 'Wrong', 'paid_action' => 'advance'])->assertSessionHasNoErrors();
        $bill = $this->bill($customer, 1, 500, 100);

        $this->actingInShop()->get("/orders/{$bill->id}/invoice")->assertInertia(fn (Assert $page) => $page
            ->where('totals.advance_used', 200)->where('totals.paid', 300)->where('totals.due', 200)->where('totals.previous', null)->etc());
    }

    public function test_a_payment_above_the_bill_pays_off_old_bills(): void
    {
        $customer = $this->customer(['credit_limit' => 9000]);
        $one = $this->bill($customer, 1, 800, 0);
        $two = $this->bill($customer, 1, 1200, 0);
        $this->actingInShop()->get('/orders/create')->assertInertia(fn (Assert $page) => $page->where('customers.0.owed', 2000)->etc());

        // Owes 2,000, buys for 3,000 and gives 4,000.
        $new = $this->bill($customer, 1, 3000, 4000);
        $this->assertSame(['paid', 'paid', 'partial'], [$new->payment_status, $one->fresh()->payment_status, $two->fresh()->payment_status]);
        $this->assertEquals([3000, 800, 200], [$new->paid_amount, $one->fresh()->paid_amount, $two->fresh()->paid_amount]);
        $this->assertEquals(1000, $customer->fresh()->current_balance);
        $this->assertEquals(4000, \App\Models\Payment::sum('amount'));
        $this->actingInShop()->get("/orders/{$new->id}/invoice")->assertInertia(fn (Assert $page) => $page
            ->where('totals.paid', 3000)->where('totals.previous.amount', 2000)->where('totals.previous.settled', 1000)->etc());

        // One rupee more than everything owed is refused, and nothing is saved.
        $product = Product::where('shop_id', $this->shop->id)->where('price', 3000)->first();
        $post = fn (array $data) => $this->actingInShop()->post('/orders', $data + ['discount' => 0, 'items' => [['product' => ['value' => $product->id], 'quantity' => 1]]]);
        $post(['customer_id' => $customer->id, 'paid_amount' => 4001])->assertSessionHas('error');
        $post(['paid_amount' => 3001])->assertSessionHas('error'); // a guest has no old bills
        $this->assertSame([3, 3], [Order::count(), \App\Models\Payment::count()]);
        $post(['customer_id' => $customer->id, 'paid_amount' => 4000])->assertSessionHas('success');
        $this->assertEquals(0, $customer->fresh()->current_balance);
    }
}
