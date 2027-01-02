<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Manufacturer;
use App\Models\MedicineCategory;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OwnProductTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private Shop $other;

    private array $belt;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->shop, $this->other] = [$this->shop(), $this->shop()];
        $this->belt = ['name' => 'Waist Belt Large', 'manufacturer' => 'Local Care', 'hsn_code' => '9021', 'gst_rate' => 5,
            'drug_schedule' => 'OTC', 'medicine_category_id' => MedicineCategory::create(['name' => 'Support'])->id];
    }

    private function shop(): Shop
    {
        $owner = User::factory()->create();
        $shop = Shop::factory()->create(['user_id' => $owner->id]);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    private function in(Shop $shop, ?User $as = null): self
    {
        return $this->actingAs($as ?? User::find($shop->user_id))->withSession(['current_shop' => $shop->id]);
    }

    private function add(array $data = []): UniversalProduct
    {
        return UniversalProduct::findOrFail($this->in($this->shop)->postJson('/store/own-products', $data + $this->belt)->assertCreated()->json('data.id'));
    }

    private function found(Shop $shop, string $text = 'waist'): array
    {
        return $this->in($shop)->postJson(route('products.search'), ['search' => $text])->assertOk()->json('data');
    }

    private function admin(): User
    {
        return tap(User::factory()->create(), fn (User $u) => $u->forceFill(['is_super_admin' => true])->save());
    }

    public function test_only_the_shop_that_added_it_can_see_and_use_it(): void
    {
        // What the owner may not decide is ignored.
        $belt = $this->add(['is_active' => true, 'verified' => true, 'shop_id' => $this->other->id]);
        $this->assertSame([false, false, $this->shop->id], [$belt->is_active, $belt->verified, $belt->shop_id]);

        $this->assertCount(1, $this->found($this->shop));
        $this->assertSame([], $this->found($this->other));

        $stock = ['universal_product_id' => $belt->id, 'batch_no' => 'B1', 'quantity' => 5, 'mrp' => 400];
        $this->in($this->other)->post('/store/batches', $stock)->assertSessionHasErrors('universal_product_id');
        $this->assertSame(0, Batch::count());
        $this->in($this->shop)->post('/store/batches', $stock)->assertSessionHasNoErrors();
        $this->assertSame($this->shop->id, Batch::sole()->shop_id);

        // Nor can another shop learn its name through a phone order.
        $order = ['customer_id' => \App\Models\Customer::create(['shop_id' => $this->other->id, 'name' => 'A'])->id, 'items' => [['universal_product_id' => $belt->id, 'quantity' => 1]]];
        $this->in($this->other)->post(route('order-book.store'), $order)->assertSessionHasErrors('items.0.universal_product_id');
        $order['customer_id'] = \App\Models\Customer::create(['shop_id' => $this->shop->id, 'name' => 'B'])->id;
        $this->in($this->shop)->post(route('order-book.store'), $order)->assertSessionHasNoErrors();
    }

    public function test_only_the_owner_adds_and_changes_them(): void
    {
        $belt = $this->add();
        $staff = User::factory()->create();
        $this->shop->users()->attach($staff->id, ['role' => ShopUser::Shop_ROLES['staff']]);

        $this->in($this->shop, $staff)->getJson('/store/own-products/create')->assertForbidden();
        $this->in($this->shop, $staff)->postJson('/store/own-products', ['name' => 'X'] + $this->belt)->assertForbidden();
        $this->in($this->shop, $staff)->putJson("/store/own-products/{$belt->id}", $this->belt)->assertForbidden();
        $this->in($this->other)->putJson("/store/own-products/{$belt->id}", $this->belt)->assertForbidden();
        // A session pointing at someone else's shop.
        $this->in($this->shop, User::find($this->other->user_id))->postJson('/store/own-products', $this->belt)->assertForbidden();

        $this->in($this->shop)->putJson("/store/own-products/{$belt->id}", ['name' => 'Waist Belt XL', 'gst_rate' => 18] + $this->belt)->assertOk();
        $this->assertSame(['Waist Belt XL', '18.00', false], [$belt->fresh()->name, $belt->fresh()->gst_rate, $belt->fresh()->is_active]);

        $catalogue = UniversalProduct::factory()->create();
        $this->in($this->shop)->putJson("/store/own-products/{$catalogue->id}", $this->belt)->assertForbidden();
    }

    public function test_one_already_in_the_list_is_refused(): void
    {
        $this->add();
        $post = fn (Shop $shop, array $data) => $this->in($shop)->postJson('/store/own-products', $data + $this->belt);
        $post($this->shop, ['name' => 'waist-belt  LARGE', 'manufacturer' => 'LOCAL CARE'])->assertJsonValidationErrors('name');
        $post($this->shop, ['manufacturer' => 'Another Make'])->assertCreated();
        // Another shop isn't told about it, and may add its own.
        $post($this->other, [])->assertCreated();

        Manufacturer::create(['name' => 'Gone Ltd', 'slug' => 'gone-ltd', 'is_active' => false]);
        $post($this->shop, ['manufacturer' => 'gone ltd'])->assertJsonValidationErrors('manufacturer');
        $post($this->shop, ['name' => 'Y', 'gst_rate' => 12])->assertJsonValidationErrors('gst_rate');
        $post($this->shop, ['name' => 'Y', 'hsn_code' => '90'])->assertJsonValidationErrors('hsn_code');
        $post($this->shop, ['name' => 'Y', 'hsn_code' => '3004 90 99'])->assertCreated();
    }

    public function test_super_admin_approves_one_for_every_shop(): void
    {
        $belt = $this->add();
        $admin = $this->admin();
        $this->in($this->shop)->post("/superadmin/universal-products/{$belt->id}/approve");
        $this->assertFalse($belt->fresh()->is_active);

        UniversalProduct::factory()->create();
        $this->actingAs($admin)->get('/superadmin/universal-products?visibility=private')->assertInertia(fn (Assert $page) => $page
            ->has('universalProducts.data', 1)->where('universalProducts.data.0.shop.name', $this->shop->name)->etc());

        $this->post("/superadmin/universal-products/{$belt->id}/approve")->assertSessionHas('success');
        $this->assertSame([true, true], [$belt->fresh()->is_active, $belt->fresh()->verified]);
        $seen = $this->found($this->other);
        $this->assertCount(1, $seen);
        $this->assertArrayNotHasKey('shop_id', $seen[0]);
        // It is everyone's now, so the shop can't change it.
        $this->in($this->shop)->putJson("/store/own-products/{$belt->id}", $this->belt)->assertForbidden();
    }

    public function test_a_private_product_does_not_keep_the_same_one_out_of_the_catalogue(): void
    {
        $belt = $this->add();
        $file = UploadedFile::fake()->createWithContent('a.csv', "name,manufacturer,gst_rate\nWaist Belt Large,Local Care,5\n");
        $this->actingAs($this->admin())->post(route('universal-products.import'), ['file' => $file])->assertSessionHasNoErrors();
        $this->assertSame(1, UniversalProduct::where('is_active', true)->count());

        // Now the catalogue has it, so the private one can't become a second.
        $this->post("/superadmin/universal-products/{$belt->id}/approve")->assertSessionHas('error');
        $this->assertFalse($belt->fresh()->is_active);
    }
}
