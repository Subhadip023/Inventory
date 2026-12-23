<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\UniversalProduct;
use App\Models\User;
use App\Services\SupplierAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    private Supplier $supplier;

    private UniversalProduct $medicine;

    private string $expiry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->shop = $this->makeShop($this->owner);
        $this->supplier = $this->makeSupplier($this->shop);
        $this->medicine = UniversalProduct::factory()->create(['name' => 'Dolo 650', 'gst_rate' => 5]);
        $this->expiry = now()->addYears(2)->toDateString();
    }

    private function makeShop(User $owner, array $attrs = []): Shop
    {
        $shop = Shop::factory()->create($attrs + ['user_id' => $owner->id, 'type' => Shop::TYPE_WHOLESALE, 'gst_number' => '19ABCDE'.random_int(1000, 9999).'F1Z5']);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    private function makeSupplier(Shop $shop, string $name = 'Kolkata Pharma'): Supplier
    {
        return Supplier::create(['shop_id' => $shop->id, 'name' => $name, 'dl_number' => 'WB/20B-1']);
    }

    private function in(?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)->withSession(['current_shop' => $this->shop->id]);
    }

    /** 100 units at ₹10 + 5% GST = ₹1,050. */
    private function line(array $attrs = []): array
    {
        return $attrs + [
            'universal_product_id' => $this->medicine->id, 'batch_no' => 'A12', 'expiry_date' => $this->expiry,
            'quantity' => 100, 'free_quantity' => 0, 'rate' => 10, 'discount' => 0, 'gst_rate' => 5, 'mrp' => 20,
        ];
    }

    private function post_(array $attrs = [], ?User $as = null)
    {
        return $this->in($as)->post('/purchases', $attrs + [
            'supplier_id' => $this->supplier->id, 'bill_no' => 'KP-'.uniqid(), 'bill_date' => now()->toDateString(),
            'net_amount' => 1050, 'items' => [$this->line()],
        ]);
    }

    private function buy(array $attrs = []): Purchase
    {
        $this->post_($attrs)->assertSessionHasNoErrors();

        return Purchase::latest('id')->firstOrFail();
    }

    private function balance(?Supplier $supplier = null): float
    {
        return app(SupplierAccountService::class)->balance($supplier ?? $this->supplier);
    }

    public function test_a_bill_adds_the_medicine_its_batch_and_what_is_owed(): void
    {
        $purchase = $this->buy(['bill_no' => ' KP-7 ', 'paid_amount' => 300, 'payment_mode' => 'online']);

        $this->assertSame('KP-7', $purchase->bill_no);
        $this->assertEquals([1000, 50, 0, 1050], [$purchase->taxable_amount, $purchase->tax_amount, $purchase->round_off, $purchase->net_amount]);
        $batch = Batch::sole();
        $this->assertSame([$this->shop->id, 'A12', 100, $this->expiry], [$batch->shop_id, $batch->batch_no, $batch->quantity, $batch->expiry_date->toDateString()]);
        $this->assertEquals([10, 20], [$batch->purchase_price, $batch->mrp]);
        $this->assertSame($this->medicine->id, $batch->product->universal_product_id);
        $this->assertSame(750.0, $this->balance());

        $this->in()->get("/purchases/{$purchase->id}")->assertInertia(fn (Assert $p) => $p->component('Purchases/Show')
            ->where('paid', 300)->where('purchase.items.0.product.universal_product.name', 'Dolo 650')->where('purchase.supplier.name', 'Kolkata Pharma'));
    }

    public function test_the_same_batch_again_is_added_to_the_stock_left_at_the_average_cost(): void
    {
        $this->buy();
        Batch::sole()->update(['quantity' => 50, 'selling_price' => 14]);
        $this->buy(['items' => [$this->line(['batch_no' => 'a12', 'rate' => 13])], 'net_amount' => 1365]);

        $batch = Batch::sole();
        $this->assertSame(150, $batch->quantity);
        $this->assertEquals(12, $batch->purchase_price); // (50 x 10 + 100 x 13) / 150
        $this->assertEquals(14, $batch->selling_price);
    }

    public function test_free_goods_and_discount_lower_the_cost(): void
    {
        // 100 + 20 free at ₹10 less 10% = ₹900 + ₹45 GST.
        $this->buy(['items' => [$this->line(['free_quantity' => 20, 'discount' => 10])], 'net_amount' => 945]);

        $this->assertSame(120, Batch::sole()->quantity);
        $this->assertEquals(7.5, Batch::sole()->purchase_price);
    }

    public function test_gst_is_part_of_the_cost_when_it_cannot_be_claimed(): void
    {
        $this->shop->update(['gst_number' => null]);
        $this->buy();

        $this->assertEquals(10.5, Batch::sole()->purchase_price);
    }

    public function test_the_bill_total_must_match_the_lines(): void
    {
        $this->post_(['net_amount' => 1150])->assertSessionHasErrors('bill');
        $this->assertDatabaseCount('purchases', 0);
        $this->assertDatabaseCount('batches', 0);

        $this->assertEquals(-0.4, $this->buy(['net_amount' => 1049.60])->round_off);
        $this->assertEquals(40, $this->buy(['net_amount' => 1090, 'other_amount' => 40])->other_amount);
    }

    public function test_a_bill_is_entered_once_per_financial_year(): void
    {
        $this->travelTo('2026-05-10');
        $this->buy(['bill_no' => 'KP-1', 'bill_date' => '2026-03-31']);
        $this->post_(['bill_no' => 'kp-1', 'bill_date' => '2026-02-01'])->assertSessionHasErrors('bill');
        $this->buy(['bill_no' => 'KP-1', 'bill_date' => '2026-04-01']);
        $this->assertSame(2, Purchase::count());

        $other = $this->makeSupplier($this->shop, 'Other');
        $this->buy(['bill_no' => 'KP-1', 'supplier_id' => $other->id, 'bill_date' => '2026-04-01']);
    }

    public function test_a_different_expiry_or_mrp_on_the_same_batch_is_refused(): void
    {
        $this->buy();
        $this->post_(['items' => [$this->line(['mrp' => 22])]])->assertSessionHasErrors('bill');
        $this->post_(['items' => [$this->line(['expiry_date' => now()->addYears(3)->toDateString()])]])->assertSessionHasErrors('bill');
        $this->assertSame(100, Batch::sole()->quantity);

        // Nothing left of it: the new details are taken.
        Batch::sole()->update(['quantity' => 0]);
        $this->buy(['items' => [$this->line(['mrp' => 22, 'rate' => 11])], 'net_amount' => 1155]);
        $this->assertEquals([100, 22, 11], [Batch::sole()->quantity, Batch::sole()->mrp, Batch::sole()->purchase_price]);
    }

    public function test_impossible_bills_are_refused(): void
    {
        foreach ([
            'bill_date' => ['bill_date' => now()->addDays(3)->toDateString()],
            'paid_amount' => ['paid_amount' => 2000],
            'items' => ['items' => []],
            'items.0.expiry_date' => ['items' => [$this->line(['expiry_date' => now()->subDay()->toDateString()])]],
            'items.0.quantity' => ['items' => [$this->line(['quantity' => 0])]],
            'items.0.gst_rate' => ['items' => [$this->line(['gst_rate' => 12])]],
            'items.0.mrp' => ['items' => [$this->line(['mrp' => 0])]],
            'supplier_id' => ['supplier_id' => $this->makeSupplier($this->makeShop(User::factory()->create()))->id],
        ] as $error => $attrs) {
            $this->post_($attrs)->assertSessionHasErrors($error);
        }
        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_cancelling_takes_the_stock_out_and_keeps_the_money_on_account(): void
    {
        $this->buy();
        $wrong = $this->buy(['items' => [$this->line(['rate' => 13])], 'net_amount' => 1365, 'paid_amount' => 1365]);
        $this->assertEquals(11.5, Batch::sole()->purchase_price);

        $this->in()->post("/purchases/{$wrong->id}/cancel", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->in()->post("/purchases/{$wrong->id}/cancel", ['reason' => 'Entered twice'])->assertSessionHasNoErrors();

        $this->assertEquals([100, 10], [Batch::sole()->quantity, Batch::sole()->purchase_price]);
        $this->assertSame(-315.0, $this->balance()); // 1050 owed, 1365 paid
        $this->in()->post("/purchases/{$wrong->id}/cancel", ['reason' => 'Again'])->assertSessionHasErrors('reason');
        $this->assertSame(100, Batch::sole()->quantity);
    }

    public function test_a_bill_whose_stock_is_sold_cannot_be_cancelled(): void
    {
        $purchase = $this->buy(['items' => [$this->line(), $this->line(['batch_no' => 'B1'])], 'net_amount' => 2100]);
        Batch::where('batch_no', 'B1')->update(['quantity' => 60]);

        $this->in()->post("/purchases/{$purchase->id}/cancel", ['reason' => 'Mistake'])->assertSessionHasErrors('reason');
        $this->assertNull($purchase->fresh()->cancelled_at);
        $this->assertSame(100, Batch::where('batch_no', 'A12')->sole()->quantity);
    }

    public function test_payments_cover_their_own_bill_then_the_oldest(): void
    {
        $old = $this->buy(['bill_date' => now()->subDays(9)->toDateString()]);
        $mid = $this->buy(['bill_date' => now()->subDays(5)->toDateString()]);
        $new = $this->buy(['paid_amount' => 1050]);
        $this->in()->post("/suppliers/{$this->supplier->id}/payments", ['amount' => 1200, 'mode' => 'cheque', 'paid_on' => now()->toDateString()])->assertSessionHasNoErrors();

        $paid = app(SupplierAccountService::class)->settle([$this->supplier->id])['paid'];
        $this->assertSame([1050.0, 150.0, 1050.0], [$paid[$old->id], $paid[$mid->id], $paid[$new->id]]);
        $this->assertSame(900.0, $this->balance());

        // A wrong payment can be taken off again.
        $payment = SupplierPayment::latest('id')->first();
        $this->in()->delete("/suppliers/{$this->supplier->id}/payments/{$payment->id}")->assertSessionHasNoErrors();
        $this->assertSame(2100.0, $this->balance());
        $this->assertSoftDeleted($payment);
    }

    public function test_lists_add_up(): void
    {
        $this->buy(['paid_amount' => 50]);
        $gone = $this->buy(['items' => [$this->line(['batch_no' => 'C3'])]]);
        $this->in()->post("/purchases/{$gone->id}/cancel", ['reason' => 'Mistake']);
        $prepaid = $this->makeSupplier($this->shop, 'Prepaid Ltd');
        $this->in()->post("/suppliers/{$prepaid->id}/payments", ['amount' => 500, 'mode' => 'cash', 'paid_on' => now()->toDateString()]);

        $this->in()->get('/purchases')->assertInertia(fn (Assert $p) => $p->component('Purchases/Index')->has('purchases.data', 2)
            ->where('summary', ['bills' => 1, 'taxable' => 1000, 'gst' => 50, 'net' => 1050, 'owed' => 1000]));
        $this->in()->get('/purchases?to='.now()->subDays(2)->toDateString())->assertInertia(fn (Assert $p) => $p->has('purchases.data', 0)->where('summary.owed', 1000));
        $this->in()->get('/purchases?search=kolkata')->assertInertia(fn (Assert $p) => $p->has('purchases.data', 2));
        $this->in()->get('/suppliers')->assertInertia(fn (Assert $p) => $p->where('suppliers.data.0.balance', 1000)->where('suppliers.data.1.balance', -500));
        $this->in()->get("/suppliers/{$this->supplier->id}")->assertInertia(fn (Assert $p) => $p->where('summary.balance', 1000)->has('purchases', 2)->has('payments', 1)->where('canDelete', false));
        $this->in()->delete("/suppliers/{$this->supplier->id}")->assertSessionHas('error');
        $this->assertModelExists($this->supplier);
    }

    public function test_only_the_owner_or_someone_allowed_can_see_purchases(): void
    {
        $purchase = $this->buy();
        $staff = User::factory()->create();
        $this->shop->users()->attach($staff->id, ['role' => ShopUser::Shop_ROLES['staff']]);
        foreach (['/purchases', '/purchases/create', "/purchases/{$purchase->id}", '/suppliers', "/suppliers/{$this->supplier->id}"] as $url) {
            $this->in($staff)->get($url)->assertForbidden();
        }
        $this->post_([], $staff)->assertForbidden();
        $this->in($staff)->post('/suppliers', ['name' => 'X', 'dl_number' => '1'])->assertForbidden();
        $this->in($staff)->post("/suppliers/{$this->supplier->id}/payments", ['amount' => 1, 'mode' => 'cash', 'paid_on' => now()->toDateString()])->assertForbidden();
        $this->in($staff)->post("/purchases/{$purchase->id}/cancel", ['reason' => 'x'])->assertForbidden();

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->shop->id);
        $role = Role::create(['name' => 'Buyer', 'shop_id' => $this->shop->id, 'guard_name' => 'web']);
        $role->givePermissionTo('purchases.manage');
        $staff->assignRole($role);
        $this->in($staff->fresh())->get('/purchases')->assertOk();
    }

    public function test_another_shop_is_out_of_reach(): void
    {
        $purchase = $this->buy();
        $other = User::factory()->create();
        $otherShop = $this->makeShop($other);
        $as = fn () => $this->actingAs($other)->withSession(['current_shop' => $otherShop->id]);

        $as()->get("/purchases/{$purchase->id}")->assertForbidden();
        $as()->post("/purchases/{$purchase->id}/cancel", ['reason' => 'x'])->assertForbidden();
        $as()->get("/suppliers/{$this->supplier->id}")->assertForbidden();
        $as()->put("/suppliers/{$this->supplier->id}", ['name' => 'X', 'dl_number' => '1'])->assertForbidden();
        $as()->get('/purchases')->assertInertia(fn (Assert $p) => $p->has('purchases.data', 0)->where('summary.owed', 0));
    }

    public function test_wholesale_suppliers_need_a_drug_licence(): void
    {
        $this->in()->post('/suppliers', ['name' => 'No licence'])->assertSessionHasErrors('dl_number');
        $this->shop->update(['type' => Shop::TYPE_RETAIL]);
        $this->in()->post('/suppliers', ['name' => 'No licence'])->assertSessionHasNoErrors();
    }

    public function test_add_stock_adds_to_a_batch_instead_of_replacing_it(): void
    {
        $add = fn (array $attrs) => $this->in()->post('/store/batches', $attrs + ['universal_product_id' => $this->medicine->id, 'batch_no' => 'A12', 'quantity' => 100]);
        $add(['quantity' => 50, 'purchase_price' => 10, 'mrp' => 20, 'expiry_date' => $this->expiry]);
        $add([])->assertSessionHas('success', 'Added to batch A12: it now has 150.');
        $this->assertSame(150, Batch::sole()->quantity);
        $this->assertEquals([10, 20], [Batch::sole()->purchase_price, Batch::sole()->mrp]);
        $add(['mrp' => 25])->assertSessionHasErrors('universal_product_id');

        // A deleted batch comes back with only the new stock.
        Batch::sole()->delete();
        $add(['quantity' => 5])->assertSessionHasNoErrors();
        $this->assertSame(5, Batch::sole()->quantity);
        $this->assertSame(1, Product::count());
    }
}
