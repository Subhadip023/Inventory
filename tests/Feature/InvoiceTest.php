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

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->shop = Shop::factory()->create([
            'user_id' => $this->owner->id,
            'gst_number' => '19ABCDE1234F1Z5',
            'registration_number' => 'WB/KOL/20B-1, 21B-2',
            'reg_upi_id' => 'shop@upi',
        ]);
        $this->shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);
    }

    private function actingInShop(?User $user = null)
    {
        return $this->actingAs($user ?? $this->owner)->withSession(['current_shop' => $this->shop->id]);
    }

    private function product(float $price, array $up = []): Product
    {
        return Product::factory()->create([
            'shop_id' => $this->shop->id,
            'price' => $price,
            'universal_product_id' => UniversalProduct::factory()->create($up + [
                'name' => 'Paracetamol 650',
                'manufacturer' => 'Acme Pharma',
                'hsn_code' => '30049099',
                'drug_schedule' => 'H',
            ])->id,
        ]);
    }

    private function placeOrder(array $payload): Order
    {
        $this->actingInShop()->post('/orders', $payload + ['discount' => 0])->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    public function test_invoice_has_shop_customer_batch_and_gst_totals(): void
    {
        $product = $this->product(10, ['gst_rate' => 12]);
        // Sale of 5 spans two batches: 3 from the earlier-expiring one (billed at
        // MRP, no selling price), 2 from the next (billed at its selling price).
        Batch::create(['shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'EARLY',
            'quantity' => 3, 'expiry_date' => now()->addMonths(2), 'mrp' => 12.5]);
        Batch::create(['shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'LATE',
            'quantity' => 10, 'expiry_date' => now()->addYear(), 'mrp' => 13, 'selling_price' => 11.2]);
        $customer = Customer::create(['shop_id' => $this->shop->id, 'name' => 'Asha Clinic', 'dl_number' => 'DL-9']);

        $order = $this->placeOrder([
            'customer_id' => $customer->id,
            'items' => [['product' => ['value' => $product->id], 'quantity' => 5]],
            'discount' => 10, 'paid_amount' => 20,
        ]);

        // Retail shop: prices include 12% GST.
        // EARLY: 3 × 12.50 = 37.50 − 10% = 33.75 → taxable 30.13, GST 3.62
        // LATE:  2 × 11.20 = 22.40 − 10% = 20.16 → taxable 18.00, GST 2.16
        // Total 53.91 → rounded to 54.00 (round off +0.09)
        $this->actingInShop()->get("/orders/{$order->id}/invoice")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Invoice')
                ->where('invoice.number', $order->bill_no)
                ->where('shop.gst_number', '19ABCDE1234F1Z5')
                ->where('shop.dl_number', 'WB/KOL/20B-1, 21B-2')
                ->where('shop.upi_id', 'shop@upi')
                ->where('customer.name', 'Asha Clinic')
                ->where('customer.dl_number', 'DL-9')
                ->has('items', 2)
                ->where('items.0.batch_no', 'EARLY')
                ->where('items.0.quantity', 3)
                ->where('items.0.expiry', now()->addMonths(2)->format('m/y'))
                ->where('items.0.mrp', 12.5)
                ->where('items.0.rate', 12.5)
                ->where('items.0.gst_rate', 12)
                ->where('items.0.taxable', 30.13)
                ->where('items.0.tax', 3.62)
                ->where('items.0.amount', 33.75)
                ->where('items.0.hsn', '30049099')
                ->where('items.0.schedule', 'H')
                ->where('items.0.manufacturer', 'Acme Pharma')
                ->where('items.1.batch_no', 'LATE')
                ->where('items.1.quantity', 2)
                ->where('items.1.rate', 11.2)
                ->where('items.1.amount', 20.16)
                ->has('gst_summary', 1)
                ->where('gst_summary.0.rate', 12)
                ->where('gst_summary.0.taxable', 48.13)
                ->where('gst_summary.0.tax', 5.78)
                ->where('gst_summary.0.cgst', 2.89)
                ->where('gst_summary.0.sgst', 2.89)
                ->where('totals.prices_include_tax', true)
                ->where('totals.subtotal', 59.9)
                ->where('totals.discount', 5.99)
                ->where('totals.taxable', 48.13)
                ->where('totals.tax', 5.78)
                ->where('totals.round_off', 0.09)
                ->where('totals.net', 54)
                ->where('totals.paid', 20)
                ->where('totals.due', 34)
                ->where('totals.total_quantity', 5));
    }

    public function test_guest_invoice_and_otc_items_have_no_schedule(): void
    {
        $product = $this->product(8, ['drug_schedule' => 'OTC']);
        Batch::create(['shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'B1', 'quantity' => 5]);

        $order = $this->placeOrder(['items' => [['product' => ['value' => $product->id], 'quantity' => 1]]]);

        $this->actingInShop()->get("/orders/{$order->id}/invoice")->assertInertia(fn (Assert $page) => $page
            ->where('customer', null)
            ->where('items.0.schedule', null)
            ->where('items.0.expiry', null)
            ->where('totals.due', 0));
    }

    public function test_invoice_still_shows_batch_after_batch_is_deleted(): void
    {
        $product = $this->product(10);
        $batch = Batch::create(['shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'GONE', 'quantity' => 5]);
        $order = $this->placeOrder(['items' => [['product' => ['value' => $product->id], 'quantity' => 1]]]);

        $batch->delete();

        $this->actingInShop()->get("/orders/{$order->id}/invoice")->assertInertia(fn (Assert $page) => $page
            ->where('items.0.batch_no', 'GONE'));
    }

    public function test_a_bill_keeps_the_note_it_was_made_with(): void
    {
        $product = $this->product(100);
        Batch::create(['shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'B1', 'quantity' => 9]);
        $save = fn (?string $note) => $this->actingInShop()->put("/shops/{$this->shop->id}", ['name' => $this->shop->name, 'bill_note' => $note]);
        $order = fn () => $this->placeOrder(['items' => [['product' => ['value' => $product->id], 'quantity' => 1]]]);
        $prints = fn (Order $o, ?string $note) => $this->actingInShop()->get("/orders/{$o->id}/invoice")->assertInertia(fn (Assert $page) => $page->where('invoice.note', $note)->etc());

        $before = $order();
        $save("  Returns within 7 days.\r\n\r\n ৭ দিনের মধ্যে ফেরত। \n")->assertSessionHasNoErrors();
        $seven = $order();
        $save('Returns within 5 days.')->assertSessionHasNoErrors();
        $this->actingInShop()->put("/shops/{$this->shop->id}", ['name' => $this->shop->name]); // not sent: kept
        $five = $order();
        $save('')->assertSessionHasNoErrors();

        $prints($before, null);
        $prints($seven, "Returns within 7 days.\n৭ দিনের মধ্যে ফেরত।");
        $prints($five, 'Returns within 5 days.');
        $prints($order(), null);

        $save("1\n2\n3\n4\n5")->assertSessionHasErrors('bill_note');
        $save(str_repeat('ক', 101))->assertSessionHasErrors('bill_note');
        $save(implode("\n", array_fill(0, 4, str_repeat('ক', 100))))->assertSessionHasNoErrors();
    }

    public function test_invoice_of_another_shop_is_forbidden(): void
    {
        $product = $this->product(10);
        Batch::create(['shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'B1', 'quantity' => 5]);
        $order = $this->placeOrder(['items' => [['product' => ['value' => $product->id], 'quantity' => 1]]]);

        $outsider = User::factory()->create();
        $otherShop = Shop::factory()->create(['user_id' => $outsider->id]);
        $otherShop->users()->attach($outsider->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        $this->actingAs($outsider)->withSession(['current_shop' => $otherShop->id])
            ->get("/orders/{$order->id}/invoice")->assertForbidden();

        $this->get('/logout');
        auth()->logout();
        $this->get("/orders/{$order->id}/invoice")->assertRedirect('/login');
    }

    public function test_several_invoices_print_together_in_order(): void
    {
        $product = $this->product(10);
        Batch::create(['shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'B1', 'quantity' => 20]);
        $sale = ['items' => [['product' => ['value' => $product->id], 'quantity' => 1]]];
        $a = $this->placeOrder($sale);
        $b = $this->placeOrder($sale);
        $c = $this->placeOrder($sale);

        // Order of ids in the link does not matter; duplicates and junk are dropped.
        $this->actingInShop()->get(route('orders.invoices', ['ids' => "{$c->id},{$a->id},{$c->id},abc"]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Invoices')
                ->has('invoices', 2)
                ->where('invoices.0.invoice.order_id', $a->id)
                ->where('invoices.1.invoice.order_id', $c->id)
                ->where('invoices.0.items.0.batch_no', 'B1')
                ->where('invoices.1.shop.gst_number', '19ABCDE1234F1Z5')
            );

        // Same data as the single invoice page.
        $single = $this->actingInShop()->get("/orders/{$b->id}/invoice")->viewData('page')['props'];
        $multi = $this->actingInShop()->get(route('orders.invoices', ['ids' => $b->id]))->viewData('page')['props']['invoices'][0];
        $this->assertEquals(collect($single)->only(array_keys($multi))->all(), $multi);
    }

    public function test_printing_several_invoices_skips_other_shops_orders(): void
    {
        $product = $this->product(10);
        Batch::create(['shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'B1', 'quantity' => 5]);
        $mine = $this->placeOrder(['items' => [['product' => ['value' => $product->id], 'quantity' => 1]]]);

        $outsider = User::factory()->create();
        $otherShop = Shop::factory()->create(['user_id' => $outsider->id]);
        $otherShop->users()->attach($outsider->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        // The other shop cannot print this shop's bill through the list link.
        $this->actingAs($outsider)->withSession(['current_shop' => $otherShop->id])
            ->get(route('orders.invoices', ['ids' => $mine->id]))
            ->assertRedirect(route('orders.index'))
            ->assertSessionHas('error');

        // Nothing selected.
        $this->actingInShop()->get(route('orders.invoices'))->assertRedirect(route('orders.index'));

        $this->get('/logout');
        auth()->logout();
        $this->get(route('orders.invoices', ['ids' => $mine->id]))->assertRedirect('/login');
    }
}
