<?php

namespace Tests\Feature;

use App\Models\Manufacturer;
use App\Models\MedicineCategory;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ManufacturerDisableTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Manufacturer $gsk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true])->save();

        UniversalProduct::create(['name' => 'Paracip', 'slug' => 'paracip', 'manufacturer' => 'Cipla']);
        UniversalProduct::create(['name' => 'Paracetamol GSK', 'slug' => 'para-gsk', 'manufacturer' => 'GSK']);
        UniversalProduct::create(['name' => 'Paracetamol plain', 'slug' => 'para-plain']);
        $this->gsk = Manufacturer::where('name', 'GSK')->first();
    }

    private function shopOwner(): array
    {
        $owner = User::factory()->create();
        $shop = Shop::factory()->create(['user_id' => $owner->id]);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return [$owner, $shop];
    }

    public function test_toggle_flips_status_and_list_filters_by_it(): void
    {
        $this->actingAs($this->admin)->patch(route('superadmin.manufacturers.toggle', $this->gsk))->assertSessionHasNoErrors();
        $this->assertFalse($this->gsk->fresh()->is_active);

        $this->actingAs($this->admin)->get(route('superadmin.manufacturers.index', ['status' => 'disabled']))
            ->assertInertia(fn (Assert $p) => $p->has('manufacturers.data', 1)->where('manufacturers.data.0.name', 'GSK'));
        $this->actingAs($this->admin)->get(route('superadmin.manufacturers.index', ['status' => 'active']))
            ->assertInertia(fn (Assert $p) => $p->has('manufacturers.data', 1)->where('manufacturers.data.0.name', 'Cipla'));

        $this->actingAs($this->admin)->patch(route('superadmin.manufacturers.toggle', $this->gsk));
        $this->assertTrue($this->gsk->fresh()->is_active);

        $user = User::factory()->create();
        $this->actingAs($user)->patch(route('superadmin.manufacturers.toggle', $this->gsk))->assertForbidden();
    }

    public function test_shops_dont_see_or_add_products_of_a_disabled_manufacturer(): void
    {
        $this->gsk->update(['is_active' => false]);
        [$owner, $shop] = $this->shopOwner();

        $names = $this->actingAs($owner)->postJson(route('products.search'), ['search' => 'para'])
            ->assertOk()->json('data.*.name');
        sort($names);
        $this->assertSame(['Paracetamol plain', 'Paracip'], $names);

        $gskProduct = UniversalProduct::where('slug', 'para-gsk')->first();
        $this->actingAs($owner)->withSession(['current_shop' => $shop->id])
            ->post(route('batches.store'), [
                'universal_product_id' => $gskProduct->id, 'batch_no' => 'B1', 'quantity' => 10,
            ])
            ->assertSessionHasErrors('universal_product_id');
        $this->assertSame(0, Product::count());
    }

    public function test_existing_shop_stock_of_a_disabled_manufacturer_is_kept(): void
    {
        [, $shop] = $this->shopOwner();
        $gskProduct = UniversalProduct::where('slug', 'para-gsk')->first();
        $product = Product::factory()->create(['shop_id' => $shop->id, 'universal_product_id' => $gskProduct->id]);

        $this->gsk->update(['is_active' => false]);

        $this->assertNotNull($product->fresh());
        $this->assertSame($this->gsk->id, $gskProduct->fresh()->manufacturer_id);
    }

    public function test_product_form_refuses_a_disabled_manufacturer_but_allows_editing_its_products(): void
    {
        $this->gsk->update(['is_active' => false]);

        $this->actingAs($this->admin)
            ->post(route('universal-products.store'), ['name' => 'Crocin', 'manufacturer' => 'gsk', 'gst_rate' => 5])
            ->assertSessionHasErrors('manufacturer');

        $cipla = UniversalProduct::where('slug', 'paracip')->first();
        $this->actingAs($this->admin)
            ->put(route('universal-products.update', $cipla), ['id' => $cipla->id, 'name' => 'Paracip', 'manufacturer' => 'GSK', 'gst_rate' => 5])
            ->assertSessionHasErrors('manufacturer');

        // Its own products can still be edited (e.g. fixing GST).
        $gskProduct = UniversalProduct::where('slug', 'para-gsk')->first();
        $this->actingAs($this->admin)
            ->put(route('universal-products.update', $gskProduct), ['id' => $gskProduct->id, 'name' => 'Paracetamol GSK', 'manufacturer' => 'GSK', 'gst_rate' => 18])
            ->assertSessionHasNoErrors();
    }

    public function test_import_skips_rows_of_a_disabled_manufacturer(): void
    {
        $this->gsk->update(['is_active' => false]);
        MedicineCategory::create(['name' => 'Tablet']);

        $csv = UploadedFile::fake()->createWithContent('p.csv', implode("\n", [
            'name,manufacturer,category,hsn_code,gst_rate',
            'Crocin,gsk,Tablet,30049099,5',
            'Asthalin,Cipla,Tablet,30049099,5',
        ]));

        $res = $this->actingAs($this->admin)->post(route('universal-products.import.preview'), ['file' => $csv])->json();
        $this->assertSame(1, $res['summary']['skipped']);
        $this->assertSame(1, $res['summary']['new']);

        $this->actingAs($this->admin)->post(route('universal-products.import'), ['file' => $csv]);
        $this->assertNull(UniversalProduct::where('name', 'Crocin')->first());
        $this->assertNotNull(UniversalProduct::where('name', 'Asthalin')->first());
    }

    public function test_picker_search_can_limit_to_active(): void
    {
        $this->gsk->update(['is_active' => false]);

        $this->actingAs($this->admin)->getJson(route('superadmin.manufacturers.search'))->assertJsonCount(2, 'data');
        $this->actingAs($this->admin)->getJson(route('superadmin.manufacturers.search', ['active_only' => 1]))
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Cipla');
    }
}
