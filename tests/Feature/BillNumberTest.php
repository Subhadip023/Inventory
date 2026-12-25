<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillNumberTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
    }

    /** A shop with 20 units of one medicine. */
    private function makeShop(): Batch
    {
        $shop = Shop::factory()->create(['user_id' => $this->owner->id, 'type' => Shop::TYPE_RETAIL]);
        $shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);
        $product = Product::factory()->create(['shop_id' => $shop->id, 'is_active' => true, 'universal_product_id' => UniversalProduct::factory()->create()->id]);

        return Batch::create(['shop_id' => $shop->id, 'product_id' => $product->id, 'batch_no' => 'B1', 'quantity' => 20, 'expiry_date' => '2030-01-01', 'purchase_price' => 5, 'mrp' => 10]);
    }

    private function in(Batch $of)
    {
        return $this->actingAs($this->owner)->withSession(['current_shop' => $of->shop_id]);
    }

    private function bill(Batch $of, int $quantity = 1): string
    {
        $this->in($of)->post('/orders', ['discount' => 0, 'items' => [['product' => ['value' => $of->product_id], 'quantity' => $quantity]]]);

        return Order::latest('id')->first()->bill_no;
    }

    public function test_each_shop_has_its_own_series_without_gaps(): void
    {
        $this->travelTo(Carbon::parse('2026-12-24 10:00', 'Asia/Kolkata'));
        [$a, $b] = [$this->makeShop(), $this->makeShop()];

        $this->assertSame('INV/26-27/0001', $this->bill($a));
        $this->assertSame('INV/26-27/0001', $this->bill($b));
        $this->assertSame('INV/26-27/0002', $this->bill($a));
        // One that can't be saved uses up no number; a cancelled one keeps its own.
        $this->bill($a, 999);
        $last = Order::where('shop_id', $a->shop_id)->latest('id')->first();
        $this->in($a)->post("/orders/{$last->id}/cancel", ['reason' => 'Wrong', 'paid_action' => 'refund'])->assertSessionHasNoErrors();
        $this->assertSame('INV/26-27/0003', $this->bill($a));
        $this->assertSame('INV/26-27/0002', $last->fresh()->bill_no);
    }

    public function test_the_series_starts_again_on_1_april_in_india(): void
    {
        $shop = $this->makeShop();
        $this->travelTo(Carbon::parse('2027-03-31 23:59', 'Asia/Kolkata'));
        $this->assertSame('INV/26-27/0001', $this->bill($shop));
        $this->travelTo(Carbon::parse('2027-04-01 00:01', 'Asia/Kolkata')); // still 31 March in UTC
        $this->assertSame('INV/27-28/0001', $this->bill($shop));
        $this->travelTo(Carbon::parse('2028-01-01 12:00', 'Asia/Kolkata'));
        $this->assertSame('INV/27-28/0002', $this->bill($shop));
        $this->assertLessThanOrEqual(16, strlen(sprintf('INV/%s/%04d', '27-28', 999999))); // GST's limit
    }

    public function test_bills_made_before_keep_the_number_printed_on_them(): void
    {
        $shop = $this->makeShop();
        $this->bill($shop);
        $old = Order::latest('id')->first();
        // As the migration leaves a bill made before there were series.
        $number = sprintf('INV-%06d', $old->id);
        $old->forceFill(['bill_no' => $number, 'bill_seq' => null])->save();
        DB::table('bill_counters')->delete();

        $this->assertStringEndsWith('/0001', $this->bill($shop));
        $this->in($shop)->get("/orders/{$old->id}/invoice")->assertInertia(fn (Assert $p) => $p->where('invoice.number', $number));

        $found = fn (string $search) => collect($this->in($shop)->get('/orders?'.http_build_query(['search' => $search]))->viewData('page')['props']['orders']['data'])->pluck('id')->all();
        $new = Order::latest('id')->first();
        $this->assertSame([$old->id], $found($number));
        // A plain number finds old bills by their number, and new ones by their place.
        $this->assertContains($old->id, $found((string) $old->id));
        $this->assertSame([$new->id], $found($new->bill_no));
        $this->assertContains($new->id, $found('1'));
    }

    public function test_each_shop_can_have_its_own_prefix(): void
    {
        $this->travelTo(Carbon::parse('2026-12-24 10:00', 'Asia/Kolkata'));
        [$a, $b] = [$this->makeShop(), $this->makeShop()];
        $save = fn (Batch $of, ?string $prefix, ?User $as = null) => $this->actingAs($as ?? $this->owner)->put("/shops/{$of->shop_id}", ['name' => "Shop {$of->shop_id}", 'bill_prefix' => $prefix]);
        $return = function (Batch $of) {
            $order = Order::where('shop_id', $of->shop_id)->oldest('id')->first();
            $this->in($of)->post("/orders/{$order->id}/returns", ['items' => [['order_item_id' => $order->orderItems()->value('id'), 'quantity' => 1, 'restock' => true]], 'reason' => 'x', 'paid_action' => 'refund', 'refund_mode' => 'cash'])->assertSessionHasNoErrors();

            return OrderReturn::latest('id')->first()->label;
        };

        $this->assertSame('INV/26-27/0001', $this->bill($a, 3));
        $this->assertSame('RET-000001', $return($a));
        $save($a, ' whs ')->assertSessionHasNoErrors();
        $this->assertSame('WHS/26-27/0002', $this->bill($a)); // the count goes on
        $this->assertSame('WHS-RET-000002', $return($a));
        $this->assertSame(['INV/26-27/0001', 'RET-000001'], [Order::oldest('id')->first()->bill_no, OrderReturn::oldest('id')->first()->label]);
        $this->assertLessThanOrEqual(16, strlen('WHS/26-27/999999'));

        // Neither one in use, nor one the other shop used before, nor INV typed or by clearing.
        $save($b, 'RTL')->assertSessionHasNoErrors();
        foreach (['WHS', 'INV', ''] as $taken) {
            $save($b, $taken)->assertSessionHasErrors('bill_prefix');
        }
        foreach (['ABCD', 'A/B', 'A B', 'कख'] as $bad) {
            $save($b, $bad)->assertSessionHasErrors('bill_prefix');
        }
        $save($b, 'RTL')->assertSessionHasNoErrors();
        $this->put("/shops/{$b->shop_id}", ['name' => 'Same'])->assertSessionHasNoErrors();
        $this->assertSame('RTL/26-27/0001', $this->bill($b));
        $save($a, '')->assertSessionHasNoErrors(); // back to its own old one
        $this->assertSame('INV/26-27/0003', $this->bill($a));

        // Shops that never chose one can still be saved; a worker can't change it.
        $c = $this->makeShop();
        $save($c, '')->assertSessionHasNoErrors();
        $worker = User::factory()->create();
        Shop::find($c->shop_id)->users()->attach($worker->id, ['role' => ShopUser::Shop_ROLES['staff']]);
        $save($c, 'CCC', $worker)->assertForbidden();
        $this->assertNull(Shop::find($c->shop_id)->bill_prefix);
    }

    public function test_a_number_can_never_be_used_twice(): void
    {
        $shop = $this->makeShop();
        $number = $this->bill($shop);
        $this->bill($shop);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        DB::table('orders')->where('bill_seq', 2)->update(['bill_no' => $number]);
    }
}
