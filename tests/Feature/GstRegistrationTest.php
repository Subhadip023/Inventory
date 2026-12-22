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
use Tests\TestCase;

/** Only a shop with a GSTIN may charge GST. */
class GstRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const GSTIN = '19ABCDE1234F1Z5';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
    }

    private function shop(int $type, ?string $gstin): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $this->owner->id, 'type' => $type, 'gst_number' => $gstin]);
        $shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    private function inShop(Shop $shop)
    {
        return $this->actingAs($this->owner)->withSession(['current_shop' => $shop->id]);
    }

    /** Bill 10 units of a 5% GST product from one batch. */
    private function bill(Shop $shop, array $batch): Order
    {
        $product = Product::factory()->create([
            'shop_id' => $shop->id, 'price' => 0,
            'universal_product_id' => UniversalProduct::factory()->create(['gst_rate' => 5])->id,
        ]);
        Batch::create($batch + ['shop_id' => $shop->id, 'product_id' => $product->id, 'batch_no' => 'B1',
            'quantity' => 100, 'expiry_date' => now()->addYear()]);
        $customer = Customer::create(['shop_id' => $shop->id, 'name' => 'City Chemists', 'dl_number' => 'DL-1']);

        $this->inShop($shop)->post('/orders', [
            'customer_id' => $customer->id, 'discount' => 0,
            'items' => [['product' => ['value' => $product->id], 'quantity' => 10]],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return Order::with('orderItems')->latest('id')->firstOrFail();
    }

    private function assertBill(Order $order, string $taxable, string $tax, string $net, string $gstRate): void
    {
        $this->assertSame([$taxable, $tax, $net, $gstRate], [
            $order->taxable_amount, $order->tax_amount, $order->net_amount, $order->orderItems->first()->gst_rate,
        ]);
    }

    public function test_wholesale_adds_gst_only_with_gstin(): void
    {
        $this->assertBill($this->bill($this->shop(Shop::TYPE_WHOLESALE, self::GSTIN), ['selling_price' => 100]), '1000.00', '50.00', '1050.00', '5.00');
        $this->assertBill($this->bill($this->shop(Shop::TYPE_WHOLESALE, null), ['selling_price' => 100]), '1000.00', '0.00', '1000.00', '0.00');
    }

    public function test_retail_price_is_unchanged_but_has_no_gst_without_gstin(): void
    {
        $this->assertBill($this->bill($this->shop(Shop::TYPE_RETAIL, self::GSTIN), ['mrp' => 105]), '1000.00', '50.00', '1050.00', '5.00');
        $this->assertBill($this->bill($this->shop(Shop::TYPE_RETAIL, null), ['mrp' => 105]), '1050.00', '0.00', '1050.00', '0.00');
    }

    public function test_rate_worked_out_from_mrp_is_the_same_without_gstin(): void
    {
        // ₹105 less 5% GST = ₹100, less the default 20% margin = ₹80.
        $order = $this->bill($this->shop(Shop::TYPE_WHOLESALE, null), ['mrp' => 105]);

        $this->assertSame('80.00', $order->orderItems->first()->price);
        $this->assertBill($order, '800.00', '0.00', '800.00', '0.00');
    }

    public function test_bill_screen_matches_the_server(): void
    {
        foreach ([[self::GSTIN, true, 5], [null, false, 0]] as [$gstin, $registered, $rate]) {
            $shop = $this->shop(Shop::TYPE_WHOLESALE, $gstin);
            $this->bill($shop, ['mrp' => 105]);

            $this->inShop($shop)->get('/orders/create')->assertInertia(fn (Assert $page) => $page
                ->where('gstRegistered', $registered)
                ->where('products.0.gst_rate', $rate)
                ->where('products.0.batches.0.rate', 80));
        }
    }

    public function test_invoice_hides_gst_without_gstin(): void
    {
        $shop = $this->shop(Shop::TYPE_WHOLESALE, null);
        $order = $this->bill($shop, ['selling_price' => 100]);

        $this->inShop($shop)->get("/orders/{$order->id}/invoice")->assertInertia(fn (Assert $page) => $page
            ->where('totals.show_gst', false)
            ->where('gst_summary', []));
    }

    public function test_old_bill_that_charged_gst_still_shows_it(): void
    {
        $shop = $this->shop(Shop::TYPE_WHOLESALE, self::GSTIN);
        $order = $this->bill($shop, ['selling_price' => 100]);
        $shop->update(['gst_number' => null]);

        $this->inShop($shop)->get("/orders/{$order->id}/invoice")->assertInertia(fn (Assert $page) => $page
            ->where('totals.show_gst', true)
            ->where('totals.tax', 50)
            ->has('gst_summary', 1));
    }

    public function test_shop_gstin_is_validated_normalised_and_can_be_cleared(): void
    {
        $shop = $this->shop(Shop::TYPE_WHOLESALE, null);
        $save = fn (array $data) => $this->actingAs($this->owner)->put("/shops/{$shop->id}", ['name' => $shop->name] + $data);

        $save(['gst_number' => 'N/A'])->assertSessionHasErrors('gst_number');
        $save(['gst_number' => ' 19abcde1234f1z5 '])->assertSessionHasNoErrors();
        $this->assertSame(self::GSTIN, $shop->fresh()->gst_number);

        $save([])->assertSessionHasNoErrors(); // field not sent: keep it
        $this->assertSame(self::GSTIN, $shop->fresh()->gst_number);

        $save(['gst_number' => ''])->assertSessionHasNoErrors();
        $this->assertNull($shop->fresh()->gst_number);
    }

    public function test_new_shop_gstin_is_validated(): void
    {
        $this->actingAs($this->owner)->post('/shops', ['name' => 'Bad GSTIN', 'type' => 2, 'gst_number' => 'N/A'])
            ->assertSessionHasErrors('gst_number');
        $this->actingAs($this->owner)->post('/shops', ['name' => 'No GSTIN', 'type' => 2, 'gst_number' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull(Shop::where('name', 'No GSTIN')->firstOrFail()->gst_number);
    }
}
