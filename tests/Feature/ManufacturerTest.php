<?php

namespace Tests\Feature;

use App\Models\Manufacturer;
use App\Models\MedicineCategory;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ManufacturerTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_a_name_links_one_manufacturer_per_spelling(): void
    {
        $a = UniversalProduct::create(['name' => 'Dolo', 'slug' => 'dolo', 'manufacturer' => 'Dr. Reddys']);
        $b = UniversalProduct::create(['name' => 'Omez', 'slug' => 'omez', 'manufacturer' => '  DR   REDDYS ']);
        $c = UniversalProduct::create(['name' => 'Plain', 'slug' => 'plain', 'manufacturer' => '   ']);

        $this->assertSame(1, Manufacturer::count());
        $this->assertSame($a->manufacturer_id, $b->manufacturer_id);
        // The copy follows the first spelling, so the list shows one name.
        $this->assertSame('Dr. Reddys', $b->fresh()->manufacturer);
        $this->assertNull($c->manufacturer_id);
        $this->assertNull($c->manufacturer);
    }

    public function test_setting_the_id_or_renaming_updates_the_name_copy(): void
    {
        $cipla = Manufacturer::create(['name' => 'Cipla', 'slug' => 'cipla']);
        $p = UniversalProduct::create(['name' => 'Asthalin', 'slug' => 'asthalin', 'manufacturer_id' => $cipla->id]);
        $this->assertSame('Cipla', $p->manufacturer);

        $cipla->update(['name' => 'Cipla Ltd']);
        $this->assertSame('Cipla Ltd', $p->fresh()->manufacturer);

        $p->update(['manufacturer' => '']);
        $this->assertNull($p->fresh()->manufacturer_id);
    }

    public function test_product_form_creates_or_reuses_manufacturer(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();
        $gsk = Manufacturer::create(['name' => 'GSK', 'slug' => 'gsk']);

        $this->actingAs($admin)->post(route('universal-products.store'), ['name' => 'Crocin', 'manufacturer' => 'gsk', 'gst_rate' => 5])->assertRedirect();
        $this->actingAs($admin)->post(route('universal-products.store'), ['name' => 'Zifi', 'manufacturer' => 'FDC Ltd', 'gst_rate' => 5])->assertRedirect();

        $this->assertSame($gsk->id, UniversalProduct::where('name', 'Crocin')->value('manufacturer_id'));
        $this->assertSame(2, Manufacturer::count());
        $this->assertSame('FDC Ltd', UniversalProduct::where('name', 'Zifi')->first()->manufacturerRef->name);
    }

    public function test_import_links_existing_and_new_manufacturers(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();
        MedicineCategory::create(['name' => 'Tablet']);
        $micro = Manufacturer::create(['name' => 'Micro Labs', 'slug' => 'micro-labs']);

        $csv = UploadedFile::fake()->createWithContent('p.csv', implode("\n", [
            'name,manufacturer,category,hsn_code,gst_rate',
            'Dolo 650,MICRO LABS,Tablet,30049099,5',
            'Crocin,GSK,Tablet,30049099,5',
            'Calpol,gsk,Tablet,30049099,5',
        ]));

        $this->actingAs($admin)->post(route('universal-products.import'), ['file' => $csv])->assertSessionHasNoErrors();

        $this->assertSame(2, Manufacturer::count());
        $this->assertSame($micro->id, UniversalProduct::where('name', 'Dolo 650')->value('manufacturer_id'));
        $this->assertSame('Micro Labs', UniversalProduct::where('name', 'Dolo 650')->value('manufacturer'));
        $gsk = Manufacturer::where('slug', 'gsk')->value('id');
        $this->assertEquals([$gsk, $gsk], UniversalProduct::whereIn('name', ['Crocin', 'Calpol'])->pluck('manufacturer_id')->all());
        $this->assertSame(0, UniversalProduct::whereNull('manufacturer_id')->count());
    }

    public function test_search_returns_at_most_50_matches_starting_ones_first(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();

        $now = now();
        Manufacturer::insert(collect(range(1, 3000))->map(fn ($i) => ['name' => "Pharma {$i}", 'slug' => "pharma-{$i}", 'created_at' => $now, 'updated_at' => $now])->all());
        Manufacturer::create(['name' => 'Medicip', 'slug' => 'medicip']);
        Manufacturer::create(['name' => 'Cipla Ltd', 'slug' => 'cipla-ltd']);

        $this->actingAs($admin)->getJson(route('superadmin.manufacturers.search'))->assertOk()->assertJsonCount(50, 'data');

        $this->actingAs($admin)->getJson(route('superadmin.manufacturers.search', ['q' => 'cip']))
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Cipla Ltd')
            ->assertJsonPath('data.1.name', 'Medicip')
            ->assertJsonCount(2, 'data');

        $shopUser = User::factory()->create();
        $this->actingAs($shopUser)->getJson(route('superadmin.manufacturers.search'))->assertForbidden();
    }
}
