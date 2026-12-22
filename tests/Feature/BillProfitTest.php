<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BillProfitTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->shop = $this->makeShop(Shop::TYPE_WHOLESALE);
    }

    private function makeShop(int $type, array $attrs = []): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $this->owner->id, 'type' => $type] + $attrs);
        $shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    private function staff(): User
    {
        $user = User::factory()->create();
        $this->shop->users()->attach($user->id, ['role' => ShopUser::Shop_ROLES['staff']]);

        return $user;
    }

    private function batch(array $attrs = [], ?Shop $shop = null): Batch
    {
        $shop ??= $this->shop;
        $product = Product::factory()->create([
            'shop_id' => $shop->id, 'price' => 0,
            'universal_product_id' => UniversalProduct::factory()->create(['gst_rate' => 5])->id,
        ]);

        return Batch::create($attrs + [
            'shop_id' => $shop->id, 'product_id' => $product->id, 'batch_no' => 'B'.uniqid(), 'quantity' => 100,
            'expiry_date' => now()->addYear(), 'purchase_price' => 70, 'selling_price' => 80, 'mrp' => 105,
        ]);
    }

    /** @param array<int, array{0: Batch, 1: int}> $lines */
    private function bill(array $lines, float $discount = 0, array $extra = [], ?User $as = null, ?Shop $shop = null)
    {
        $shop ??= $this->shop;
        $buyer = Customer::firstOrCreate(['shop_id' => $shop->id, 'name' => 'City Chemists'], ['dl_number' => 'WB/1', 'credit_limit' => 0]);

        return $this->actingAs($as ?? $this->owner)->withSession(['current_shop' => $shop->id])->post('/orders', $extra + [
            'customer_id' => $buyer->id,
            'items' => array_map(fn ($l) => ['product' => ['value' => $l[0]->product_id], 'quantity' => $l[1]], $lines),
            'discount' => $discount,
        ]);
    }

    private function open(string $url, ?User $as = null, ?Shop $shop = null)
    {
        return $this->actingAs($as ?? $this->owner)->withSession(['current_shop' => ($shop ?? $this->shop)->id])->get($url)->assertOk();
    }

    public function test_profit_is_after_discount_and_without_gst(): void
    {
        $this->bill([[$this->batch(), 10]], 10)->assertSessionMissing('error');
        $order = Order::firstOrFail();

        // 800 less 10% = 720, cost 700. GST of 36 is not income.
        $this->open("/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page
            ->where('profit.total.sales', 720)->where('profit.total.cost', 700)->where('profit.total.profit', 20)
            ->where('profit.total.margin', 2.8)->where('profit.total.estimated', false));
        $this->open('/orders')->assertInertia(fn (Assert $page) => $page
            ->where("profits.{$order->id}.profit", 20)
            ->where('profitPeriods.today.profit', 20)->where('profitPeriods.month.bills', 1));
        $this->assertNull($order->below_cost_approved_by);
    }

    public function test_retail_profit_takes_gst_out_of_the_price(): void
    {
        $retail = $this->makeShop(Shop::TYPE_RETAIL);
        $this->bill([[$this->batch(['selling_price' => 105], $retail), 1]], 0, [], null, $retail)->assertSessionMissing('error');

        // 105 includes 5 GST: 100 - 70.
        $id = Order::firstOrFail()->id;
        $this->open("/orders/{$id}", null, $retail)->assertInertia(fn (Assert $page) => $page->where('profit.total.profit', 30));
    }

    public function test_shop_without_gstin_counts_the_whole_price(): void
    {
        $shop = $this->makeShop(Shop::TYPE_RETAIL, ['gst_number' => null]);
        $this->bill([[$this->batch(['selling_price' => 105], $shop), 1]], 0, [], null, $shop)->assertSessionMissing('error');

        $id = Order::firstOrFail()->id;
        $this->open("/orders/{$id}", null, $shop)->assertInertia(fn (Assert $page) => $page->where('profit.total.profit', 35));
    }

    public function test_editing_the_batch_cost_later_does_not_change_old_profit(): void
    {
        $batch = $this->batch();
        $this->bill([[$batch, 1]]);
        $batch->update(['purchase_price' => 10]);

        $id = Order::firstOrFail()->id;
        $this->open("/orders/{$id}")->assertInertia(fn (Assert $page) => $page->where('profit.total.profit', 10));
        $this->open('/orders')->assertInertia(fn (Assert $page) => $page->where("profits.{$id}.profit", 10));
    }

    public function test_old_bills_are_estimated_and_missing_costs_are_left_out(): void
    {
        $this->bill([[$this->batch(), 1]]);
        $old = Order::firstOrFail();
        OrderItem::query()->update(['cost_price' => null]); // as made before costs were stored
        $this->bill([[$this->batch(['purchase_price' => null]), 1], [$this->batch(), 1]])->assertSessionMissing('error');
        $unknown = Order::latest('id')->firstOrFail();

        $this->open('/orders')->assertInertia(fn (Assert $page) => $page
            ->where("profits.{$old->id}.profit", 10)->where("profits.{$old->id}.estimated", true)
            ->where("profits.{$unknown->id}.profit", null)
            ->where('profitPeriods.today.profit', 10)->where('profitPeriods.today.left_out', 1));
        $this->open("/orders/{$unknown->id}")->assertInertia(fn (Assert $page) => $page->where('profit.total.profit', null));
    }

    public function test_selling_exactly_at_cost_is_allowed(): void
    {
        $this->bill([[$this->batch(), 10]], 12.5)->assertSessionMissing('error');
        $this->assertSame(1, Order::count());
    }

    public function test_discount_below_cost_needs_approval_and_is_recorded(): void
    {
        $batch = $this->batch();

        $this->bill([[$batch, 10]], 15)->assertSessionHas('error');
        $this->assertSame(0, Order::count());
        $this->assertSame(100, $batch->fresh()->quantity); // nothing taken from stock

        $this->bill([[$batch, 10]], 15, ['approve_below_cost' => true])->assertSessionMissing('error');
        $order = Order::firstOrFail();
        $this->assertSame($this->owner->id, (int) $order->below_cost_approved_by);
        $this->open("/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page
            ->where('profit.total.profit', -20)->where('order.below_cost_approved_by.name', $this->owner->name));
    }

    public function test_a_profitable_line_does_not_hide_a_losing_one(): void
    {
        $this->bill([[$this->batch(['selling_price' => 100]), 10], [$this->batch(['selling_price' => 60]), 1]])->assertSessionHas('error');
        $this->assertSame(0, Order::count());
    }

    public function test_staff_cannot_approve_or_see_costs(): void
    {
        $staff = $this->staff();
        $batch = $this->batch(['purchase_price' => 71.37]);

        $this->bill([[$batch, 10]], 15, ['approve_below_cost' => true], $staff)->assertSessionHas('error');
        $this->assertStringNotContainsString('71.37', session('error'));
        $this->assertSame(0, Order::count());

        $this->bill([[$batch, 1]], 0, [], $staff)->assertSessionMissing('error');
        $id = Order::firstOrFail()->id;
        foreach (['/orders', "/orders/{$id}", '/orders/create', "/orders/{$id}/invoice"] as $url) {
            $this->assertStringNotContainsString('71.37', $this->open($url, $staff)->getContent(), $url);
        }
        $this->open('/orders', $staff)->assertInertia(fn (Assert $page) => $page->where('profits', null)->where('profitPeriods', null));
        $this->open("/orders/{$id}", $staff)->assertInertia(fn (Assert $page) => $page->where('profit', null));
        // Not even the owner's invoice carries it.
        $this->assertStringNotContainsString('71.37', $this->open("/orders/{$id}/invoice")->getContent());
    }

    public function test_role_with_permission_can_see_profit_and_approve(): void
    {
        $manager = $this->staff();
        setPermissionsTeamId($this->shop->id);
        $role = Role::create(['name' => 'Accounts', 'guard_name' => 'web', 'shop_id' => $this->shop->id]);
        $role->givePermissionTo('orders.manage_profit');
        $manager->assignRole($role);

        $this->bill([[$this->batch(), 1]], 15, ['approve_below_cost' => true], $manager)->assertSessionMissing('error');
        $order = Order::firstOrFail();
        $this->assertSame($manager->id, (int) $order->below_cost_approved_by);
        $this->open('/orders', $manager)->assertInertia(fn (Assert $page) => $page->where("profits.{$order->id}.profit", -2));
    }

    public function test_profit_only_covers_the_current_shop(): void
    {
        $other = $this->makeShop(Shop::TYPE_WHOLESALE);
        $this->bill([[$this->batch([], $other), 1]], 0, [], null, $other);

        $this->open('/orders')->assertInertia(fn (Assert $page) => $page->has('profits', 0)->where('profitPeriods.month.profit', 0));
    }
}
