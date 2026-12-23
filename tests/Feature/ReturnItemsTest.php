<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\UniversalProduct;
use App\Models\User;
use App\Services\CustomerPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ReturnItemsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    private Batch $batch;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->shop = $this->makeShop($this->owner);
        $this->batch = $this->makeBatch();
        $this->customer = Customer::create(['shop_id' => $this->shop->id, 'name' => 'Asha', 'credit_limit' => 0]);
    }

    private function makeShop(User $owner, array $attrs = []): Shop
    {
        $shop = Shop::factory()->create($attrs + ['user_id' => $owner->id, 'type' => Shop::TYPE_RETAIL]);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    /** ₹100 a unit, cost ₹50, no GST unless given. */
    private function makeBatch(array $attrs = [], float $gst = 0): Batch
    {
        $product = Product::factory()->create([
            'shop_id' => $this->shop->id, 'price' => 0, 'is_active' => true,
            'universal_product_id' => UniversalProduct::factory()->create(['gst_rate' => $gst])->id,
        ]);

        return Batch::create($attrs + [
            'shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'B'.uniqid(), 'quantity' => 100,
            'expiry_date' => now()->addYear(), 'purchase_price' => 50, 'selling_price' => 100, 'mrp' => 100,
        ]);
    }

    private function in(?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)->withSession(['current_shop' => $this->shop->id]);
    }

    /** @param Batch[]|null $batches one line of $qty each */
    private function bill(int $qty, ?float $paid = null, ?Customer $customer = null, float $discount = 0, ?array $batches = null): Order
    {
        $this->in()->post('/orders', array_filter([
            'customer_id' => $customer?->id, 'discount' => $discount, 'paid_amount' => $paid,
            'items' => array_map(fn (Batch $b) => ['product' => ['value' => $b->product_id], 'quantity' => $qty], $batches ?? [$this->batch]),
        ], fn ($v) => $v !== null))->assertSessionMissing('error')->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    /** Returns $qty of the bill's first line. */
    private function giveBack(Order $order, int $qty, array $data = [], bool $restock = true, ?User $as = null)
    {
        return $this->in($as)->post("/orders/{$order->id}/returns", $data + [
            'reason' => 'Not needed', 'items' => [['order_item_id' => $order->orderItems()->first()->id, 'quantity' => $qty, 'restock' => $restock]],
        ]);
    }

    private function balance(): float
    {
        return $this->customer->fresh()->current_balance;
    }

    private function outstanding(): float
    {
        return app(CustomerPaymentService::class)->outstanding($this->customer);
    }

    public function test_paid_guest_bill_is_refunded_and_the_bill_stays_as_it_was(): void
    {
        $order = $this->bill(10);
        $this->giveBack($order, 3)->assertSessionHasErrors('return'); // must say what happens to the money
        $this->giveBack($order, 3, ['paid_action' => 'advance'])->assertSessionHasErrors('return'); // a guest has no account
        $this->assertSame(0, OrderReturn::count());

        $this->giveBack($order, 3, ['paid_action' => 'refund', 'refund_mode' => 'online'])->assertRedirect("/orders/{$order->id}")->assertSessionHasNoErrors();

        $return = OrderReturn::sole();
        $this->assertSame(['RET-000001', 300.0, 300.0, 'online', 0.0], [$return->label, (float) $return->net_amount, (float) $return->refund_amount, $return->refund_mode, (float) $return->kept_amount]);
        $this->assertSame(93, $this->batch->fresh()->quantity);
        $order->refresh();
        $this->assertSame([1000.0, 300.0, 700.0, 'paid', 0.0], [(float) $order->net_amount, (float) $order->returned_amount, (float) $order->paid_amount, $order->payment_status, $order->due()]);
        $this->assertSame(10, $order->orderItems()->first()->quantity);
    }

    public function test_return_on_an_unpaid_bill_only_lowers_what_is_owed(): void
    {
        $order = $this->bill(10, 0, $this->customer);
        $this->giveBack($order, 4)->assertSessionHasNoErrors();

        $this->assertSame([600.0, 600.0], [$this->balance(), $this->outstanding()]);
        $this->assertSame(0.0, (float) OrderReturn::sole()->refund_amount);
        $this->in()->post("/customers/{$this->customer->id}/payments", ['amount' => 600, 'mode' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0, 'paid'], [$this->balance(), $this->outstanding(), $order->fresh()->payment_status]);
    }

    public function test_part_paid_bill_settles_the_due_first(): void
    {
        $order = $this->bill(10, 800, $this->customer); // owes 200
        $this->giveBack($order, 3, ['paid_action' => 'refund'])->assertSessionHasNoErrors();

        $this->assertSame(100.0, (float) OrderReturn::sole()->refund_amount);
        $this->assertSame([0.0, 0.0, 'paid'], [$this->balance(), $this->outstanding(), $order->fresh()->payment_status]);
    }

    public function test_money_kept_on_account_pays_other_bills(): void
    {
        $paid = $this->bill(10, 1000, $this->customer);
        $open = $this->bill(2, 0, $this->customer);
        $this->giveBack($paid, 5, ['paid_action' => 'advance'])->assertSessionHasNoErrors();

        $this->assertSame('paid', $open->fresh()->payment_status);
        $this->assertSame([-300.0, 0.0], [$this->balance(), $this->outstanding()]);
        $this->assertSame('paid', $this->bill(3, 0, $this->customer)->payment_status);
        $this->assertSame([0.0, 0.0], [$this->balance(), $this->outstanding()]);

        // A bill paid by that advance can come back too.
        $this->giveBack($open, 2, ['paid_action' => 'refund'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0], [$this->balance(), $this->outstanding()]);
    }

    public function test_old_bill_missing_from_the_ledger(): void
    {
        $unpaid = $this->bill(3, 0, $this->customer);
        $paid = $this->bill(3, 300, $this->customer);
        CustomerLedger::query()->delete();

        $this->giveBack($unpaid, 1)->assertSessionHasNoErrors();
        $this->assertSame([0.0, 200.0], [$this->balance(), $this->outstanding()]); // never charged, so no credit
        $this->giveBack($paid, 1, ['paid_action' => 'refund'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->balance());
        $this->giveBack($paid, 1, ['paid_action' => 'advance'])->assertSessionHasNoErrors();
        $this->assertSame([-100.0, 200.0], [$this->balance(), $this->outstanding()]);
        $this->assertSame('paid', $this->bill(1, 0, $this->customer)->payment_status);
        $this->assertSame('unpaid', $unpaid->fresh()->payment_status);
    }

    public function test_never_more_than_was_sold_and_only_this_bills_items(): void
    {
        $order = $this->bill(5);
        $other = $this->bill(5);
        $refund = ['paid_action' => 'refund'];
        $this->giveBack($order, 6, $refund)->assertSessionHasErrors('return');
        $this->giveBack($order, 0, $refund)->assertSessionHasErrors('items.0.quantity');
        $this->giveBack($order, 3, $refund)->assertSessionHasNoErrors();
        $this->giveBack($order, 3, $refund)->assertSessionHasErrors('return');

        $line = ['order_item_id' => $order->orderItems()->first()->id, 'quantity' => 1, 'restock' => true];
        $this->giveBack($order, 1, $refund + ['items' => [$line, $line]])->assertSessionHasErrors('items.0.order_item_id');
        $this->giveBack($order, 1, $refund + ['items' => [['order_item_id' => $other->orderItems()->first()->id] + $line]])->assertSessionHasErrors('return');
        $this->giveBack($order, 1, $refund + ['items' => [['order_item_id' => $line['order_item_id'], 'quantity' => 1]]])->assertSessionHasErrors('items.0.restock');
        $this->giveBack($order, 1, $refund + ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame(1, OrderReturn::count());
        $this->assertSame(93, $this->batch->fresh()->quantity);
    }

    /** Awkward price, discount and GST: returned one by one, it all adds up to the bill. */
    public function test_returning_everything_bit_by_bit_gives_back_exactly_the_bill(): void
    {
        foreach ([Shop::TYPE_RETAIL, Shop::TYPE_WHOLESALE] as $type) {
            $this->shop->update(['type' => $type, 'gst_number' => '19ABCDE1234F1Z5']);
            $this->customer->update(['dl_number' => 'DL-1']);
            $a = $this->makeBatch(['selling_price' => 33.33, 'purchase_price' => 1], 12);
            $b = $this->makeBatch(['selling_price' => 7.77, 'purchase_price' => 1], 5);
            $order = $this->bill(7, null, $this->customer, 7.5, [$a, $b]);
            $this->assertGreaterThan(0, (float) $order->tax_amount);

            foreach ($order->orderItems as $item) {
                for ($i = 0; $i < 7; $i++) {
                    $this->giveBack($order, 1, ['paid_action' => 'refund', 'items' => [['order_item_id' => $item->id, 'quantity' => 1, 'restock' => true]]])->assertSessionHasNoErrors();
                }
            }

            $returns = $order->returns()->get();
            $this->assertCount(14, $returns);
            foreach (['net_amount', 'taxable_amount', 'tax_amount', 'discount_amount', 'grand_total'] as $key) {
                $this->assertEqualsWithDelta((float) $order->$key, $returns->sum(fn ($r) => (float) $r->$key), 0.001, "$type $key");
            }
            $order->refresh();
            $this->assertSame([0.0, 0.0, 'paid'], [(float) $order->paid_amount, $order->due(), $order->payment_status]);
            $this->assertSame(0.0, $this->balance());
            $this->assertSame([100, 100], [$a->fresh()->quantity, $b->fresh()->quantity]);
        }
    }

    public function test_damaged_goods_stay_out_of_stock_and_cost_the_shop(): void
    {
        $order = $this->bill(10); // profit 500
        $this->giveBack($order, 2, ['paid_action' => 'refund'], restock: true);  // −100
        $this->giveBack($order, 1, ['paid_action' => 'refund'], restock: false); // −100: the sale is gone, the cost is not

        $this->assertSame(92, $this->batch->fresh()->quantity);
        $this->in()->get("/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page
            ->where('profit.total.sales', 700)->where('profit.total.cost', 400)->where('profit.total.profit', 300)
            ->where('profit.items.'.$order->orderItems()->first()->id.'.profit', 300)->has('order.returns', 2)
            ->where('canReturn', true)->where('canCancel', false));
        $this->in()->get('/orders')->assertInertia(fn (Assert $page) => $page
            ->where("profits.{$order->id}.profit", 300)->where('profitPeriods.today.profit', 300));
    }

    public function test_return_counts_on_the_day_it_happens(): void
    {
        $this->travelTo('2026-01-20 12:00');
        $order = $this->bill(10);
        $this->travelTo('2026-02-10 12:00');
        $this->giveBack($order, 4, ['paid_action' => 'refund']);

        $january = '/orders?from=2026-01-01&to=2026-01-31';
        $this->in()->get($january)->assertInertia(fn (Assert $page) => $page
            ->where('filteredProfit.profit', 500)->where('summary.amount', 1000)->where('summary.returned', 0));
        $this->in()->get('/orders?from=2026-02-01&to=2026-02-28')->assertInertia(fn (Assert $page) => $page
            ->where('filteredProfit.profit', -200)->where('summary.amount', 0)->where('summary.returned', 400));
        $this->in()->get('/orders')->assertInertia(fn (Assert $page) => $page->where('profitPeriods.month.profit', -200));
        $this->in()->get('/orders?status=returned')->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)->where('summary.amount', 1000)->where('summary.returned', 400));
        $this->in()->get('/orders?status=cancelled')->assertInertia(fn (Assert $page) => $page->where('summary.returned', 0));

        // A bill whose cost is unknown is left out when it comes back too.
        $order->orderItems()->update(['cost_price' => null]);
        $this->batch->update(['purchase_price' => null]);
        $this->in()->get('/orders')->assertInertia(fn (Assert $page) => $page->where('profitPeriods.month.profit', 0));
    }

    public function test_cancel_and_return_do_not_mix(): void
    {
        $order = $this->bill(5);
        $this->giveBack($order, 1, ['paid_action' => 'refund']);
        $this->in()->post("/orders/{$order->id}/cancel", ['reason' => 'x', 'paid_action' => 'refund'])->assertSessionHas('error');
        $this->assertNull($order->fresh()->cancelled_at);

        $cancelled = $this->bill(5);
        $this->in()->post("/orders/{$cancelled->id}/cancel", ['reason' => 'x', 'paid_action' => 'refund']);
        $this->giveBack($cancelled, 1, ['paid_action' => 'refund'])->assertSessionHasErrors('return');
        $this->assertSame(96, $this->batch->fresh()->quantity);
    }

    public function test_only_the_owner_or_a_role_with_permission_can_return(): void
    {
        $order = $this->bill(5);
        $refund = ['paid_action' => 'refund'];
        $staff = User::factory()->create();
        $this->shop->users()->attach($staff->id, ['role' => ShopUser::Shop_ROLES['staff']]);
        $this->giveBack($order, 1, $refund, as: $staff)->assertForbidden();
        $this->in($staff)->get("/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page->where('canReturn', false)
            ->missing('order.order_items.0.batch.purchase_price')->missing('order.order_items.0.cost_price'));

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->shop->id);
        $role = Role::create(['name' => 'Counter', 'guard_name' => 'web', 'shop_id' => $this->shop->id]);
        $role->givePermissionTo('orders.return_items');
        $staff->assignRole($role);
        $this->giveBack($order, 1, $refund, as: $staff->fresh())->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($staff->id, OrderReturn::sole()->created_by);

        // Another shop's owner can neither return nor read the slip.
        $stranger = User::factory()->create();
        $theirs = $this->makeShop($stranger);
        $away = fn () => $this->actingAs($stranger)->withSession(['current_shop' => $theirs->id]);
        $away()->post("/orders/{$order->id}/returns", ['reason' => 'x', 'items' => [['order_item_id' => 1, 'quantity' => 1, 'restock' => true]]])->assertForbidden();
        $away()->get('/orders/returns/'.OrderReturn::sole()->id)->assertForbidden();
    }

    public function test_numbers_run_per_shop_and_the_slip_shows_the_bill(): void
    {
        $this->shop->update(['gst_number' => '19ABCDE1234F1Z5']);
        $batch = $this->makeBatch(['selling_price' => 105, 'mrp' => 105], 5);
        $order = $this->bill(4, 210, $this->customer, 0, [$batch]); // 420, owes 210
        $elsewhere = $this->makeShop($this->owner);
        OrderReturn::create(['shop_id' => $elsewhere->id, 'order_id' => $order->id, 'number' => 7, 'reason' => 'x', 'grand_total' => 0, 'net_amount' => 0]);
        $this->giveBack($order, 3, ['paid_action' => 'refund'])->assertSessionHasNoErrors();

        $return = OrderReturn::where('shop_id', $this->shop->id)->sole();
        $this->assertSame(1, $return->number);
        $this->in()->get("/orders/returns/{$return->id}")->assertInertia(fn (Assert $page) => $page
            ->component('Orders/Invoice')->where('invoice.title', 'Credit Note')->where('invoice.number', 'RET-000001')
            ->where('invoice.against.number', 'INV-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT))
            ->where('items.0.quantity', 3)->where('totals.net', 315)->where('totals.taxable', 300)->where('totals.tax', 15)
            ->where('gst_summary.0.cgst', 7.5)
            ->where('totals.settled', [['label' => 'Taken off balance due', 'value' => 210], ['label' => 'Refunded (cash)', 'value' => 105]]));
        // The bill reprints as it was sold, with the return below the total.
        $this->in()->get("/orders/{$order->id}/invoice")->assertInertia(fn (Assert $page) => $page
            ->where('items.0.quantity', 4)->where('totals.net', 420)->where('totals.returned', 315)->where('totals.paid', 105)->where('totals.due', 0));
    }

    public function test_batch_gone_or_deleted_and_bills_without_line_amounts(): void
    {
        $order = $this->bill(4);
        $order->orderItems()->update(['total' => 0, 'taxable_amount' => 0]); // from before lines had amounts
        $this->batch->delete();
        $this->giveBack($order, 1, ['paid_action' => 'refund'])->assertSessionHas('success');
        $this->assertSame([1, false], [$this->batch->fresh()->quantity, $this->batch->fresh()->trashed()]);
        $this->assertSame(100.0, (float) OrderReturn::sole()->net_amount);

        $order->orderItems()->update(['batch_id' => null]);
        $this->giveBack($order, 1, ['paid_action' => 'refund'])->assertSessionHas('warning');
    }

    public function test_super_admin_revenue_leaves_returns_out(): void
    {
        $order = $this->bill(10);
        $this->giveBack($order, 4, ['paid_action' => 'refund']);
        $admin = User::factory()->create(['is_super_admin' => true]);

        $this->actingAs($admin)->get(route('superadmin.dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('stats.revenue_today', 600)->where('topShops.0.revenue', 600));
        $this->actingAs($admin)->get(route('superadmin.shops.index'))->assertInertia(fn (Assert $page) => $page->where('shops.data.0.revenue', 600));
    }
}
