<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WholesaleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
    }

    private function shop(int $type = Shop::TYPE_WHOLESALE, array $attrs = []): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $this->owner->id, 'type' => $type] + $attrs);
        $shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    private function staff(Shop $shop): User
    {
        $user = User::factory()->create();
        $shop->users()->attach($user->id, ['role' => ShopUser::Shop_ROLES['staff']]);

        return $user;
    }

    private function product(Shop $shop, float $gst = 12): Product
    {
        return Product::factory()->create([
            'shop_id' => $shop->id,
            'price' => 0,
            'universal_product_id' => UniversalProduct::factory()->create(['gst_rate' => $gst])->id,
        ]);
    }

    private function batch(Product $product, array $attrs = []): Batch
    {
        return Batch::create($attrs + [
            'shop_id' => $product->shop_id, 'product_id' => $product->id, 'batch_no' => 'B'.uniqid(),
            'quantity' => 100, 'expiry_date' => now()->addYear(),
        ]);
    }

    private function customer(Shop $shop, array $attrs = []): Customer
    {
        return Customer::create($attrs + [
            'shop_id' => $shop->id, 'name' => 'City Chemists', 'dl_number' => 'WB/KOL/20-111', 'credit_limit' => 0,
        ]);
    }

    private function bill(Shop $shop, Product $product, int $qty, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)->withSession(['current_shop' => $shop->id])->post('/orders', $extra + [
            'items' => [['product' => ['value' => $product->id], 'quantity' => $qty]],
            'discount' => 0,
        ]);
    }

    // --- Pricing ---------------------------------------------------------

    public function test_batch_without_rate_is_billed_at_mrp_less_gst_less_margin(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 12);
        $this->batch($product, ['mrp' => 112]); // ₹100 + 12% GST
        $buyer = $this->customer($shop);

        $this->bill($shop, $product, 1, ['customer_id' => $buyer->id])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $order = Order::with('orderItems')->firstOrFail();
        $this->assertSame('80.00', $order->orderItems->first()->price); // 100 less 20%
        $this->assertSame('80.00', $order->taxable_amount);
        $this->assertSame('9.60', $order->tax_amount);
        $this->assertSame('90.00', $order->net_amount); // 89.60 rounded
    }

    public function test_wholesale_rate_on_batch_wins_over_mrp(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 12);
        $this->batch($product, ['mrp' => 112, 'selling_price' => 70]);

        $this->bill($shop, $product, 1, ['customer_id' => $this->customer($shop)->id]);

        $this->assertSame('70.00', Order::with('orderItems')->firstOrFail()->orderItems->first()->price);
    }

    public function test_margin_is_per_shop_and_zero_is_kept(): void
    {
        $shop = $this->shop();
        $this->actingAs($this->owner)->put("/shops/{$shop->id}", ['name' => $shop->name, 'wholesale_margin' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertSame('0.00', $shop->fresh()->wholesale_margin);

        $product = $this->product($shop, 12);
        $this->batch($product, ['mrp' => 112]);
        $this->bill($shop, $product, 1, ['customer_id' => $this->customer($shop)->id]);

        $this->assertSame('100.00', Order::with('orderItems')->firstOrFail()->orderItems->first()->price);
    }

    public function test_retail_shop_still_bills_at_mrp(): void
    {
        $shop = $this->shop(Shop::TYPE_RETAIL);
        $product = $this->product($shop, 12);
        $this->batch($product, ['mrp' => 112]);

        $this->bill($shop, $product, 1)->assertSessionMissing('error');

        $this->assertSame('112.00', Order::firstOrFail()->net_amount);
    }

    public function test_bill_screen_marks_estimated_rates_and_credit_ceilings(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 12);
        $this->batch($product, ['mrp' => 112]);
        $this->customer($shop, ['name' => 'No Credit']);
        $this->customer($shop, ['name' => 'Has Credit', 'credit_limit' => 5000]);

        $this->actingAs($this->owner)->withSession(['current_shop' => $shop->id])->get('/orders/create')
            ->assertInertia(fn (Assert $page) => $page
                ->where('isWholesale', true)
                ->where('canOverrideCredit', true)
                ->where('products.0.batches.0.rate', 80)
                ->where('products.0.batches.0.rate_source', 'mrp_less_margin')
                ->where('customers.0.name', 'Has Credit')
                ->where('customers.0.credit_ceiling', 5000)
                ->where('customers.1.credit_ceiling', 0)
            );
    }

    // --- Licensed buyers -------------------------------------------------

    public function test_wholesale_bill_needs_a_customer(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop);
        $this->batch($product, ['selling_price' => 10]);

        $this->bill($shop, $product, 1)->assertSessionHas('error');
        $this->assertSame(0, Order::count());
        $this->assertSame(100, Batch::first()->quantity);
    }

    public function test_wholesale_bill_needs_buyer_drug_licence(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop);
        $this->batch($product, ['selling_price' => 10]);
        $buyer = $this->customer($shop, ['dl_number' => null]);

        $this->bill($shop, $product, 1, ['customer_id' => $buyer->id])->assertSessionHas('error');
        $this->assertSame(0, Order::count());

        $buyer->update(['dl_number' => 'WB/KOL/20B-1']);
        $this->bill($shop, $product, 1, ['customer_id' => $buyer->id])->assertSessionMissing('error');
        $this->assertSame(1, Order::count());
    }

    public function test_wholesale_customer_requires_drug_licence_retail_does_not(): void
    {
        $wholesale = $this->shop();
        $this->actingAs($this->owner)->withSession(['current_shop' => $wholesale->id])
            ->post('/customers', ['name' => 'No Licence'])
            ->assertSessionHasErrors('dl_number');

        $retail = $this->shop(Shop::TYPE_RETAIL);
        $this->actingAs($this->owner)->withSession(['current_shop' => $retail->id])
            ->post('/customers', ['name' => 'Walk-in Regular'])
            ->assertSessionHasNoErrors();
    }

    // --- Credit limit ----------------------------------------------------

    public function test_zero_limit_means_no_credit_in_wholesale(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 0);
        $this->batch($product, ['selling_price' => 100]);
        $buyer = $this->customer($shop);

        $this->bill($shop, $product, 1, ['customer_id' => $buyer->id, 'paid_amount' => 40])->assertSessionHas('error');
        $this->assertSame(0, Order::count());

        $this->bill($shop, $product, 1, ['customer_id' => $buyer->id, 'paid_amount' => 100])->assertSessionMissing('error');
        $this->assertSame(1, Order::count());
    }

    public function test_zero_limit_means_unlimited_credit_in_retail(): void
    {
        $shop = $this->shop(Shop::TYPE_RETAIL);
        $product = $this->product($shop, 0);
        $this->batch($product, ['mrp' => 100]);
        $customer = $this->customer($shop, ['dl_number' => null]);

        $this->bill($shop, $product, 5, ['customer_id' => $customer->id, 'paid_amount' => 0])->assertSessionMissing('error');
        $this->assertSame(500.0, $customer->fresh()->current_balance);
    }

    public function test_limit_counts_existing_balance(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 0);
        $this->batch($product, ['selling_price' => 100]);
        $buyer = $this->customer($shop, ['credit_limit' => 1000]);
        CustomerLedger::create(['shop_id' => $shop->id, 'customer_id' => $buyer->id, 'type' => 'sale', 'amount' => 850, 'note' => 'Opening balance']);

        // 850 + 200 = 1050 > 1000
        $this->bill($shop, $product, 2, ['customer_id' => $buyer->id, 'paid_amount' => 0])->assertSessionHas('error');
        // 850 + 100 = 950
        $this->bill($shop, $product, 1, ['customer_id' => $buyer->id, 'paid_amount' => 0])->assertSessionMissing('error');
        $this->assertSame(1, Order::count());
    }

    public function test_advance_payment_covers_due_without_credit(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 0);
        $this->batch($product, ['selling_price' => 100]);
        $buyer = $this->customer($shop);
        CustomerLedger::create(['shop_id' => $shop->id, 'customer_id' => $buyer->id, 'type' => 'payment', 'amount' => -150, 'note' => 'Advance']);

        $this->bill($shop, $product, 1, ['customer_id' => $buyer->id, 'paid_amount' => 0])->assertSessionMissing('error');
        $this->assertSame(-50.0, $buyer->fresh()->current_balance);
    }

    public function test_staff_cannot_override_but_owner_can_and_it_is_recorded(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 0);
        $this->batch($product, ['selling_price' => 100]);
        $buyer = $this->customer($shop, ['credit_limit' => 50]);
        $staff = $this->staff($shop);

        $this->bill($shop, $product, 1, ['customer_id' => $buyer->id, 'paid_amount' => 0], $staff)->assertSessionHas('error');
        $this->bill($shop, $product, 1, ['customer_id' => $buyer->id, 'paid_amount' => 0, 'override_credit' => true], $staff)->assertSessionHas('error');
        $this->assertSame(0, Order::count());

        $this->bill($shop, $product, 1, ['customer_id' => $buyer->id, 'paid_amount' => 0, 'override_credit' => true])->assertSessionMissing('error');
        $order = Order::firstOrFail();
        $this->assertSame($this->owner->id, (int) $order->credit_override_by);

        $this->actingAs($this->owner)->withSession(['current_shop' => $shop->id])->get("/orders/{$order->id}")
            ->assertInertia(fn (Assert $page) => $page->where('order.credit_override_by.name', $this->owner->name));
    }

    public function test_role_with_override_permission_can_override(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 0);
        $this->batch($product, ['selling_price' => 100]);
        $buyer = $this->customer($shop, ['credit_limit' => 50]);
        $manager = $this->staff($shop);

        setPermissionsTeamId($shop->id);
        $role = Role::create(['name' => 'Senior cashier', 'guard_name' => 'web', 'shop_id' => $shop->id]);
        $role->givePermissionTo('orders.override_credit');
        $manager->assignRole($role);

        $this->bill($shop, $product, 1, ['customer_id' => $buyer->id, 'paid_amount' => 0, 'override_credit' => true], $manager)
            ->assertSessionMissing('error');
        $this->assertSame($manager->id, (int) Order::firstOrFail()->credit_override_by);
    }

    public function test_no_override_recorded_when_within_limit(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 0);
        $this->batch($product, ['selling_price' => 100]);
        $buyer = $this->customer($shop, ['credit_limit' => 5000]);

        $this->bill($shop, $product, 1, ['customer_id' => $buyer->id, 'paid_amount' => 0, 'override_credit' => true]);
        $this->assertNull(Order::firstOrFail()->credit_override_by);
    }

    // --- Shop status is not owner-editable --------------------------------

    public function test_owner_cannot_reactivate_suspended_shop_through_shop_form(): void
    {
        $shop = $this->shop(Shop::TYPE_RETAIL, ['status' => Shop::STATUS_INACTIVE]);

        $this->actingAs($this->owner)->put("/shops/{$shop->id}", ['name' => $shop->name, 'status' => 'active']);

        $this->assertSame(Shop::STATUS_INACTIVE, $shop->fresh()->status);
    }

    public function test_discount_in_rupees(): void
    {
        $shop = $this->shop(attrs: ['gst_number' => '19ABCDE1234F1Z5']);
        $product = $this->product($shop);
        $this->batch($product, ['batch_no' => 'A', 'quantity' => 3, 'selling_price' => 100, 'purchase_price' => 70, 'expiry_date' => now()->addMonths(3)]);
        $this->batch($product, ['batch_no' => 'B', 'quantity' => 97, 'selling_price' => 50, 'purchase_price' => 30, 'expiry_date' => now()->addYear()]);
        $customer = $this->customer($shop);
        $bill = fn (array $data) => $this->bill($shop, $product, 5, $data + ['customer_id' => $customer->id, 'discount_type' => 'amount']);

        // 3 x 100 + 2 x 50 = 400. ₹100 off: 75 and 25. 12% GST on the 300 left.
        $bill(['discount' => 100])->assertSessionHas('success');
        $order = Order::with('orderItems')->latest('id')->first();
        $this->assertEquals([400, 0, 100, 300, 36, 336], [$order->grand_total, $order->discount, $order->discount_amount, $order->taxable_amount, $order->tax_amount, $order->net_amount]);
        $this->assertEquals([75, 25], $order->orderItems->pluck('discount_amount')->map(fn ($d) => (float) $d)->all());
        $this->get("/orders/{$order->id}/invoice")->assertInertia(fn (Assert $page) => $page->where('totals.discount', 100)->where('totals.discount_percent', 0)->etc());
        $this->get("/orders/create?copy={$order->id}")->assertInertia(fn (Assert $page) => $page->where('copy.discount_type', 'amount')->where('copy.discount', 100)->etc());

        // Everything back gives back exactly what was charged.
        $this->post("/orders/{$order->id}/returns", ['reason' => 'x', 'paid_action' => 'refund', 'refund_mode' => 'cash',
            'items' => $order->orderItems->map(fn ($i) => ['order_item_id' => $i->id, 'quantity' => $i->quantity, 'restock' => true])->all()])->assertSessionHasNoErrors();
        $this->assertEquals(336, $order->fresh()->returned_amount);

        // Below cost (cost 270) needs approval, and 90% is the most, as with a %.
        $bill(['discount' => 140])->assertSessionHas('error');
        $bill(['discount' => 360.01, 'approve_below_cost' => true])->assertSessionHas('error');
        $bill(['discount' => -1])->assertSessionHasErrors('discount');
        $bill(['discount' => 91, 'discount_type' => 'percent'])->assertSessionHasErrors('discount');
        $this->assertSame(1, Order::count());
        $bill(['discount' => 360, 'approve_below_cost' => true])->assertSessionHas('success');
    }
}
