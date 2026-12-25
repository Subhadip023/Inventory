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
use App\Services\StaffService;
use App\Support\ShopPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Workers of a shop, their roles, and what each permission really opens. */
class StaffAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->shop = $this->makeShop($this->owner);
        $product = Product::factory()->create(['shop_id' => $this->shop->id, 'is_active' => true, 'universal_product_id' => UniversalProduct::factory()->create()->id]);
        // The cost is a number that appears nowhere else.
        $this->batch = Batch::create(['shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => 'B1', 'quantity' => 10,
            'expiry_date' => now()->addDays(20)->toDateString(), 'mrp' => 100, 'purchase_price' => 61.37]);
    }

    private function makeShop(User $owner): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $owner->id, 'type' => Shop::TYPE_WHOLESALE, 'wholesale_markup' => 13.57]);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);
        app(StaffService::class)->addDefaultRoles($shop);

        return $shop;
    }

    private function in(?User $as = null, ?Shop $shop = null)
    {
        return $this->actingAs($as ?? $this->owner)->withSession(['current_shop' => ($shop ?? $this->shop)->id]);
    }

    private function role(string $name, ?Shop $shop = null): Role
    {
        return Role::where('shop_id', ($shop ?? $this->shop)->id)->where('name', $name)->firstOrFail();
    }

    /** A worker whose own role has just these permissions, added the way the owner does it. */
    private function worker(array $permissions = [], string $name = 'Ravi'): User
    {
        $this->in()->post('/store/staff-roles', ['name' => "Role of {$name}", 'permissions' => $permissions])->assertSessionHasNoErrors();
        $this->in()->post('/store/staff', ['name' => $name, 'email' => strtolower($name).'@example.com', 'password' => 'first-pass', 'role_id' => $this->role("Role of {$name}")->id])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        return User::where('email', strtolower($name).'@example.com')->firstOrFail();
    }

    public function test_the_owner_adds_changes_and_removes_a_worker(): void
    {
        $ravi = $this->worker(['finance.manage']);
        $this->assertTrue(Hash::check('first-pass', $ravi->password));
        $this->assertFalse($ravi->isSuperAdmin());
        $this->in($ravi)->post('/setShop', ['shop_id' => $this->shop->id])->assertRedirect(route('shop.dashboard'));
        $this->in($ravi)->get('/finance')->assertOk();

        $this->in()->put("/store/staff/{$ravi->id}", ['role_id' => $this->role('Billing staff')->id, 'password' => 'second-pass'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('second-pass', $ravi->fresh()->password));
        $this->in($ravi->fresh())->get('/finance')->assertForbidden();
        $this->in()->get('/store/staff')->assertInertia(fn (Assert $p) => $p->has('staff', 2)->where('staff.0.is_owner', true)
            ->where('staff.1.role', 'Billing staff')->where('staff.1.can_set_password', true)->where('logins', []));

        $this->in()->delete("/store/staff/{$ravi->id}")->assertSessionHas('success');
        foreach (['/orders', '/customers', '/store/batches', '/store/staff'] as $url) {
            $this->in($ravi->fresh())->get($url)->assertForbidden();
        }
        $this->assertSame(0, DB::table('model_has_roles')->where('model_id', $ravi->id)->count());

        // Their login is still there to add again.
        $this->in()->get('/store/staff')->assertInertia(fn (Assert $p) => $p->where('logins.0.id', $ravi->id));
        $this->in()->post('/store/staff', ['user_id' => $ravi->id, 'role_id' => $this->role('Manager')->id])->assertSessionHasNoErrors();
        $this->in($ravi->fresh())->get('/purchases')->assertOk();
        $this->in()->post('/store/staff', ['user_id' => $ravi->id, 'role_id' => $this->role('Manager')->id])->assertSessionHasErrors('user_id');
    }

    public function test_every_permission_opens_its_own_page_and_no_other(): void
    {
        $pages = ['finance.manage' => ['/finance', '/finance/loans', '/finance/profit'], 'purchases.manage' => ['/purchases', '/suppliers'], 'stock.manage' => ["/store/products/{$this->batch->product_id}/edit"]];
        foreach (array_keys(ShopPermissions::ALL) as $n => $permission) {
            $user = $this->worker([$permission], "W{$n}");
            foreach ($pages as $needs => $urls) {
                foreach ($urls as $url) {
                    $this->in($user)->get($url)->assertStatus($needs === $permission ? 200 : 403);
                }
            }
            $can = ['stock.manage' => 'canManageStock', 'orders.manage_profit' => 'canManageProfit', 'orders.return_items' => 'canReturnItems',
                'orders.override_credit' => 'canOverrideCredit', 'purchases.manage' => 'canManagePurchases', 'finance.manage' => 'canManageFinance'];
            $this->assertSame([$permission], array_keys(array_filter($can, fn ($method) => $user->{$method}($this->shop->id))));
            // Always the owner's.
            foreach (['/store/staff', '/store/pricing-formulas', "/shops/{$this->shop->id}/edit"] as $url) {
                $this->in($user)->get($url)->assertForbidden();
            }
        }
    }

    public function test_a_worker_cannot_change_stock_or_products_without_the_permission(): void
    {
        $data = ['batch_no' => 'B1', 'quantity' => 999, 'mrp' => 100];
        $ravi = $this->worker();
        $this->in($ravi)->get('/store/batches')->assertInertia(fn (Assert $p) => $p->where('canManageStock', false)->has('batches', 1));
        $this->in($ravi)->put("/store/batches/{$this->batch->id}", $data)->assertForbidden();
        $this->in($ravi)->post('/store/batches', ['product_id' => $this->batch->product_id, 'batch_no' => 'NEW'] + $data)->assertForbidden();
        $this->in($ravi)->delete("/store/batches/{$this->batch->id}")->assertForbidden();
        $this->in($ravi)->put("/store/products/{$this->batch->product_id}", ['sku' => 'X', 'price' => 1])->assertForbidden();
        $this->in($ravi)->delete("/store/products/{$this->batch->product_id}")->assertForbidden();
        $this->assertSame([1, 10], [Batch::count(), (int) $this->batch->fresh()->quantity]);

        // With it, but without seeing cost, the purchase price can't be changed.
        $asha = $this->worker(['stock.manage'], 'Asha');
        $this->in($asha)->put("/store/batches/{$this->batch->id}", ['purchase_price' => 1] + $data)->assertSessionHasNoErrors();
        $this->assertEquals([999, 61.37], [$this->batch->fresh()->quantity, (float) $this->batch->fresh()->purchase_price]);
        $this->in($asha)->post('/store/batches', ['product_id' => $this->batch->product_id, 'purchase_price' => 1, 'batch_no' => 'NEW'] + $data)->assertSessionHasNoErrors();
        $this->assertNull(Batch::where('batch_no', 'NEW')->value('purchase_price'));
    }

    public function test_purchase_prices_are_not_sent_to_workers_who_may_not_see_them(): void
    {
        $hidden = $this->worker(['stock.manage', 'orders.return_items', 'orders.override_credit', 'finance.manage']);
        $sees = $this->worker(['orders.manage_profit'], 'Asha');
        $customer = Customer::create(['shop_id' => $this->shop->id, 'name' => 'C', 'dl_number' => 'WB1'])->id;
        $this->in()->post('/orders', ['customer_id' => $customer, 'discount' => 0, 'items' => [['product' => ['value' => $this->batch->product_id], 'quantity' => 1]]])->assertSessionMissing('error');
        $order = Order::firstOrFail()->id;

        $urls = ['/store/batches', '/store/products', "/store/products/{$this->batch->product_id}/edit", '/store/expiry', '/store/dashboard', '/orders/create', '/orders', "/orders/{$order}", "/orders/{$order}/invoice", '/order-book', '/order-book/create', '/order-book/buying'];
        foreach ($urls as $url) {
            $body = json_encode($this->in($hidden)->get($url)->assertOk()->viewData('page')['props']);
            foreach (['61.37', '552.33', '13.57', '"purchase_price"', '"cost_value"', '"cost_price"'] as $leak) {
                $this->assertStringNotContainsString($leak, $body, "{$url} gives away {$leak}");
            }
        }
        foreach (['/store/batches', '/store/expiry', '/store/dashboard', '/orders/create'] as $url) {
            $this->assertStringContainsString('61.37', json_encode($this->in($sees)->get($url)->viewData('page')['props']), $url);
        }
    }

    public function test_only_those_who_approve_credit_set_a_credit_limit(): void
    {
        $data = ['name' => 'C', 'dl_number' => 'WB1', 'credit_limit' => 50000];
        $ravi = $this->worker();
        $this->in($ravi)->post('/customers', $data)->assertSessionHasNoErrors();
        $customer = Customer::firstOrFail();
        $this->assertEquals(0, $customer->credit_limit);
        $this->in()->put("/customers/{$customer->id}", ['credit_limit' => 700] + $data)->assertSessionHasNoErrors();
        $this->in($ravi)->put("/customers/{$customer->id}", ['name' => 'New name'] + $data)->assertSessionHasNoErrors();
        $this->assertEquals(['New name', 700], [$customer->fresh()->name, (float) $customer->fresh()->credit_limit]);
        $this->in($this->worker(['orders.override_credit'], 'Asha'))->put("/customers/{$customer->id}", $data)->assertSessionHasNoErrors();
        $this->assertEquals(50000, $customer->fresh()->credit_limit);
    }

    public function test_a_role_works_only_in_its_own_shop(): void
    {
        $second = $this->makeShop($this->owner);
        $ravi = $this->worker(array_keys(ShopPermissions::ALL));
        $this->in(null, $second)->post('/store/staff', ['user_id' => $ravi->id, 'role_id' => $this->role('Billing staff', $second)->id])->assertSessionHasNoErrors();

        $this->in($ravi, $second)->get('/finance')->assertForbidden();
        $this->in($ravi->fresh())->get('/finance')->assertOk();
        // Leaving one shop does not touch the other.
        $this->in(null, $second)->delete("/store/staff/{$ravi->id}");
        $this->in($ravi->fresh())->get('/finance')->assertOk();
    }

    public function test_workers_and_other_owners_cannot_manage_staff(): void
    {
        $ravi = $this->worker(array_keys(ShopPermissions::ALL));
        $manager = $this->role('Manager');
        $stranger = User::factory()->create();
        $other = $this->makeShop($stranger);

        // A worker can't raise their own access.
        $this->in($ravi)->put("/store/staff/{$ravi->id}", ['role_id' => $manager->id])->assertForbidden();
        $this->in($ravi)->post('/store/staff', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'long-enough', 'role_id' => $manager->id])->assertForbidden();
        $this->in($ravi)->delete("/store/staff/{$this->owner->id}")->assertForbidden();
        $this->in($ravi)->post('/store/staff-roles', ['name' => 'X'])->assertForbidden();
        $this->in($ravi)->put("/store/staff-roles/{$manager->id}", ['name' => 'X'])->assertForbidden();
        $this->in($ravi)->delete("/store/staff-roles/{$manager->id}")->assertForbidden();

        // Another shop's owner reaches neither this shop's people nor its roles.
        $as = fn () => $this->in($stranger, $other);
        $as()->put("/store/staff/{$ravi->id}", ['role_id' => $this->role('Manager', $other)->id])->assertNotFound();
        $as()->delete("/store/staff/{$ravi->id}")->assertNotFound();
        $as()->post('/store/staff', ['user_id' => $ravi->id, 'role_id' => $this->role('Manager', $other)->id])->assertSessionHasErrors('user_id');
        $as()->post('/store/staff', ['name' => 'Y', 'email' => 'y@example.com', 'password' => 'long-enough', 'role_id' => $manager->id])->assertSessionHasErrors('role_id');
        $as()->put("/store/staff-roles/{$manager->id}", ['name' => 'X'])->assertNotFound();
        $as()->delete("/store/staff-roles/{$manager->id}")->assertNotFound();

        // The owner can't lock themselves out, nor set the password of a login they did not make.
        $this->in()->delete("/store/staff/{$this->owner->id}")->assertForbidden();
        $this->shop->users()->attach($stranger->id, ['role' => ShopUser::Shop_ROLES['staff']]);
        $this->in()->put("/store/staff/{$stranger->id}", ['role_id' => $manager->id, 'password' => 'taken-over'])->assertForbidden();
        $this->assertFalse(Hash::check('taken-over', $stranger->fresh()->password));
        $this->assertSame('Manager', $manager->fresh()->name);
    }

    public function test_roles_hold_only_permissions_that_work(): void
    {
        $this->in()->post('/store/staff-roles', ['name' => 'X', 'permissions' => ['batches.edit']])->assertSessionHasErrors('permissions.0');
        $this->in()->post('/store/staff-roles', ['name' => 'Manager'])->assertSessionHasErrors('name');
        $this->worker();
        $this->in()->delete('/store/staff-roles/'.$this->role('Role of Ravi')->id)->assertSessionHas('error');
        $this->in()->delete('/store/staff-roles/'.$this->role('Accountant')->id)->assertSessionHas('success');
        $this->assertEqualsCanonicalizing(array_keys(ShopPermissions::ALL), Permission::pluck('name')->all());
    }

    public function test_the_update_keeps_who_could_change_stock_and_leaves_existing_roles_alone(): void
    {
        $migration = require database_path('migrations/2026_12_27_000000_keep_only_checked_permissions.php');
        $migration->down();
        $keeper = Role::create(['name' => 'Keeper', 'shop_id' => $this->shop->id, 'guard_name' => 'web'])->syncPermissions(['batches.edit', 'orders.view', 'finance.manage']);
        $this->role('Accountant')->delete();
        $migration->up();

        $this->assertEqualsCanonicalizing(['stock.manage', 'finance.manage'], $keeper->fresh()->permissions->pluck('name')->all());
        $this->assertSame(['Accountant', 'Billing staff', 'Keeper', 'Manager'], Role::where('shop_id', $this->shop->id)->orderBy('name')->pluck('name')->all());
        $this->assertCount(3, $this->role('Accountant')->permissions);
    }

    public function test_a_new_shop_starts_with_the_default_roles(): void
    {
        $this->actingAs($this->owner)->post('/shops', ['name' => 'Fresh Pharma', 'type' => Shop::TYPE_WHOLESALE])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $shop = Shop::where('name', 'Fresh Pharma')->firstOrFail();
        $this->assertSame(['Accountant', 'Billing staff', 'Manager'], Role::where('shop_id', $shop->id)->orderBy('name')->pluck('name')->all());
    }
}
