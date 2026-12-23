<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\MedicineCategory;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\UniversalProduct;
use App\Models\User;
use App\Support\GstState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** What GST asks of a bill besides its amounts: IGST or CGST + SGST, place of supply and units. */
class BillDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Shop $shop;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->shop = Shop::factory()->create(['user_id' => $this->owner->id, 'type' => Shop::TYPE_WHOLESALE, 'gst_number' => '19ABCDE1234F1Z5']);
        $this->shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);
        $this->product = Product::factory()->create(['shop_id' => $this->shop->id, 'is_active' => true, 'universal_product_id' => UniversalProduct::factory()->create([
            'gst_rate' => 5, 'medicine_category_id' => MedicineCategory::firstOrCreate(['name' => 'Tablet'])->id,
        ])->id]);
        Batch::create(['shop_id' => $this->shop->id, 'product_id' => $this->product->id, 'batch_no' => 'B1', 'quantity' => 100, 'expiry_date' => '2030-01-01', 'purchase_price' => 5, 'mrp' => 20, 'selling_price' => 10.1]);
    }

    private function inShop()
    {
        return $this->actingAs($this->owner)->withSession(['current_shop' => $this->shop->id]);
    }

    private function buyer(array $attrs = []): Customer
    {
        return Customer::create($attrs + ['shop_id' => $this->shop->id, 'name' => 'Buyer', 'dl_number' => 'DL-1']);
    }

    private function bill(Customer $buyer): Order
    {
        $this->inShop()->post('/orders', ['discount' => 0, 'customer_id' => $buyer->id, 'items' => [['product' => ['value' => $this->product->id], 'quantity' => 5]]])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        return Order::latest('id')->firstOrFail();
    }

    public function test_a_buyer_in_another_state_is_billed_with_igst(): void
    {
        $order = $this->bill($this->buyer(['gst_number' => '10ABCDE1234F1Z5']));

        $this->assertTrue($order->is_interstate);
        $this->inShop()->get("/orders/{$order->id}/invoice")->assertInertia(fn (Assert $p) => $p
            ->where('is_interstate', true)->where('place_of_supply', 'Bihar (10)')
            ->where('gst_summary.0.tax', (float) $order->tax_amount)->where('items.0.unit', 'Strip'));
        $this->inShop()->get("/orders/{$order->id}")->assertInertia(fn (Assert $p) => $p->where('placeOfSupply', 'Bihar (10)'));
    }

    public function test_the_tax_is_the_same_either_way(): void
    {
        $away = $this->bill($this->buyer(['state_code' => '10']));
        $home = $this->bill($this->buyer(['state_code' => '19']));

        $this->assertFalse($home->is_interstate);
        $this->assertSame('19', $home->place_of_supply);
        $this->assertGreaterThan(0, (float) $home->tax_amount);
        $this->assertSame($home->tax_amount, $away->tax_amount);
        $this->assertSame($home->net_amount, $away->net_amount);
    }

    public function test_an_unknown_state_is_billed_as_the_shops_own_and_not_printed(): void
    {
        $order = $this->bill($this->buyer());

        $this->assertFalse($order->is_interstate);
        $this->assertNull($order->place_of_supply);
    }

    public function test_a_bill_and_its_return_keep_the_state_and_unit_they_were_made_with(): void
    {
        $buyer = $this->buyer(['state_code' => '10']);
        $order = $this->bill($buyer);
        $buyer->update(['state_code' => '19']);
        $this->product->update(['unit' => 'Box']);

        $item = $order->orderItems()->first();
        $this->inShop()->post("/orders/{$order->id}/returns", ['reason' => 'Damaged', 'items' => [['order_item_id' => $item->id, 'quantity' => 1, 'restock' => false]], 'paid_action' => 'refund', 'refund_mode' => 'cash'])->assertSessionHasNoErrors();
        foreach (["/orders/{$order->id}/invoice", '/orders/returns/'.OrderReturn::firstOrFail()->id] as $url) {
            $this->inShop()->get($url)->assertInertia(fn (Assert $p) => $p->where('is_interstate', true)->where('place_of_supply', 'Bihar (10)')->where('items.0.unit', 'Strip'));
        }
        $this->assertSame('Box', $this->bill($buyer)->orderItems()->first()->unit);
    }

    public function test_a_gstin_decides_the_state(): void
    {
        $save = fn (array $data) => $this->inShop()->post('/customers', $data + ['dl_number' => 'DL-2']);
        $save(['name' => 'A', 'gst_number' => '10abcde1234f1z5', 'state_code' => '19'])->assertSessionHasNoErrors();
        $save(['name' => 'B', 'state_code' => '19'])->assertSessionHasNoErrors();
        $save(['name' => 'C', 'state_code' => '99'])->assertSessionHasErrors('state_code');

        $this->assertSame(['A' => '10', 'B' => '19'], Customer::orderBy('name')->pluck('state_code', 'name')->all());
    }

    public function test_the_unit_can_be_changed_on_the_product(): void
    {
        $this->inShop()->get("/store/products/{$this->product->id}/edit")->assertInertia(fn (Assert $p) => $p->where('unit', 'Strip'));
        $save = fn (string $unit) => $this->inShop()->put("/store/products/{$this->product->id}", ['sku' => 'x', 'price' => 1, 'unit' => $unit]);

        $save('Lorry')->assertSessionHasErrors('unit');
        $save('Box')->assertSessionHasNoErrors();
        $this->assertSame('Box', $this->bill($this->buyer())->orderItems()->first()->unit);
    }

    public function test_the_shops_state_comes_from_its_gstin_then_its_address(): void
    {
        $this->assertSame('19', $this->shop->gstStateCode());
        $this->shop->fill(['gst_number' => null, 'state' => 3]);
        $this->assertSame('10', $this->shop->gstStateCode());

        // Every Indian state a shop can pick has a GST code.
        foreach (config('countries') as $country) {
            foreach ($country['name'] === 'India' ? $country['states'] : [] as $state) {
                $this->assertNotNull(GstState::fromName($state['name']), $state['name']);
            }
        }
    }

    public function test_registering_for_gst_later_changes_no_earlier_bill(): void
    {
        $this->shop->update(['gst_number' => null, 'state' => 17]);
        $buyer = $this->buyer(['state_code' => '19']);
        $old = $this->bill($buyer);
        $this->shop->update(['gst_number' => '19ABCDE1234F1Z5']);
        $new = $this->bill($buyer);

        $this->assertSame([0.0, true], [(float) $old->tax_amount, $new->tax_amount > 0]);
        $this->inShop()->get("/orders/{$old->id}/invoice")->assertInertia(fn (Assert $p) => $p
            ->where('totals.show_gst', false)->where('shop.gst_number', null)->where('place_of_supply', null));
        $this->inShop()->get("/orders/{$new->id}/invoice")->assertInertia(fn (Assert $p) => $p
            ->where('totals.show_gst', true)->where('shop.gst_number', '19ABCDE1234F1Z5')->where('place_of_supply', 'West Bengal (19)'));
    }

    public function test_the_migration_fills_states_and_leaves_old_bills_alone(): void
    {
        $order = $this->bill($this->buyer(['gst_number' => '10ABCDE1234F1Z5']));
        $migration = require database_path('migrations/2026_12_24_000001_add_state_and_unit_to_bills.php');
        $migration->down();
        $migration->up();

        $this->assertSame('10', DB::table('customers')->value('state_code'));
        $this->assertFalse($order->fresh()->is_interstate);
        $this->assertSame('19ABCDE1234F1Z5', $order->fresh()->seller_gstin);
    }
}
