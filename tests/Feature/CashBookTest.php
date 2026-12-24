<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\CashBook;
use App\Models\CashEntry;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CashBookTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    private Product $product;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 06:00:00'); // 11:30 am in India
        $this->today = '2026-12-24';
        $this->owner = User::factory()->create();
        $this->shop = $this->makeShop($this->owner);
        // ₹100 a piece, no GST.
        $this->product = Product::factory()->create(['shop_id' => $this->shop->id, 'is_active' => true, 'universal_product_id' => UniversalProduct::factory()->create(['gst_rate' => 0])->id]);
        Batch::create(['shop_id' => $this->shop->id, 'product_id' => $this->product->id, 'batch_no' => 'B1', 'quantity' => 1000, 'expiry_date' => '2030-01-01', 'purchase_price' => 50, 'mrp' => 100]);
    }

    private function makeShop(User $owner): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $owner->id, 'type' => Shop::TYPE_RETAIL, 'gst_number' => null]);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    private function in(?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)->withSession(['current_shop' => $this->shop->id]);
    }

    private function start(string $day = '2026-12-01', float $cash = 1000, float $bank = 5000): void
    {
        $this->in()->post('/finance/book', ['starts_on' => $day, 'opening_cash' => $cash, 'opening_bank' => $bank])->assertSessionHasNoErrors();
    }

    private function add(string $kind, float $amount, array $attrs = [])
    {
        return $this->in()->post('/finance/entries', $attrs + ['kind' => $kind, 'amount' => $amount, 'account' => 'cash', 'entry_on' => $this->today]
            + ($kind === 'expense' ? ['category' => 'Rent'] : []));
    }

    private function bill(int $pieces, array $attrs = []): Order
    {
        $this->in()->post('/orders', $attrs + ['discount' => 0, 'items' => [['product' => ['value' => $this->product->id], 'quantity' => $pieces]]])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        return Order::latest('id')->firstOrFail();
    }

    private function assertBook(array $cash, array $bank, string $query = ''): void
    {
        $figures = fn (array $f) => array_combine(['opening', 'in', 'out', 'closing'], array_map('floatval', $f));
        $page = $this->in()->get('/finance'.$query)->assertOk()->viewData('page')['props']['summary'];
        $this->assertEquals(['cash' => $figures($cash), 'bank' => $figures($bank)], $page);
    }

    public function test_every_way_money_moves_is_in_the_book(): void
    {
        $this->start();
        $customer = Customer::create(['shop_id' => $this->shop->id, 'name' => 'Asha']);
        $supplier = Supplier::create(['shop_id' => $this->shop->id, 'name' => 'Kolkata Pharma']);

        $this->bill(3);                                                                              // cash +300
        $this->bill(2, ['payment_mode' => 'online']);                                                // bank +200
        $this->bill(5, ['customer_id' => $customer->id, 'paid_amount' => 100]);                      // cash +100
        $this->in()->post("/customers/{$customer->id}/payments", ['amount' => 150, 'mode' => 'online'])->assertSessionHasNoErrors(); // bank +150
        $cancelled = $this->bill(4);                                                                 // cash +400, then -400
        $this->in()->post("/orders/{$cancelled->id}/cancel", ['reason' => 'Wrong', 'paid_action' => 'refund', 'refund_mode' => 'cash'])->assertSessionHasNoErrors();
        $returned = $this->bill(6);                                                                  // cash +600, then bank -200
        $this->in()->post("/orders/{$returned->id}/returns", ['reason' => 'Extra', 'paid_action' => 'refund', 'refund_mode' => 'online',
            'items' => [['order_item_id' => $returned->orderItems()->first()->id, 'quantity' => 2, 'restock' => true]]])->assertSessionHasNoErrors();
        foreach ([['cash', 70], ['cheque', 900]] as [$mode, $amount]) {                              // cash -70, bank -900
            $this->in()->post("/suppliers/{$supplier->id}/payments", ['amount' => $amount, 'mode' => $mode, 'paid_on' => $this->today])->assertSessionHasNoErrors();
        }
        $this->add('expense', 250.50);                                                               // cash -250.50
        $this->add('owner_in', 1000, ['account' => 'bank']);                                         // bank +1000
        $this->add('owner_out', 40);                                                                 // cash -40
        $this->add('transfer', 500);                                                                 // cash -500, bank +500

        $this->assertBook([1000, 1400, 1260.50, 1139.50], [5000, 1850, 1100, 5750]);
        $this->in()->get('/finance')->assertInertia(fn (Assert $p) => $p->component('Finance/CashBook')
            ->where('rows.total', 15)->where('cashNow', 1139.5)->where('can_manage_finance', true));
        $titles = array_column($this->in()->get('/finance')->viewData('page')['props']['rows']['data'], 'title');
        foreach (["Bill {$cancelled->bill_no}", "Refund, cancelled bill {$cancelled->bill_no}", 'Refund, return RET-000001', 'Paid Kolkata Pharma', 'Rent', 'Owner put money in', 'Cash put in the bank'] as $title) {
            $this->assertContains($title, $titles);
        }
    }

    public function test_money_taken_back_out_of_the_records_leaves_the_book(): void
    {
        $this->start();
        $supplier = Supplier::create(['shop_id' => $this->shop->id, 'name' => 'S']);
        $this->in()->post("/suppliers/{$supplier->id}/payments", ['amount' => 70, 'mode' => 'cash', 'paid_on' => $this->today]);
        $this->add('transfer', 100);
        $this->in()->delete("/suppliers/{$supplier->id}/payments/".SupplierPayment::sole()->id);
        $entry = CashEntry::sole();
        $this->in()->delete("/finance/entries/{$entry->id}")->assertSessionHas('success');

        $this->assertBook([1000, 0, 0, 1000], [5000, 0, 0, 5000]);
        $this->assertSame($this->owner->id, CashEntry::withTrashed()->sole()->deleted_by);
    }

    public function test_days_follow_the_indian_calendar_and_balances_carry_over(): void
    {
        $this->travelTo('2026-12-23 18:29:00'); // 11:59 pm on the 23rd
        $this->start('2026-12-23');
        $this->bill(1);
        $this->travelTo('2026-12-23 18:31:00'); // 12:01 am on the 24th
        $this->bill(2);
        $this->add('expense', 50, ['entry_on' => '2026-12-23']);

        $this->assertBook([1000, 100, 50, 1050], [5000, 0, 0, 5000], '?from=2026-12-23&to=2026-12-23');
        $this->assertBook([1050, 200, 0, 1250], [5000, 0, 0, 5000]);
        $this->assertBook([1000, 300, 50, 1250], [5000, 0, 0, 5000], '?from=2026-12-01&to=2026-12-24');
        $this->in()->get('/finance?from=2026-12-23&to=2026-12-24')->assertInertia(fn (Assert $p) => $p
            ->where('rows.data.0.day', '2026-12-24')->where('rows.data.1.day', '2026-12-23')->where('rows.data.2.day', '2026-12-23'));
    }

    public function test_nothing_from_before_the_book_starts_is_counted(): void
    {
        $this->bill(1);
        $this->travelTo('2026-12-25 06:00:00');
        $this->today = '2026-12-25';
        $this->start('2026-12-25', 100, 0);
        $this->add('expense', 30, ['entry_on' => '2026-12-20'])->assertSessionHas('info');

        $this->assertBook([100, 0, 0, 100], [0, 0, 0, 0], '?from=2026-12-01&to=2026-12-25');
        $this->assertBook([100, 0, 0, 100], [0, 0, 0, 0], '?from=2026-12-01&to=2026-12-10');
        $this->in()->get('/finance/expenses')->assertInertia(fn (Assert $p) => $p->where('expenses.total', 1)->where('totals.0.total', 30));
    }

    public function test_a_count_needs_a_reason_when_it_differs_and_puts_the_book_right(): void
    {
        $this->start();
        $this->in()->post('/finance/count', ['counted' => 1000])->assertSessionHasNoErrors();
        $this->in()->post('/finance/count', ['counted' => 940.5])->assertSessionHasErrors('note');
        $this->assertSame(1, CashEntry::count());
        $this->in()->post('/finance/count', ['counted' => 940.5, 'note' => 'Wrong change'])->assertSessionHas('success', 'Cash counted: ₹940.50, short.');

        $this->assertBook([1000, 0, 59.5, 940.5], [5000, 0, 0, 5000]);
        $this->in()->post('/finance/count', ['counted' => 941, 'note' => 'Found a coin']);
        $this->assertBook([1000, 0.5, 59.5, 941], [5000, 0, 0, 5000]);
    }

    public function test_expenses_are_listed_and_totalled_by_category(): void
    {
        $this->add('expense', 800, ['category' => 'Rent', 'paid_to' => 'Landlord']);
        $this->add('expense', 20, ['category' => 'Transport']);
        $this->add('expense', 30, ['category' => 'Transport', 'account' => 'bank']);
        $this->add('expense', 5, ['entry_on' => '2026-11-30']);
        $this->add('owner_out', 999);

        $this->in()->get('/finance/expenses')->assertInertia(fn (Assert $p) => $p->component('Finance/Expenses')
            ->where('expenses.total', 3)->where('totals', [['category' => 'Rent', 'total' => 800], ['category' => 'Transport', 'total' => 50]]));
        $this->in()->get('/finance/expenses?all=1')->assertInertia(fn (Assert $p) => $p->where('expenses.total', 4));
        $this->in()->get('/finance/expenses?category=Transport')->assertInertia(fn (Assert $p) => $p
            ->where('expenses.total', 2)->where('expenses.data.0.amount', 30)->has('totals', 2));
    }

    public function test_an_expense_can_be_corrected_and_the_old_version_is_kept(): void
    {
        $this->start();
        $this->add('expense', 500, ['paid_to' => 'Landlord']);
        $entry = CashEntry::sole();
        $save = fn (array $attrs = [], ?int $id = null) => $this->in()->put('/finance/entries/'.($id ?? $entry->id), $attrs + ['kind' => 'expense', 'category' => 'Rent',
            'account' => 'cash', 'amount' => 500, 'entry_on' => $this->today, 'paid_to' => 'Landlord', 'note' => null]);

        $save()->assertSessionHas('success');
        $this->assertSame(1, CashEntry::withTrashed()->count()); // nothing changed
        $save(['amount' => 0])->assertSessionHasErrors('amount');
        $save(['kind' => 'owner_in'])->assertSessionHasErrors('kind');

        $save(['category' => 'Transport', 'account' => 'bank', 'amount' => 450.25, 'entry_on' => '2026-12-20', 'paid_to' => null])->assertSessionHasNoErrors();
        $this->assertBook([1000, 0, 0, 1000], [5000, 0, 450.25, 4549.75], '?from=2026-12-01&to=2026-12-24');
        $now = CashEntry::sole();
        $this->assertSame([$entry->id, 'Transport', null, '2026-12-20'], [$now->id, $now->category, $now->paid_to, $now->entry_on->toDateString()]);
        $before = CashEntry::onlyTrashed()->sole();
        $this->assertSame(['Rent', '-500.00', $this->owner->id], [$before->category, $before->amount, $before->deleted_by]);

        // Only expenses are edited; other entries are removed and entered again.
        $this->add('owner_in', 10);
        $save([], CashEntry::latest('id')->first()->id)->assertNotFound();
    }

    public function test_wrong_entries_are_refused(): void
    {
        $this->add('expense', 0)->assertSessionHasErrors('amount');
        $this->add('expense', -5)->assertSessionHasErrors('amount');
        $this->add('expense', 5, ['category' => ''])->assertSessionHasErrors('category');
        $this->add('expense', 5, ['category' => 'Other'])->assertSessionHasErrors('note');
        $this->add('expense', 5, ['entry_on' => '2026-12-25'])->assertSessionHasErrors('entry_on');
        $this->add('count', 5)->assertSessionHasErrors('kind');
        $this->add('owner_in', 5, ['account' => 'gold'])->assertSessionHasErrors('account');
        $this->assertSame(0, CashEntry::count());
        $this->in()->post('/finance/count', ['counted' => 5])->assertNotFound(); // no book yet
        $this->in()->get('/finance')->assertInertia(fn (Assert $p) => $p->where('book', null)->where('summary', null));
    }

    public function test_only_the_owner_or_someone_allowed_can_see_the_money(): void
    {
        $this->start();
        $this->add('expense', 5);
        $entry = CashEntry::sole();
        $staff = User::factory()->create();
        $this->shop->users()->attach($staff->id, ['role' => ShopUser::Shop_ROLES['staff']]);
        $try = function (User $user) use ($entry) {
            $this->in($user)->get('/finance')->assertForbidden();
            $this->in($user)->get('/finance/expenses')->assertForbidden();
            $this->in($user)->post('/finance/book', ['starts_on' => $this->today, 'opening_cash' => 1, 'opening_bank' => 1])->assertForbidden();
            $this->in($user)->post('/finance/count', ['counted' => 1])->assertForbidden();
            $this->in($user)->post('/finance/entries', ['kind' => 'owner_out', 'amount' => 1, 'account' => 'cash', 'entry_on' => $this->today])->assertForbidden();
            $this->in($user)->put("/finance/entries/{$entry->id}", ['kind' => 'expense', 'category' => 'Rent', 'amount' => 1, 'account' => 'cash', 'entry_on' => $this->today])->assertForbidden();
            $this->in($user)->delete("/finance/entries/{$entry->id}")->assertForbidden();
        };
        $try($staff);
        $this->in($staff)->get('/orders')->assertInertia(fn (Assert $p) => $p->where('can_manage_finance', false));

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->shop->id);
        $role = Role::create(['name' => 'Accounts', 'shop_id' => $this->shop->id, 'guard_name' => 'web']);
        $role->givePermissionTo('finance.manage');
        $staff->assignRole($role);
        $this->in($staff->fresh())->get('/finance')->assertOk();

        // Another shop's owner sees and touches only their own.
        $other = User::factory()->create();
        $otherShop = $this->makeShop($other);
        $as = fn () => $this->actingAs($other)->withSession(['current_shop' => $otherShop->id]);
        $as()->put("/finance/entries/{$entry->id}", ['kind' => 'expense', 'category' => 'Rent', 'amount' => 1, 'account' => 'cash', 'entry_on' => $this->today])->assertNotFound();
        $as()->delete("/finance/entries/{$entry->id}")->assertNotFound();
        $as()->get('/finance/expenses?all=1')->assertInertia(fn (Assert $p) => $p->where('expenses.total', 0));
        $as()->get('/finance')->assertInertia(fn (Assert $p) => $p->where('book', null));
        $this->assertSame(1, CashBook::count());
    }
}
