<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Wholesale shops may price batches without a rate at cost plus a markup. */
class CostPlusPricingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
    }

    private function shop(array $attrs = []): Shop
    {
        $shop = Shop::factory()->create($attrs + [
            'user_id' => $this->owner->id, 'type' => Shop::TYPE_WHOLESALE,
            'wholesale_pricing' => Shop::PRICING_COST_PLUS_MARKUP, 'wholesale_markup' => 10,
        ]);
        $shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop->fresh();
    }

    /** A batch of a 5% GST product. MRP 105 is ₹100 without GST. */
    private function batch(Shop $shop, array $attrs): Batch
    {
        $product = Product::factory()->create([
            'shop_id' => $shop->id, 'price' => 0,
            'universal_product_id' => UniversalProduct::factory()->create(['gst_rate' => 5])->id,
        ]);

        return Batch::create($attrs + ['shop_id' => $shop->id, 'product_id' => $product->id, 'batch_no' => 'B1',
            'quantity' => 100, 'expiry_date' => now()->addYear()]);
    }

    private function inShop(Shop $shop)
    {
        return $this->actingAs($this->owner)->withSession(['current_shop' => $shop->id]);
    }

    public static function rates(): array
    {
        return [
            'cost plus markup' => [['purchase_price' => 70, 'mrp' => 105], 77.0, 'cost_plus_markup'],
            'capped at MRP without GST' => [['purchase_price' => 95, 'mrp' => 105], 100.0, 'cost_plus_markup'],
            'no MRP, so no cap' => [['purchase_price' => 95], 104.5, 'cost_plus_markup'],
            'typed rate wins' => [['purchase_price' => 70, 'mrp' => 105, 'selling_price' => 90], 90.0, 'selling_price'],
            'no cost: MRP less margin' => [['mrp' => 105], 80.0, 'mrp_less_margin'],
            'zero cost: MRP less margin' => [['purchase_price' => 0, 'mrp' => 105], 80.0, 'mrp_less_margin'],
            'nothing set' => [[], null, null],
        ];
    }

    #[DataProvider('rates')]
    public function test_rate(array $batch, ?float $rate, ?string $source): void
    {
        $shop = $this->shop();

        $this->assertSame(['rate' => $rate, 'source' => $source], $this->batch($shop, $batch)->priceFor($shop, null, 5));
    }

    public function test_bill_uses_cost_plus_markup_and_adds_gst(): void
    {
        $shop = $this->shop();
        $batch = $this->batch($shop, ['purchase_price' => 70, 'mrp' => 105]);
        $customer = Customer::create(['shop_id' => $shop->id, 'name' => 'City Chemists', 'dl_number' => 'DL-1']);

        $this->inShop($shop)->post('/orders', ['customer_id' => $customer->id, 'discount' => 0,
            'items' => [['product' => ['value' => $batch->product_id], 'quantity' => 10]],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $order = Order::with('orderItems')->firstOrFail();
        $this->assertSame('77.00', $order->orderItems->first()->price);
        $this->assertSame(['770.00', '38.50', '809.00'], [$order->taxable_amount, $order->tax_amount, $order->net_amount]);
    }

    public function test_existing_method_stays_the_default_and_retail_ignores_cost(): void
    {
        $default = Shop::factory()->create(['type' => Shop::TYPE_WHOLESALE])->fresh();
        $this->assertSame(80.0, $this->batch($default, ['purchase_price' => 70, 'mrp' => 105])->priceFor($default, null, 5)['rate']);

        $retail = $this->shop(['type' => Shop::TYPE_RETAIL]);
        $this->assertSame(105.0, $this->batch($retail, ['purchase_price' => 70, 'mrp' => 105])->priceFor($retail, null, 5)['rate']);
    }

    public function test_screens_flag_rates_below_cost_and_billing_hides_the_cost(): void
    {
        $shop = $this->shop();
        $this->batch($shop, ['purchase_price' => 85, 'mrp' => 105, 'selling_price' => 80]);

        $this->inShop($shop)->get('/orders/create')->assertInertia(fn (Assert $page) => $page
            ->where('pricesFromCost', true)
            ->where('products.0.batches.0.below_cost', true)
            ->missing('products.0.batches.0.purchase_price'));

        $this->inShop($shop)->get('/store/batches')->assertInertia(fn (Assert $page) => $page
            ->where('shop.prices_from_cost', true)
            ->where('batches.0.wholesale.rate', 80)
            ->where('batches.0.wholesale.below_cost', true));
    }

    public function test_owner_can_choose_the_method_and_zero_markup_is_kept(): void
    {
        $shop = $this->shop(['wholesale_pricing' => Shop::PRICING_MRP_LESS_MARGIN]);
        $save = fn (array $data) => $this->actingAs($this->owner)->put("/shops/{$shop->id}", ['name' => $shop->name] + $data);

        $save(['wholesale_pricing' => 'mrp * 2'])->assertSessionHasErrors('wholesale_pricing');
        $save(['wholesale_markup' => -1])->assertSessionHasErrors('wholesale_markup');
        $save(['wholesale_pricing' => Shop::PRICING_COST_PLUS_MARKUP, 'wholesale_markup' => '0'])->assertSessionHasNoErrors();

        $this->assertTrue($shop->fresh()->pricesFromCost());
        $this->assertSame(0.0, $shop->fresh()->wholesaleMarkup());
    }
}
