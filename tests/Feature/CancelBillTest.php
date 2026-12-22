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
use App\Models\UniversalProduct;
use App\Models\User;
use App\Services\CustomerPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CancelBillTest extends TestCase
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
        $this->shop = Shop::factory()->create(['user_id' => $this->owner->id, 'type' => Shop::TYPE_RETAIL]);
        $this->shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);
        $this->batch = $this->makeBatch();
        $this->customer = Customer::create(['shop_id' => $this->shop->id, 'name' => 'Asha', 'credit_limit' => 0]);
    }

    /** ₹100 a unit, cost ₹50, no GST. */
    private function makeBatch(array $attrs = []): Batch
    {
        $product = Product::factory()->create([
            'shop_id' => $this->shop->id, 'price' => 0, 'is_active' => true,
            'universal_product_id' => UniversalProduct::factory()->create(['gst_rate' => 0])->id,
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

    private function bill(int $qty, float $paid, ?Customer $customer = null): Order
    {
        $this->in()->post('/orders', [
            'customer_id' => $customer?->id, 'discount' => 0, 'paid_amount' => $paid,
            'items' => [['product' => ['value' => $this->batch->product_id], 'quantity' => $qty]],
        ])->assertSessionMissing('error')->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    private function cancel(Order $order, array $data = [], ?User $as = null)
    {
        return $this->in($as)->post("/orders/{$order->id}/cancel", $data + ['reason' => 'Wrong quantity']);
    }

    private function outstanding(): float
    {
        return app(CustomerPaymentService::class)->outstanding($this->customer);
    }

    public function test_unpaid_bill_returns_stock_clears_balance_and_stays_on_record(): void
    {
        $order = $this->bill(10, 0, $this->customer);
        $this->assertSame(90, $this->batch->fresh()->quantity);

        $this->cancel($order)->assertSessionHas('success');

        $order->refresh();
        $this->assertTrue($order->isCancelled());
        $this->assertSame([$this->owner->id, 'Wrong quantity', 'Cancelled'], [(int) $order->cancelled_by, $order->cancel_reason, $order->status]);
        $this->assertSame(100, $this->batch->fresh()->quantity);
        $this->assertSame(0.0, $this->customer->fresh()->current_balance);
        $this->assertSame(0.0, $this->outstanding());
        $this->assertSame(1, $order->orderItems()->count());
    }

    public function test_cancelling_twice_changes_nothing_more(): void
    {
        $order = $this->bill(10, 0, $this->customer);
        $this->cancel($order);
        $this->cancel($order)->assertSessionHas('error');

        $this->assertSame(100, $this->batch->fresh()->quantity);
        $this->assertSame(0.0, $this->customer->fresh()->current_balance);
    }

    public function test_paid_bill_needs_a_choice_and_a_reason(): void
    {
        $order = $this->bill(1, 100, $this->customer);

        $this->cancel($order)->assertSessionHasErrors('paid_action');
        $this->cancel($order, ['reason' => '', 'paid_action' => 'refund'])->assertSessionHasErrors('reason');
        $this->assertFalse($order->fresh()->isCancelled());
        $this->assertSame(99, $this->batch->fresh()->quantity);
    }

    public function test_refund_leaves_nothing_owed_either_way(): void
    {
        $order = $this->bill(5, 200, $this->customer); // 300 still due
        $this->cancel($order, ['paid_action' => 'refund', 'refund_mode' => 'online'])->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(['200.00', 'online'], [$order->refund_amount, $order->refund_mode]);
        $this->assertSame(0.0, $this->customer->fresh()->current_balance);
        $this->assertSame(1, Payment::count()); // the money did come in; the refund is on the bill
        $this->in()->get("/customers/{$this->customer->id}")->assertInertia(fn (Assert $page) => $page
            ->where('summary.total_billed', 0)->where('summary.total_paid', 0)
            ->where('summary.balance', 0)->where('summary.orders_count', 0));
    }

    public function test_kept_advance_pays_the_corrected_bill(): void
    {
        $wrong = $this->bill(5, 500, $this->customer);
        $this->cancel($wrong, ['paid_action' => 'advance'])->assertSessionHasNoErrors();
        $this->assertSame(-500.0, $this->customer->fresh()->current_balance);

        $right = $this->bill(3, 0, $this->customer);
        $this->assertSame(['paid', '300.00', '300.00'], [$right->payment_status, $right->paid_amount, $right->advance_used]);
        $this->assertSame(-200.0, $this->customer->fresh()->current_balance);
        $this->assertSame(1, Payment::count()); // no second payment invented

        // The rest of the advance covers part of the next bill.
        $next = $this->bill(6, 0, $this->customer);
        $this->assertSame(['partial', '200.00'], [$next->payment_status, $next->paid_amount]);
        $this->assertSame(400.0, $this->customer->fresh()->current_balance);
        $this->assertSame(400.0, $this->outstanding());
    }

    public function test_kept_advance_pays_other_open_bills_at_once(): void
    {
        $open = $this->bill(3, 0, $this->customer);
        $wrong = $this->bill(5, 500, $this->customer);
        $this->cancel($wrong, ['paid_action' => 'advance']);

        $this->assertSame('paid', $open->fresh()->payment_status);
        $this->assertSame(-200.0, $this->customer->fresh()->current_balance);
        $this->assertSame(0.0, $this->outstanding());
    }

    public function test_old_bills_missing_from_the_ledger_are_not_marked_paid(): void
    {
        $unpaid = $this->bill(3, 0, $this->customer);
        $partPaid = $this->bill(4, 0, $this->customer);
        CustomerLedger::query()->delete(); // as if made before the ledger existed
        $this->in()->post("/customers/{$this->customer->id}/payments", ['amount' => 350, 'mode' => 'cash']); // 300 + 50

        $wrong = $this->bill(1, 0, $this->customer);
        $this->cancel($wrong);
        $new = $this->bill(2, 0, $this->customer);

        $this->assertSame(['paid', '300.00', '0.00'], [$unpaid->fresh()->payment_status, $unpaid->fresh()->paid_amount, $unpaid->fresh()->advance_used]);
        $this->assertSame(['partial', '50.00', '0.00'], [$partPaid->fresh()->payment_status, $partPaid->fresh()->paid_amount, $partPaid->fresh()->advance_used]);
        $this->assertSame('unpaid', $new->payment_status);
    }

    public function test_cancelling_an_old_bill_missing_from_the_ledger(): void
    {
        $unpaid = $this->bill(3, 0, $this->customer);
        $kept = $this->bill(2, 200, $this->customer);
        $refunded = $this->bill(1, 100, $this->customer);
        CustomerLedger::query()->delete();

        // Never charged to the account, so no credit for it either.
        $this->cancel($unpaid);
        $this->cancel($refunded, ['paid_action' => 'refund']);
        $this->assertSame(0.0, $this->customer->fresh()->current_balance);

        $this->cancel($kept, ['paid_action' => 'advance']);
        $this->assertSame(-200.0, $this->customer->fresh()->current_balance);
        $this->assertSame('paid', $this->bill(2, 0, $this->customer)->payment_status);
        $this->assertSame(0.0, $this->customer->fresh()->current_balance);
    }

    public function test_cancelling_a_bill_paid_by_advance_gives_the_advance_back(): void
    {
        $this->cancel($this->bill(5, 500, $this->customer), ['paid_action' => 'advance']);
        $second = $this->bill(5, 0, $this->customer);

        $this->cancel($second, ['paid_action' => 'refund']);
        $this->assertSame('500.00', $second->fresh()->refund_amount);
        $this->assertSame(0.0, $this->customer->fresh()->current_balance);
    }

    public function test_later_payment_is_not_applied_to_a_cancelled_bill(): void
    {
        $cancelled = $this->bill(1, 0, $this->customer);
        $open = $this->bill(2, 0, $this->customer);
        $this->cancel($cancelled);

        $this->in()->post("/customers/{$this->customer->id}/payments", ['amount' => 200, 'mode' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $open->fresh()->payment_status);
        $this->assertSame('0.00', $cancelled->fresh()->paid_amount);
        $this->assertSame(0.0, $this->customer->fresh()->current_balance);
    }

    public function test_guest_bill_can_only_be_refunded(): void
    {
        $order = $this->bill(1, 100);
        $this->cancel($order, ['paid_action' => 'advance'])->assertSessionHasErrors('paid_action');
        $this->cancel($order, ['paid_action' => 'refund'])->assertSessionHasNoErrors();
        $this->assertSame('100.00', $order->fresh()->refund_amount);
    }

    public function test_stock_of_a_deleted_batch_comes_back_without_its_old_quantity(): void
    {
        $order = $this->bill(4, 0, $this->customer);
        $this->batch->delete(); // 96 left, written off with it

        $this->cancel($order);
        $batch = Batch::findOrFail($this->batch->id);
        $this->assertSame(4, $batch->quantity);
    }

    public function test_cancelled_bill_leaves_sales_and_profit(): void
    {
        $this->bill(1, 100);
        $order = $this->bill(10, 1000);
        $this->cancel($order, ['paid_action' => 'refund']);

        $this->in()->get('/orders')->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 2) // still listed
            ->missing("profits.{$order->id}")
            ->where('profitPeriods.today.profit', 50)->where('profitPeriods.today.bills', 1)->where('profitPeriods.today.left_out', 0));
        $this->in()->get("/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page
            ->where('profit', null)->where('canCancel', false)->where('order.cancelled_by.name', $this->owner->name));
        $this->in()->get("/orders/{$order->id}/invoice")->assertInertia(fn (Assert $page) => $page
            ->whereNot('invoice.cancelled_at', null)->where('totals.due', 0));

        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($admin)->get('/superadmin/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('stats.orders', 1)->where('stats.revenue_today', 100)->where('topShops.0.orders_count', 1));
        $this->actingAs($admin)->get('/superadmin/shops')->assertInertia(fn (Assert $page) => $page
            ->where('shops.data.0.orders_count', 1));
    }

    public function test_only_this_shops_owner_can_cancel_and_nobody_can_delete(): void
    {
        $order = $this->bill(1, 0, $this->customer);
        $staff = User::factory()->create();
        $this->shop->users()->attach($staff->id, ['role' => ShopUser::Shop_ROLES['staff']]);

        $this->cancel($order, [], $staff)->assertForbidden();
        $this->in($staff)->get("/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page->where('canCancel', false));

        $stranger = User::factory()->create();
        $other = Shop::factory()->create(['user_id' => $stranger->id]);
        $other->users()->attach($stranger->id, ['role' => ShopUser::Shop_ROLES['owner']]);
        $this->actingAs($stranger)->withSession(['current_shop' => $other->id])
            ->post("/orders/{$order->id}/cancel", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($stranger)->withSession(['current_shop' => $other->id])
            ->get("/orders/create?copy={$order->id}")->assertInertia(fn (Assert $page) => $page->where('copy', null));

        foreach ([$staff, $this->owner] as $user) {
            $this->in($user)->delete("/orders/{$order->id}")->assertStatus(405);
        }
        $this->assertFalse($order->fresh()->isCancelled());
    }

    public function test_copy_to_new_bill_fills_the_form(): void
    {
        $order = $this->bill(7, 0, $this->customer);
        $this->cancel($order);

        $this->in()->get("/orders/create?copy={$order->id}")->assertInertia(fn (Assert $page) => $page
            ->where('copy.order_id', $order->id)->where('copy.customer_id', $this->customer->id)
            ->where('copy.items', [['product_id' => $this->batch->product_id, 'quantity' => 7]])->has('copy.missing', 0));

        $this->batch->update(['quantity' => 0]);
        $this->in()->get("/orders/create?copy={$order->id}")->assertInertia(fn (Assert $page) => $page
            ->has('copy.items', 0)->has('copy.missing', 1));
        $this->in()->get('/orders/create')->assertInertia(fn (Assert $page) => $page->where('copy', null));
    }
}
