<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-03-15 12:00', 'Asia/Kolkata'));
        $this->owner = User::factory()->create(['name' => 'Owner']);
        $this->shop = $this->makeShop($this->owner);
    }

    private function makeShop(User $owner): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $owner->id, 'type' => Shop::TYPE_RETAIL]);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    /** @param string $at time in India */
    private function order(string $at = '2026-03-15 10:00', array $attrs = []): Order
    {
        $order = new Order($attrs + ['shop_id' => $this->shop->id, 'created_by' => $this->owner->id, 'net_amount' => 100, 'paid_amount' => 100, 'payment_status' => 'paid', 'status' => 'Pending']);
        $order->created_at = Carbon::parse($at, 'Asia/Kolkata')->utc();
        $order->save();

        return $order;
    }

    private function open(array $query = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)->withSession(['current_shop' => $this->shop->id])
            ->get('/orders?'.http_build_query($query))->assertOk();
    }

    /** @param Order[] $expected */
    private function assertFinds(array $query, array $expected): void
    {
        $ids = collect($this->open($query)->viewData('page')['props']['orders']['data'])->pluck('id')->sort()->values()->all();
        $this->assertSame(collect($expected)->pluck('id')->sort()->values()->all(), $ids, json_encode($query));
    }

    public function test_dates_are_whole_days_in_india(): void
    {
        $before = $this->order('2026-03-13 23:59:59');
        $first = $this->order('2026-03-14 00:00:00'); // still 13 March in UTC
        $last = $this->order('2026-03-14 23:59:59');
        $after = $this->order('2026-03-15 00:00:00');

        $this->assertFinds(['from' => '2026-03-14', 'to' => '2026-03-14'], [$first, $last]);
        $this->assertFinds(['from' => '2026-03-14'], [$first, $last, $after]);
        $this->assertFinds(['to' => '2026-03-14'], [$before, $first, $last]);
        $this->assertFinds(['from' => '2026-03-15', 'to' => '2026-03-14'], [$first, $last, $after]); // swapped
    }

    public function test_ready_made_ranges(): void
    {
        $this->travelTo(Carbon::parse('2026-03-31 01:00', 'Asia/Kolkata')); // 30 March in UTC; no 31 February
        $this->open()->assertInertia(fn (Assert $page) => $page
            ->where('presets.Today', ['2026-03-31', '2026-03-31'])
            ->where('presets.Yesterday', ['2026-03-30', '2026-03-30'])
            ->where('presets.Last 7 days', ['2026-03-25', '2026-03-31'])
            ->where('presets.This month', ['2026-03-01', '2026-03-31'])
            ->where('presets.Last month', ['2026-02-01', '2026-02-28']));
    }

    public function test_payment_status(): void
    {
        $paid = $this->order();
        $part = $this->order(attrs: ['paid_amount' => 40, 'payment_status' => 'partial']);
        $unpaid = $this->order(attrs: ['paid_amount' => 0, 'payment_status' => 'unpaid']);
        $cancelled = $this->order(attrs: ['paid_amount' => 0, 'payment_status' => 'unpaid', 'cancelled_at' => now()]);

        $this->assertFinds(['status' => 'paid'], [$paid]);
        $this->assertFinds(['status' => 'due'], [$part, $unpaid]);
        $this->assertFinds(['status' => 'cancelled'], [$cancelled]);
        $this->assertFinds([], [$paid, $part, $unpaid, $cancelled]);

        $this->open(['from' => '2026-03-15'])->assertInertia(fn (Assert $page) => $page
            ->where('summary', ['bills' => 3, 'cancelled' => 1, 'amount' => 300, 'returned' => 0, 'due' => 160]));
    }

    public function test_search_by_bill_number_customer_or_phone(): void
    {
        $asha = Customer::create(['shop_id' => $this->shop->id, 'name' => 'Asha Medical', 'phone' => '9876543210']);
        $ravi = Customer::create(['shop_id' => $this->shop->id, 'name' => 'Ravi Stores', 'phone' => '9000000001']);
        $a = $this->order(attrs: ['customer_id' => $asha->id]);
        $b = $this->order(attrs: ['customer_id' => $ravi->id]);
        $guest = $this->order();

        $this->assertFinds(['search' => 'asha'], [$a]);
        $this->assertFinds(['search' => '98765'], [$a]);
        foreach (["{$guest->id}", "#{$guest->id}", 'INV-'.str_pad((string) $guest->id, 6, '0', STR_PAD_LEFT)] as $number) {
            $this->assertFinds(['search' => $number], [$guest]);
        }
        $this->assertFinds(['search' => 'nobody'], []);
        // The search must not loosen the other filters.
        $this->assertFinds(['search' => (string) $b->id, 'status' => 'due'], []);
    }

    public function test_staff_filter_and_other_shops_stay_hidden(): void
    {
        $staff = User::factory()->create(['name' => 'Bina']);
        $this->shop->users()->attach($staff->id, ['role' => ShopUser::Shop_ROLES['staff']]);
        $this->order();
        $theirs = $this->order(attrs: ['created_by' => $staff->id]);

        $stranger = User::factory()->create(['name' => 'Stranger']);
        $foreign = $this->order(attrs: ['shop_id' => $this->makeShop($stranger)->id, 'created_by' => $stranger->id]);

        $this->assertFinds(['staff' => $staff->id], [$theirs]);
        $this->assertFinds(['staff' => $stranger->id], []);
        $this->assertFinds(['search' => (string) $foreign->id], []);
        $this->open()->assertInertia(fn (Assert $page) => $page
            ->where('staff', [['id' => $staff->id, 'name' => 'Bina'], ['id' => $this->owner->id, 'name' => 'Owner']]));

        $this->open(['status' => 'paid'], $staff)->assertInertia(fn (Assert $page) => $page
            ->where('filteredProfit', null)->where('profitPeriods', null)->where('profits', null)->where('summary.bills', 2));
    }

    public function test_profit_follows_the_filters(): void
    {
        foreach (['2026-03-15 10:00' => 60, '2026-02-10 10:00' => 90] as $at => $cost) {
            $product = \App\Models\Product::factory()->create(['shop_id' => $this->shop->id]);
            $this->order($at)->orderItems()->create(['product_id' => $product->id, 'quantity' => 1, 'price' => 100, 'cost_price' => $cost, 'taxable_amount' => 100, 'total' => 100]);
        }

        $this->open(['all' => 1])->assertInertia(fn (Assert $page) => $page->where('filteredProfit', null)->where('summary', null)
            ->where('profitPeriods.today.profit', 40)->where('profitPeriods.month.profit', 40));
        $this->open(['from' => '2026-02-01', 'to' => '2026-02-28'])->assertInertia(fn (Assert $page) => $page
            ->where('filteredProfit.profit', 10)->where('filteredProfit.bills', 1)->where('profitPeriods', null)->has('profits', 1));
        $this->open(['from' => '2026-02-01'])->assertInertia(fn (Assert $page) => $page->where('filteredProfit.profit', 50));
    }

    public function test_pages_keep_the_filters_and_totals_cover_all_pages(): void
    {
        for ($i = 0; $i < 52; $i++) {
            $this->order();
        }
        $this->order('2026-01-01 10:00');

        $this->open(['from' => '2026-03-01', 'page' => 2])->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 2)->where('orders.last_page', 2)->where('summary.bills', 52)->where('summary.amount', 5200)
            ->where('filters', ['from' => '2026-03-01'])
            ->where('orders.prev_page_url', fn ($url) => str_contains($url, 'from=2026-03-01')));
    }

    public function test_opens_on_todays_bills_but_everything_can_still_be_seen(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15 01:00', 'Asia/Kolkata')); // still 14 March in UTC
        $yesterday = $this->order('2026-03-14 23:59');
        $today = $this->order('2026-03-15 00:30');

        $this->assertFinds([], [$today]);
        $this->assertFinds(['page' => 1], [$today]);
        $this->assertFinds(['all' => 1], [$yesterday, $today]);
        $this->assertFinds(['search' => (string) $yesterday->id], [$yesterday]);
        $this->assertFinds(['status' => 'paid'], [$yesterday, $today]);

        $this->open()->assertInertia(fn (Assert $page) => $page->where('isDefaultView', true)
            ->where('filters', ['from' => '2026-03-15', 'to' => '2026-03-15'])->where('summary.bills', 1)
            ->where('filteredProfit', null)->has('profitPeriods.today')->has('profitPeriods.month'));
        $this->open(['all' => 1])->assertInertia(fn (Assert $page) => $page->where('isDefaultView', false)
            ->where('summary', null)->has('profitPeriods.month'));
    }

    #[DataProvider('nonsense')]
    public function test_bad_values_are_ignored(array $query): void
    {
        $order = $this->order();
        $this->assertFinds($query, [$order]);
    }

    public static function nonsense(): array
    {
        return [
            'impossible date' => [['from' => '2026-02-31', 'to' => 'tomorrow']],
            'unknown status' => [['status' => 'deleted']],
            'lists instead of text' => [['search' => ['a'], 'from' => ['b'], 'staff' => ['c']]],
            'staff not a number' => [['staff' => "1' OR 1=1"]],
        ];
    }
}
