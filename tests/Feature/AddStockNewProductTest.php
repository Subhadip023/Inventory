<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Manufacturer;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddStockNewProductTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Shop $shop;
    private UniversalProduct $dolo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->shop = Shop::factory()->create(['user_id' => $this->owner->id]);
        $this->shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);
        $this->dolo = UniversalProduct::create(['name' => 'Dolo 650', 'slug' => 'dolo-650', 'manufacturer' => 'Micro Labs', 'gst_rate' => 5]);
    }

    private function addStock(array $data)
    {
        return $this->actingAs($this->owner)->withSession(['current_shop' => $this->shop->id])
            ->post(route('batches.store'), $data + ['batch_no' => 'B1', 'quantity' => 100]);
    }

    public function test_stock_for_a_new_medicine_adds_it_to_the_shop(): void
    {
        $this->addStock(['universal_product_id' => $this->dolo->id, 'mrp' => 30, 'selling_price' => 28])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Dolo 650 added to your products with this stock batch.');

        $product = Product::where('shop_id', $this->shop->id)->sole();
        $this->assertSame($this->dolo->id, $product->universal_product_id);
        $this->assertSame('dolo-650', $product->sku);
        $this->assertEquals(28, $product->price);
        $this->assertSame(100, $product->quantity);
    }

    public function test_more_stock_reuses_the_shops_product(): void
    {
        $this->addStock(['universal_product_id' => $this->dolo->id, 'mrp' => 30]);
        $this->addStock(['universal_product_id' => $this->dolo->id, 'batch_no' => 'B2', 'quantity' => 50])
            ->assertSessionHas('success', 'Stock batch added successfully.');

        $this->assertSame(1, Product::count());
        $this->assertSame(150, Product::first()->quantity);
        $this->assertEquals(30, Product::first()->price);
    }

    public function test_a_removed_product_is_brought_back(): void
    {
        $old = Product::factory()->create(['shop_id' => $this->shop->id, 'universal_product_id' => $this->dolo->id, 'sku' => 'my-dolo']);
        $old->delete();

        $this->addStock(['universal_product_id' => $this->dolo->id])->assertSessionHasNoErrors();

        $this->assertSame(1, Product::withTrashed()->count());
        $this->assertFalse($old->fresh()->trashed());
        $this->assertSame(1, Batch::where('product_id', $old->id)->count());
    }

    public function test_sku_stays_unique_in_the_shop(): void
    {
        Product::factory()->create(['shop_id' => $this->shop->id, 'sku' => 'dolo-650']);

        $this->addStock(['universal_product_id' => $this->dolo->id])->assertSessionHasNoErrors();

        $this->assertSame('dolo-650-2', Product::where('universal_product_id', $this->dolo->id)->value('sku'));
    }

    public function test_disabled_manufacturer_blocks_new_products_but_not_restocking(): void
    {
        $this->addStock(['universal_product_id' => $this->dolo->id]);
        Manufacturer::where('name', 'Micro Labs')->update(['is_active' => false]);

        // Already carried: restocking leftover supply still works.
        $this->addStock(['universal_product_id' => $this->dolo->id, 'batch_no' => 'B2'])->assertSessionHasNoErrors();

        $other = Shop::factory()->create(['user_id' => $this->owner->id]);
        $other->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);
        $this->actingAs($this->owner)->withSession(['current_shop' => $other->id])
            ->post(route('batches.store'), ['universal_product_id' => $this->dolo->id, 'batch_no' => 'B1', 'quantity' => 5])
            ->assertSessionHasErrors('universal_product_id');
        $this->assertSame(0, Product::where('shop_id', $other->id)->count());
    }

    public function test_medicine_is_required_and_old_page_is_gone(): void
    {
        $this->addStock([])->assertSessionHasErrors('universal_product_id');
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('products.create'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('products.store'));
    }

    public function test_another_shops_product_id_is_refused(): void
    {
        $other = Shop::factory()->create();
        $theirs = Product::factory()->create(['shop_id' => $other->id]);

        $this->addStock(['product_id' => $theirs->id])->assertNotFound();
        $this->assertSame(0, Batch::count());
    }
}
