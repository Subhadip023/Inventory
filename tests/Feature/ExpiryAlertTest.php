<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExpiryAlertTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Shop $shop;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        // 10:00 IST on 2 Dec 2026.
        $this->travelTo(Carbon::parse('2026-12-02 04:30:00', 'UTC'));

        $this->owner = User::factory()->create();
        $this->shop = $this->makeShop($this->owner);
        $this->product = Product::factory()->create(['shop_id' => $this->shop->id, 'price' => 10]);
    }

    private function makeShop(User $owner): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $owner->id]);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    private function actingInShop(?User $user = null, ?Shop $shop = null)
    {
        return $this->actingAs($user ?? $this->owner)->withSession(['current_shop' => ($shop ?? $this->shop)->id]);
    }

    private function batch(string $no, ?string $expiry, int $qty = 10, float $cost = 5, ?Shop $shop = null, ?Product $product = null): Batch
    {
        return Batch::create([
            'shop_id' => ($shop ?? $this->shop)->id,
            'product_id' => ($product ?? $this->product)->id,
            'batch_no' => $no,
            'expiry_date' => $expiry,
            'quantity' => $qty,
            'purchase_price' => $cost,
            'mrp' => $cost * 2,
        ]);
    }

    /** One batch in each bucket plus edge cases. Today = 2026-12-02. */
    private function seedBatches(): void
    {
        $this->batch('EXP', '2026-12-01', 4, 5);         // expired yesterday
        $this->batch('TODAY', '2026-12-02', 2, 10);      // expires today: 0–30 bucket
        $this->batch('D30', '2027-01-01', 1, 1);         // day 30: 0–30
        $this->batch('D31', '2027-01-02', 3, 1);         // day 31: 31–60
        $this->batch('D90', '2027-03-02', 5, 1);         // day 90: 61–90
        $this->batch('D91', '2027-03-03', 5, 1);         // day 91: not alerted
        $this->batch('EMPTY', '2026-11-01', 0, 1);       // expired but no stock: ignored
        $this->batch('NODATE', null, 7, 1);              // missing expiry date
    }

    public function test_report_buckets_and_totals(): void
    {
        $this->seedBatches();

        $this->actingInShop()->get('/store/expiry')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Expiry/Index')
            ->where('today', '2026-12-02')
            ->where('summary.expired', ['batches' => 1, 'units' => 4, 'cost_value' => 20, 'mrp_value' => 40])
            ->where('summary.30.batches', 2)
            ->where('summary.30.units', 3)
            ->where('summary.30.cost_value', 21)
            ->where('summary.60.batches', 1)
            ->where('summary.90.batches', 1)
            ->where('missingExpiry', 1)
            // Default list: expired + next 90 days, soonest first.
            ->has('batches', 5)
            ->where('batches.0.batch_no', 'EXP')
            ->where('batches.0.days_left', -1)
            ->where('batches.1.batch_no', 'TODAY')
            ->where('batches.1.days_left', 0)
            ->where('batches.4.batch_no', 'D90')
            ->where('batches.4.days_left', 90));
    }

    public function test_report_filters_by_bucket_and_search(): void
    {
        $this->seedBatches();

        $this->actingInShop()->get('/store/expiry?bucket=60')->assertInertia(fn (Assert $page) => $page
            ->has('batches', 1)
            ->where('batches.0.batch_no', 'D31'));

        $this->actingInShop()->get('/store/expiry?search=D30')->assertInertia(fn (Assert $page) => $page
            ->has('batches', 1)
            ->where('batches.0.batch_no', 'D30'));

        $this->actingInShop()->get('/store/expiry?bucket=bogus')->assertSessionHasErrors('bucket');
    }

    public function test_report_is_scoped_to_shop_and_members(): void
    {
        $otherOwner = User::factory()->create();
        $otherShop = $this->makeShop($otherOwner);
        $otherProduct = Product::factory()->create(['shop_id' => $otherShop->id]);
        $this->batch('FOREIGN', '2026-12-01', 5, 1, $otherShop, $otherProduct);

        $this->actingInShop()->get('/store/expiry')->assertInertia(fn (Assert $page) => $page
            ->where('summary.expired.batches', 0)
            ->has('batches', 0));

        $this->actingInShop(User::factory()->create())->get('/store/expiry')->assertForbidden();
    }

    public function test_dashboard_and_sidebar_count(): void
    {
        $this->seedBatches();

        $this->actingInShop()->get('/store/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Shop/DashBoard')
            ->where('expiry.summary.expired.batches', 1)
            ->where('expiry.missing', 1)
            // Only expired + within 30 days: EXP, TODAY, D30.
            ->has('expiry.soonest', 3)
            ->where('expiry.soonest.0.batch_no', 'EXP')
            ->where('expiry_alert_count', 3));
    }

    public function test_sidebar_count_is_null_without_a_shop(): void
    {
        $this->actingAs($this->owner)->get('/profile')->assertInertia(fn (Assert $page) => $page
            ->where('expiry_alert_count', null));
    }

    public function test_today_follows_business_timezone_not_utc(): void
    {
        // 01:30 IST on 3 Dec is still 2 Dec in UTC.
        $this->travelTo(Carbon::parse('2026-12-02 20:00:00', 'UTC'));
        $this->assertSame('2026-12-03', Batch::today()->toDateString());

        $this->batch('LASTDAY', '2026-12-02', 10, 5);

        // Shown as expired in the report...
        $this->actingInShop()->get('/store/expiry?bucket=expired')->assertInertia(fn (Assert $page) => $page
            ->has('batches', 1)
            ->where('batches.0.days_left', -1));

        // ...and billing refuses to sell it.
        $this->actingInShop()->post('/orders', [
            'items' => [['product' => ['value' => $this->product->id], 'quantity' => 1]],
            'tax' => 0, 'discount' => 0,
        ])->assertSessionHas('error');
        $this->assertSame(0, Order::count());
    }
}
