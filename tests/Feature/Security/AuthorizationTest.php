<?php

namespace Tests\Feature\Security;

use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Regression tests for the authorization holes found in the security audit.
 * Each test is an attack that used to succeed and must now be refused.
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $admin = User::factory()->create(['email' => 'superadmin@shopessy.com']);
        $admin->forceFill(['is_super_admin' => true])->save();

        return $admin;
    }

    private function shopOwnedBy(User $owner): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $owner->id]);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    public function test_phpinfo_route_is_gone(): void
    {
        $this->get('/php-info')->assertNotFound();
    }

    public function test_superadmin_is_not_granted_by_email_alone(): void
    {
        $user = User::factory()->create(['email' => 'superadmin@shopessy.com']);

        $this->assertFalse($user->isSuperAdmin());
        $this->actingAs($user)->get('/superadmin/dashboard')->assertForbidden();
    }

    public function test_is_super_admin_cannot_be_mass_assigned(): void
    {
        $user = User::create([
            'name' => 'x', 'email' => 'x@example.com', 'password' => 'secret123', 'is_super_admin' => true,
        ]);

        $this->assertFalse($user->fresh()->isSuperAdmin());
    }

    public function test_user_cannot_change_superadmin_password(): void
    {
        $admin = $this->superAdmin();
        $attacker = User::factory()->create();

        $this->actingAs($attacker)
            ->patch("/users/{$admin->id}", ['password' => 'pwned123', 'password_confirmation' => 'pwned123'])
            ->assertForbidden();

        $this->assertFalse(Hash::check('pwned123', $admin->fresh()->password));
    }

    public function test_user_cannot_edit_or_delete_unrelated_user(): void
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();

        $this->actingAs($attacker)->get("/users/{$victim->id}/edit")->assertForbidden();
        $this->actingAs($attacker)->patch("/users/{$victim->id}", ['name' => 'hacked'])->assertForbidden();
        $this->actingAs($attacker)->delete("/users/{$victim->id}")->assertForbidden();

        $this->assertNotSoftDeleted($victim);
        $this->assertNotSame('hacked', $victim->fresh()->name);
    }

    public function test_user_can_manage_users_they_added(): void
    {
        $owner = User::factory()->create();
        $staff = User::factory()->create(['added_by' => $owner->id]);

        $this->actingAs($owner)->patch("/users/{$staff->id}", ['name' => 'Renamed'])->assertRedirect();
        $this->assertSame('Renamed', $staff->fresh()->name);

        $this->actingAs($owner)->delete("/users/{$staff->id}")->assertRedirect();
        $this->assertSoftDeleted($staff);
    }

    public function test_user_cannot_change_another_users_profile_image(): void
    {
        Storage::fake('public');
        $victim = User::factory()->create();
        $attacker = User::factory()->create();

        $this->actingAs($attacker)->post('/users-add-profile', [
            'user_id' => $victim->id,
            'profile_image' => UploadedFile::fake()->image('a.png'),
        ])->assertForbidden();
    }

    public function test_user_listing_is_scoped(): void
    {
        $me = User::factory()->create();
        $mine = User::factory()->create(['added_by' => $me->id]);
        $stranger = User::factory()->create();

        $this->actingAs($me)->get('/users')->assertInertia(fn ($page) => $page
            ->has('users', 2)
            ->where('users.0.id', fn ($id) => in_array($id, [$me->id, $mine->id]))
            ->where('users.1.id', fn ($id) => in_array($id, [$me->id, $mine->id]))
        );
        $this->assertNotNull($stranger);
    }

    public function test_guest_cannot_change_shop_logo(): void
    {
        Storage::fake('public');
        $shop = $this->shopOwnedBy(User::factory()->create());

        $this->post('/editShopeImage', [
            'shop_id' => $shop->id,
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertRedirect('/login');
    }

    public function test_non_owner_cannot_edit_shop_or_logo(): void
    {
        Storage::fake('public');
        $shop = $this->shopOwnedBy(User::factory()->create());
        $attacker = User::factory()->create();

        $this->actingAs($attacker)->get("/shops/{$shop->id}/edit")->assertForbidden();
        $this->actingAs($attacker)->put("/shops/{$shop->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->actingAs($attacker)->post('/editShopeImage', [
            'shop_id' => $shop->id,
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertForbidden();

        $this->assertNotSame('Hacked', $shop->fresh()->name);
    }

    public function test_owner_can_update_shop(): void
    {
        $owner = User::factory()->create();
        $shop = $this->shopOwnedBy($owner);

        $this->actingAs($owner)->put("/shops/{$shop->id}", ['name' => 'New Name'])->assertRedirect();
        $this->assertSame('New Name', $shop->fresh()->name);
    }

    public function test_svg_logo_upload_is_rejected(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create();
        $shop = $this->shopOwnedBy($owner);
        $svg = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->actingAs($owner)->post('/editShopeImage', ['shop_id' => $shop->id, 'logo' => $svg])
            ->assertSessionHasErrors('logo');
    }

    public function test_shop_roles_require_shop_ownership(): void
    {
        $shop = $this->shopOwnedBy(User::factory()->create());
        $attacker = User::factory()->create();

        $this->get('/store/staff')->assertRedirect('/login');
        $as = fn () => $this->actingAs($attacker)->withSession(['current_shop' => $shop->id]);
        $as()->get('/store/staff')->assertForbidden();
        $as()->post('/store/staff-roles', ['name' => 'evil'])->assertForbidden();
    }

    public function test_owner_can_create_and_assign_shop_role(): void
    {
        $owner = User::factory()->create();
        $shop = $this->shopOwnedBy($owner);
        $staff = User::factory()->create();
        $shop->users()->attach($staff->id, ['role' => ShopUser::Shop_ROLES['staff']]);

        $as = fn () => $this->actingAs($owner)->withSession(['current_shop' => $shop->id]);
        $as()->post('/store/staff-roles', ['name' => 'cashier'])->assertRedirect();
        $role = \Spatie\Permission\Models\Role::where('shop_id', $shop->id)->where('name', 'cashier')->firstOrFail();

        $as()->put("/store/staff/{$staff->id}", ['role_id' => $role->id])->assertSessionHas('success');

        setPermissionsTeamId($shop->id);
        $this->assertTrue($staff->fresh()->hasRole('cashier'));
    }

    public function test_settings_routes_require_auth(): void
    {
        $this->get('/user/settings')->assertRedirect('/login');
        $this->post('/user/settings', ['theme' => 'dark'])->assertRedirect('/login');
    }

    public function test_settings_update_existing_row_instead_of_inserting(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/user/settings', ['theme' => 'dark']);
        $this->actingAs($user)->post('/user/settings', ['theme' => 'light']);

        $this->assertSame(1, \App\Models\UserSetting::where('user_id', $user->id)->count());
        $this->assertSame('light', \App\Models\UserSetting::where('user_id', $user->id)->value('theme'));
    }

    public function test_catalogue_search_requires_auth_and_does_not_dump_everything(): void
    {
        \App\Models\UniversalProduct::factory()->count(3)->create();
        $user = User::factory()->create();

        $this->postJson('/search-universal-product', ['search' => ''])->assertUnauthorized();
        $this->actingAs($user)->postJson('/search-universal-product', ['search' => ''])
            ->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_superadmin_users_page_renders(): void
    {
        $this->actingAs($this->superAdmin())->get('/superadmin/users')->assertOk();
    }

    public function test_setshop_rejects_shop_user_does_not_belong_to(): void
    {
        $shop = $this->shopOwnedBy(User::factory()->create());
        $attacker = User::factory()->create();

        $this->actingAs($attacker)->post('/setShop', ['shop_id' => $shop->id])->assertRedirect(route('home'));
        $this->assertNull(session('current_shop'));
    }
}
