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
use App\Services\BillCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BatchPricingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
    }

    private function shop(int $type = Shop::TYPE_RETAIL): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $this->owner->id, 'type' => $type]);
        $shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    private function product(Shop $shop, float $gst = 12, float $price = 0): Product
    {
        return Product::factory()->create([
            'shop_id' => $shop->id,
            'price' => $price,
            'universal_product_id' => UniversalProduct::factory()->create(['gst_rate' => $gst])->id,
        ]);
    }

    private function batch(Product $product, string $no, array $attrs = []): Batch
    {
        return Batch::create($attrs + [
            'shop_id' => $product->shop_id, 'product_id' => $product->id, 'batch_no' => $no,
            'quantity' => 10, 'expiry_date' => now()->addYear(),
        ]);
    }

    private function bill(Shop $shop, Product $product, int $qty, array $extra = [])
    {
        return $this->actingAs($this->owner)->withSession(['current_shop' => $shop->id])->post('/orders', $extra + [
            'items' => [['product' => ['value' => $product->id], 'quantity' => $qty]],
            'discount' => 0,
        ]);
    }

    public function test_calculator_inclusive_and_exclusive(): void
    {
        // Retail: ₹112 incl. 12% GST.
        $this->assertSame(
            ['gross' => 112.0, 'discount_amount' => 0.0, 'taxable_amount' => 100.0, 'tax_amount' => 12.0, 'total' => 112.0],
            BillCalculator::line(112, 1, 12, 0, true)
        );
        // Wholesale: ₹100 + 12% GST, 10% discount applied before GST.
        $this->assertSame(
            ['gross' => 200.0, 'discount_amount' => 20.0, 'taxable_amount' => 180.0, 'tax_amount' => 21.6, 'total' => 201.6],
            BillCalculator::line(100, 2, 12, 10, false)
        );

        $totals = BillCalculator::totals([
            BillCalculator::line(100, 2, 12, 10, false),
            BillCalculator::line(10.5, 1, 5, 10, false), // 9.45 + 0.47 = 9.92
        ]);
        $this->assertSame(211.52, $totals['net_amount'] + $totals['round_off'] * -1);
        $this->assertSame(212.0, $totals['net_amount']);
        $this->assertSame(0.48, $totals['round_off']);
        $this->assertSame(22.07, $totals['tax_amount']);
    }

    public function test_wholesale_adds_gst_on_top_of_selling_price(): void
    {
        $shop = $this->shop(Shop::TYPE_WHOLESALE);
        $product = $this->product($shop, 12, 999);
        $this->batch($product, 'W1', ['selling_price' => 100, 'mrp' => 150]);
        // Wholesale bills need a licensed buyer.
        $buyer = Customer::create(['shop_id' => $shop->id, 'name' => 'Licensed Buyer', 'dl_number' => 'DL-1']);

        $this->bill($shop, $product, 2, ['customer_id' => $buyer->id])->assertSessionHasNoErrors();

        $order = Order::with('orderItems')->firstOrFail();
        $this->assertFalse($order->prices_include_tax);
        $this->assertSame('200.00', $order->taxable_amount);
        $this->assertSame('24.00', $order->tax_amount);
        $this->assertSame('224.00', $order->net_amount);
        $item = $order->orderItems->first();
        $this->assertSame('100.00', $item->price);
        $this->assertSame('150.00', $item->mrp);
        $this->assertSame('12.00', $item->gst_rate);
    }

    public function test_rate_falls_back_from_selling_price_to_mrp_to_product_price(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 0, 7);
        // FEFO order: A, then B, then C.
        $this->batch($product, 'A', ['quantity' => 1, 'expiry_date' => now()->addMonth(), 'selling_price' => 20, 'mrp' => 25]);
        $this->batch($product, 'B', ['quantity' => 1, 'expiry_date' => now()->addMonths(2), 'mrp' => 30]);
        $this->batch($product, 'C', ['quantity' => 1, 'expiry_date' => now()->addMonths(3)]);

        $this->bill($shop, $product, 3)->assertSessionHasNoErrors();

        $prices = Order::firstOrFail()->orderItems()->orderBy('id')->pluck('price')->all();
        $this->assertSame(['20.00', '30.00', '7.00'], $prices);
        $this->assertSame('57.00', Order::firstOrFail()->net_amount);
    }

    public function test_batch_without_any_price_cannot_be_billed(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 12, 0);
        $this->batch($product, 'NOPRICE');

        $this->bill($shop, $product, 1)->assertSessionHas('error');
        $this->assertSame(0, Order::count());
        $this->assertSame(10, Batch::firstOrFail()->quantity);
    }

    public function test_guest_must_pay_in_full_but_customer_can_take_credit(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 0);
        $this->batch($product, 'B1', ['mrp' => 50]);

        $this->bill($shop, $product, 1, ['paid_amount' => 20])->assertSessionHas('error');
        $this->assertSame(0, Order::count());

        $customer = Customer::create(['shop_id' => $shop->id, 'name' => 'Credit Co']);
        $this->bill($shop, $product, 1, ['paid_amount' => 20, 'customer_id' => $customer->id])->assertSessionHasNoErrors();

        $order = Order::firstOrFail();
        $this->assertSame('partial', $order->payment_status);
        $this->assertEquals(30.0, $customer->fresh()->current_balance);
    }

    public function test_billing_screen_offers_only_sellable_batches_with_prices(): void
    {
        $shop = $this->shop();
        $product = $this->product($shop, 5);
        $this->batch($product, 'LATER', ['expiry_date' => now()->addMonths(6), 'mrp' => 40]);
        $this->batch($product, 'SOONER', ['expiry_date' => now()->addMonth(), 'mrp' => 40, 'selling_price' => 35]);
        $this->batch($product, 'EXPIRED', ['expiry_date' => now()->subDay(), 'mrp' => 40]);
        $this->batch($product, 'EMPTY', ['quantity' => 0, 'mrp' => 40]);
        $outOfStock = $this->product($shop);
        $this->batch($outOfStock, 'X', ['quantity' => 0]);

        $this->actingAs($this->owner)->withSession(['current_shop' => $shop->id])->get('/orders/create')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Create')
                ->where('pricesIncludeTax', true)
                ->has('products', 1)
                ->where('products.0.gst_rate', 5)
                ->has('products.0.batches', 2)
                ->where('products.0.batches.0.batch_no', 'SOONER')
                ->where('products.0.batches.0.rate', 35)
                ->where('products.0.batches.1.batch_no', 'LATER')
                ->where('products.0.batches.1.rate', 40));
    }

    public function test_a_discount_in_rupees_is_shared_over_the_lines(): void
    {
        $this->assertSame([33.33, 33.34, 33.33], BillCalculator::shareDiscount([10.0, 10.0, 10.0], 100));
        $this->assertSame([75.0, 25.0], BillCalculator::shareDiscount([300.0, 100.0], 100));
        $this->assertSame([0.0], BillCalculator::shareDiscount([0.0], 0));
        // However odd the amounts, the parts add up and none is above its line.
        mt_srand(7);
        for ($n = 0; $n < 300; $n++) {
            $gross = array_map(fn () => mt_rand(1, 99999) / 100, range(1, mt_rand(1, 20)));
            $discount = round(array_sum($gross) * mt_rand(0, 90) / 100, 2);
            $parts = BillCalculator::shareDiscount($gross, $discount);
            $this->assertSame($discount, round(array_sum($parts), 2));
            foreach ($parts as $i => $part) {
                $this->assertTrue($part >= 0 && $part <= $gross[$i], "{$part} of {$gross[$i]}");
            }
        }
    }
}
