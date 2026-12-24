<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\CashEntry;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Monthly profit and dues. */
class FinanceSummaryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 06:00:00');
        $this->owner = User::factory()->create();
        $this->shop = Shop::factory()->create(['user_id' => $this->owner->id, 'type' => Shop::TYPE_RETAIL, 'gst_number' => '19ABCDE1234F1Z5']);
        $this->shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);
        // Sold at ₹105: ₹100 without 5% GST. Costs ₹60.
        $product = Product::factory()->create(['shop_id' => $this->shop->id, 'is_active' => true, 'universal_product_id' => UniversalProduct::factory()->create(['gst_rate' => 5])->id]);
        $this->batch = $this->batch_(['product_id' => $product->id, 'purchase_price' => 60]);
    }

    private function batch_(array $attrs): Batch
    {
        return Batch::create($attrs + ['shop_id' => $this->shop->id, 'batch_no' => 'B'.uniqid(), 'quantity' => 1000, 'expiry_date' => '2030-01-01', 'mrp' => 105]);
    }

    private function in(?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)->withSession(['current_shop' => $this->shop->id]);
    }

    private function bill(int $pieces, array $attrs = []): Order
    {
        $this->in()->post('/orders', $attrs + ['discount' => 0, 'items' => [['product' => ['value' => $this->batch->product_id], 'quantity' => $pieces]]])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        return Order::latest('id')->firstOrFail();
    }

    private function spend(string $category, float $amount, string $day = '2026-12-24'): void
    {
        $this->in()->post('/finance/entries', ['kind' => 'expense', 'category' => $category, 'amount' => $amount, 'account' => 'cash', 'entry_on' => $day, 'note' => 'x'])->assertSessionHasNoErrors();
    }

    private function props(string $url): array
    {
        return json_decode(json_encode($this->in()->get($url)->assertOk()->viewData('page')['props']), true);
    }

    public function test_profit_is_sales_less_cost_less_expenses(): void
    {
        $this->bill(10);                                          // sales 1000, cost 600
        $cancelled = $this->bill(5);
        $this->in()->post("/orders/{$cancelled->id}/cancel", ['reason' => 'x', 'paid_action' => 'refund'])->assertSessionHasNoErrors();
        $returned = $this->bill(4);                               // sales 400, cost 240; one comes back
        $this->in()->post("/orders/{$returned->id}/returns", ['reason' => 'x', 'paid_action' => 'refund', 'items' => [['order_item_id' => $returned->orderItems()->first()->id, 'quantity' => 1, 'restock' => true]]])->assertSessionHasNoErrors();
        $this->spend('Rent', 200);
        $this->spend('Transport', 30.5);
        $this->spend('Rent', 999, '2026-11-30');
        foreach (['Security deposit', 'Furniture and equipment', 'Tax'] as $apart) {
            $this->spend($apart, 5000);
        }
        // The owner's money is neither a sale nor an expense.
        $this->in()->post('/finance/entries', ['kind' => 'owner_out', 'amount' => 700, 'account' => 'cash', 'entry_on' => '2026-12-24'])->assertSessionHasNoErrors();
        CashEntry::create(['shop_id' => $this->shop->id, 'kind' => 'count', 'account' => 'cash', 'amount' => -9.5, 'counted_amount' => 1, 'entry_on' => '2026-12-24']);

        $props = $this->props('/finance/profit');
        $this->assertEquals([1300, 780, 520, 2], [$props['current']['bills']['sales'], $props['current']['bills']['cost'], $props['current']['bills']['profit'], $props['current']['bills']['bills']]);
        $this->assertEquals([230.5, -9.5, 280], [$props['current']['expenses_total'], $props['current']['count_difference'], $props['current']['profit']]);
        $this->assertCount(3, $props['current']['not_a_cost']);
        $this->assertSame(['2026-12', '2026-11'], $props['months']);
        $this->assertEquals([280, -999], array_column($props['history'], 'profit'));
        $this->assertTrue($props['isThisMonth']);
        $this->assertEquals(-999, $this->props('/finance/profit?month=2026-11')['current']['profit']);
        $this->assertSame('2026-12', $this->props('/finance/profit?month=2027-05')['current']['month']);
    }

    public function test_months_follow_the_indian_calendar_and_a_return_counts_when_it_happens(): void
    {
        $this->travelTo('2026-12-31 18:29:00'); // 11:59 pm on the 31st
        $order = $this->bill(2);
        $this->travelTo('2026-12-31 18:31:00'); // 12:01 am on 1 January
        $this->bill(5);
        $this->in()->post("/orders/{$order->id}/returns", ['reason' => 'x', 'paid_action' => 'refund', 'items' => [['order_item_id' => $order->orderItems()->first()->id, 'quantity' => 1, 'restock' => true]]])->assertSessionHasNoErrors();

        $props = $this->props('/finance/profit');
        $this->assertSame(['2027-01', '2026-12'], array_column($props['history'], 'month'));
        $this->assertEquals([400, 200], array_column($props['history'], 'sales'));
    }

    public function test_bills_without_a_cost_and_expired_stock_are_pointed_out(): void
    {
        $this->batch->update(['purchase_price' => null]);
        $this->bill(1);
        $this->batch_(['product_id' => $this->batch->product_id, 'purchase_price' => 12.5, 'quantity' => 4, 'expiry_date' => '2026-12-10']);
        $this->batch_(['product_id' => $this->batch->product_id, 'purchase_price' => 99, 'quantity' => 4, 'expiry_date' => '2026-12-28']); // not yet

        $props = $this->props('/finance/profit');
        $this->assertSame(1, $props['current']['bills']['left_out']);
        $this->assertEquals(50, $props['expiredStock']);
    }

    public function test_dues_show_who_is_late_on_both_sides(): void
    {
        $customer = fn (string $name) => Customer::create(['shop_id' => $this->shop->id, 'name' => $name])->id;
        [$old, $new, $paid] = [$customer('Old'), $customer('New'), $customer('Paid')];
        $this->travelTo('2026-10-01 06:00:00');
        $this->bill(1, ['customer_id' => $old, 'paid_amount' => 5]);                // 100 due, 84 days
        $this->travelTo('2026-11-15 06:00:00');
        $this->bill(2, ['customer_id' => $old, 'paid_amount' => 0]);                // 210 due, 39 days
        $this->travelTo('2026-12-24 06:00:00');
        $this->bill(10, ['customer_id' => $new, 'paid_amount' => 50]);              // 1000 due, today
        $this->bill(1, ['customer_id' => $paid]);

        $supplier = Supplier::create(['shop_id' => $this->shop->id, 'name' => 'S']);
        foreach (['2026-10-01' => 300, '2026-12-20' => 500] as $day => $net) {
            Purchase::create(['shop_id' => $this->shop->id, 'supplier_id' => $supplier->id, 'bill_no' => $day, 'bill_date' => $day, 'taxable_amount' => $net, 'net_amount' => $net]);
        }
        SupplierPayment::create(['shop_id' => $this->shop->id, 'supplier_id' => $supplier->id, 'amount' => 350, 'mode' => 'cash', 'paid_on' => '2026-12-21']);

        $props = $this->props('/finance/dues');
        $this->assertSame(['Old', 'New'], array_column($props['customers'], 'name'));
        $this->assertEquals(['bills' => 2, 'due' => 310, 'oldest' => '2026-10-01', 'days' => 84, 'up_to_30' => 0, 'up_to_60' => 210, 'over_60' => 100],
            array_diff_key($props['customers'][0], array_flip(['id', 'name', 'phone'])));
        $this->assertEquals([1000, 0], [$props['customers'][1]['up_to_30'], $props['customers'][1]['days']]);
        // The oldest bill is covered first, so only the new one is open.
        $this->assertEquals([1, 450, 4], [$props['suppliers'][0]['bills'], $props['suppliers'][0]['due'], $props['suppliers'][0]['days']]);
    }

    public function test_only_those_who_may_see_the_money_can_open_them(): void
    {
        $staff = User::factory()->create();
        $this->shop->users()->attach($staff->id, ['role' => ShopUser::Shop_ROLES['staff']]);
        foreach (['/finance/profit', '/finance/dues'] as $url) {
            $this->in($staff)->get($url)->assertForbidden();
        }
        // An empty shop opens without errors and shows none of another shop's money.
        $this->bill(1, ['customer_id' => Customer::create(['shop_id' => $this->shop->id, 'name' => 'C'])->id, 'paid_amount' => 0]);
        $other = User::factory()->create();
        $empty = Shop::factory()->create(['user_id' => $other->id]);
        $empty->users()->attach($other->id, ['role' => ShopUser::Shop_ROLES['owner']]);
        $as = fn () => $this->actingAs($other)->withSession(['current_shop' => $empty->id]);
        $as()->get('/finance/profit')->assertInertia(fn (Assert $p) => $p->where('current.profit', 0)->where('current.bills.bills', 0)->where('months', ['2026-12']));
        $as()->get('/finance/dues')->assertInertia(fn (Assert $p) => $p->where('customers', [])->where('suppliers', []));
    }
}
