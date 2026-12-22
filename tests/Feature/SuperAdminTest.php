<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();

        return $admin;
    }

    private function shopOwnedBy(User $owner, array $attrs = []): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $owner->id] + $attrs);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    public function test_non_superadmin_cannot_reach_any_superadmin_page_or_action(): void
    {
        $user = User::factory()->create();
        $shop = $this->shopOwnedBy($user);

        $this->actingAs($user)->get('/superadmin/dashboard')->assertForbidden();
        $this->actingAs($user)->get('/superadmin/users')->assertForbidden();
        $this->actingAs($user)->get('/superadmin/shops')->assertForbidden();
        $this->actingAs($user)->post('/superadmin/users', [
            'name' => 'x', 'email' => 'x@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'is_super_admin' => true,
        ])->assertForbidden();
        $this->actingAs($user)->patch("/superadmin/shops/{$shop->id}/status", ['status' => 'inactive'])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
        $this->assertSame('active', $shop->fresh()->status);
    }

    public function test_dashboard_shows_platform_stats(): void
    {
        $admin = $this->superAdmin();
        $owner = User::factory()->create();
        $shop = $this->shopOwnedBy($owner);
        $this->shopOwnedBy(User::factory()->create(), ['status' => 'inactive', 'type' => Shop::TYPE_WHOLESALE]);
        Order::factory()->create(['shop_id' => $shop->id, 'created_by' => $owner->id, 'net_amount' => 250]);

        $this->actingAs($admin)->get('/superadmin/dashboard')->assertInertia(fn ($page) => $page
            ->component('SuperAdmin/Dashboard')
            ->where('stats.shops', 2)
            ->where('stats.active_shops', 1)
            ->where('stats.suspended_shops', 1)
            ->where('stats.wholesale_shops', 1)
            ->where('stats.super_admins', 1)
            ->where('stats.orders_today', 1)
            ->where('stats.revenue_today', 250)
            ->where('topShops.0.id', $shop->id)
        );
    }

    public function test_superadmin_can_create_user_and_grant_super_admin(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post('/superadmin/users', [
            'name' => 'New Admin', 'email' => 'new@example.com',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
            'is_super_admin' => true,
        ])->assertRedirect(route('superadmin.users.index'));

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue(Hash::check('secret123', $user->password));
        $this->assertSame($admin->id, (int) $user->added_by);
    }

    public function test_creating_a_user_requires_a_password(): void
    {
        $this->actingAs($this->superAdmin())
            ->post('/superadmin/users', ['name' => 'No Pass', 'email' => 'nopass@example.com'])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'nopass@example.com']);
    }

    public function test_superadmin_can_edit_user_and_keep_password_when_blank(): void
    {
        $admin = $this->superAdmin();
        $user = User::factory()->create(['password' => 'original1']);

        $this->actingAs($admin)->patch("/superadmin/users/{$user->id}", [
            'name' => 'Renamed', 'email' => $user->email, 'password' => '', 'is_super_admin' => false,
        ])->assertRedirect(route('superadmin.users.index'));

        $user->refresh();
        $this->assertSame('Renamed', $user->name);
        $this->assertTrue(Hash::check('original1', $user->password));
        $this->assertFalse($user->isSuperAdmin());
    }

    public function test_superadmin_cannot_remove_own_super_admin_access(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->patch("/superadmin/users/{$admin->id}", [
            'name' => $admin->name, 'email' => $admin->email, 'is_super_admin' => false,
        ])->assertSessionHas('error');

        $this->assertTrue($admin->fresh()->isSuperAdmin());
    }

    public function test_superadmin_can_soft_delete_a_regular_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->superAdmin())->delete("/superadmin/users/{$user->id}")
            ->assertRedirect(route('superadmin.users.index'));

        $this->assertSoftDeleted($user);
    }

    public function test_cannot_delete_self_another_superadmin_or_a_shop_owner(): void
    {
        $admin = $this->superAdmin();
        $otherAdmin = $this->superAdmin();
        $owner = User::factory()->create();
        $this->shopOwnedBy($owner);

        foreach ([$admin, $otherAdmin, $owner] as $target) {
            $this->actingAs($admin)->delete("/superadmin/users/{$target->id}")->assertSessionHas('error');
            $this->assertNotSoftDeleted($target);
        }
    }

    public function test_shops_page_lists_and_filters_shops(): void
    {
        $admin = $this->superAdmin();
        $this->shopOwnedBy(User::factory()->create(), ['name' => 'Alpha Pharma']);
        $this->shopOwnedBy(User::factory()->create(), ['name' => 'Beta Meds', 'status' => 'inactive']);

        $this->actingAs($admin)->get('/superadmin/shops')->assertInertia(fn ($page) => $page
            ->component('SuperAdmin/Shops')
            ->has('shops.data', 2)
            ->where('counts.inactive', 1)
        );

        $this->actingAs($admin)->get('/superadmin/shops?status=inactive')->assertInertia(fn ($page) => $page
            ->has('shops.data', 1)
            ->where('shops.data.0.name', 'Beta Meds')
        );

        $this->actingAs($admin)->get('/superadmin/shops?search=Alpha')->assertInertia(fn ($page) => $page
            ->has('shops.data', 1)
            ->where('shops.data.0.name', 'Alpha Pharma')
        );
    }

    public function test_suspended_shop_cannot_be_entered_and_kicks_out_active_session(): void
    {
        $admin = $this->superAdmin();
        $owner = User::factory()->create();
        $shop = $this->shopOwnedBy($owner);

        // Owner is inside the shop.
        $this->actingAs($owner)->post('/setShop', ['shop_id' => $shop->id])->assertRedirect(route('shop.dashboard'));

        $this->actingAs($admin)->patch("/superadmin/shops/{$shop->id}/status", ['status' => 'inactive'])->assertRedirect();
        $this->assertSame('inactive', $shop->fresh()->status);

        // Next request inside the shop is bounced out.
        $this->actingAs($owner)->withSession(['current_shop' => $shop->id])
            ->get('/store/products')
            ->assertRedirect(route('home'))
            ->assertSessionMissing('current_shop');

        // And they cannot select it again.
        $this->actingAs($owner)->post('/setShop', ['shop_id' => $shop->id])
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');

        // Reactivated: back in business.
        $this->actingAs($admin)->patch("/superadmin/shops/{$shop->id}/status", ['status' => 'active']);
        $this->actingAs($owner)->post('/setShop', ['shop_id' => $shop->id])->assertRedirect(route('shop.dashboard'));
    }

    public function test_shop_status_must_be_valid(): void
    {
        $shop = $this->shopOwnedBy(User::factory()->create());

        $this->actingAs($this->superAdmin())
            ->patch("/superadmin/shops/{$shop->id}/status", ['status' => 'deleted'])
            ->assertSessionHasErrors('status');
    }

    /** These add and edit in a pop-up; their unused addresses used to open blank or crash. */
    public function test_pages_that_do_not_exist_are_not_routed(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (['role', 'permission', 'tax', 'users-status', 'medicine-categories', 'universal-products'] as $page) {
            foreach (['create', '1', '1/edit'] as $path) {
                $status = $this->get("/superadmin/{$page}/{$path}")->status();
                $this->assertContains($status, [404, 405], "/superadmin/{$page}/{$path} answered {$status}");
            }
        }

        foreach (['role', 'tax', 'users-status', 'medicine-categories', 'universal-products'] as $page) {
            $this->get("/superadmin/{$page}")->assertOk();
        }
    }
}
