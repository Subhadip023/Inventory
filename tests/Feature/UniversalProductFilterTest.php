<?php

namespace Tests\Feature;

use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UniversalProductFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_filters_by_manufacturer_and_lists_manufacturers(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();

        UniversalProduct::create(['name' => 'Dolo 650', 'slug' => 'dolo-650', 'manufacturer' => 'Micro Labs', 'verified' => true]);
        UniversalProduct::create(['name' => 'Crocin', 'slug' => 'crocin', 'manufacturer' => 'GSK', 'verified' => false]);
        UniversalProduct::create(['name' => 'Calpol', 'slug' => 'calpol', 'manufacturer' => 'GSK', 'verified' => true]);

        $gsk = \App\Models\Manufacturer::where('name', 'GSK')->value('id');

        $this->actingAs($admin)
            ->get(route('universal-products.index', ['manufacturer_id' => $gsk]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedManufacturer.name', 'GSK')
                ->missing('manufacturers')
                ->has('universalProducts.data', 2)
                ->where('universalProducts.data.0.manufacturer', 'GSK'));

        // Combines with the verification filter.
        $this->actingAs($admin)
            ->get(route('universal-products.index', ['manufacturer_id' => $gsk, 'verified' => '1']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('universalProducts.data', 1)
                ->where('universalProducts.data.0.name', 'Calpol'));
    }

    public function test_index_respects_verified_and_per_page(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();

        foreach (range(1, 12) as $i) {
            UniversalProduct::create(['name' => "Med {$i}", 'slug' => "med-{$i}", 'verified' => $i <= 4]);
        }

        $get = fn (array $q) => $this->actingAs($admin)->get(route('universal-products.index', $q));

        $get(['verified' => '1'])->assertInertia(fn (Assert $p) => $p->where('universalProducts.total', 4));
        $get(['verified' => '0'])->assertInertia(fn (Assert $p) => $p->where('universalProducts.total', 8));
        $get(['verified' => 'all'])->assertInertia(fn (Assert $p) => $p->where('universalProducts.total', 12));

        $get([])->assertInertia(fn (Assert $p) => $p->where('universalProducts.per_page', 10)->has('universalProducts.data', 10));
        $get(['per_page' => 5])->assertInertia(fn (Assert $p) => $p->has('universalProducts.data', 5)->where('universalProducts.last_page', 3));
        $get(['per_page' => 'all'])->assertInertia(fn (Assert $p) => $p->has('universalProducts.data', 12));
        $get(['per_page' => 'junk'])->assertInertia(fn (Assert $p) => $p->where('universalProducts.per_page', 10));
    }

    public function test_search_combines_with_filters_and_paginates(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();

        UniversalProduct::create(['name' => 'Paracip 500', 'slug' => 'p1', 'manufacturer' => 'Cipla', 'verified' => true]);
        UniversalProduct::create(['name' => 'Paracip 650', 'slug' => 'p2', 'manufacturer' => 'Cipla', 'verified' => false]);
        UniversalProduct::create(['name' => 'Paracetamol', 'slug' => 'p3', 'manufacturer' => 'GSK', 'verified' => true]);
        UniversalProduct::create(['name' => 'Crocin', 'slug' => 'p4', 'manufacturer' => 'GSK', 'verified' => true]);
        $cipla = \App\Models\Manufacturer::where('name', 'Cipla')->value('id');

        $get = fn (array $q) => $this->actingAs($admin)->get(route('universal-products.index', $q));

        $get(['search' => 'para'])->assertInertia(fn (Assert $p) => $p->where('universalProducts.total', 3));
        $get(['search' => 'para', 'manufacturer_id' => $cipla])->assertInertia(fn (Assert $p) => $p->where('universalProducts.total', 2));
        $get(['search' => 'para', 'manufacturer_id' => $cipla, 'verified' => '1'])
            ->assertInertia(fn (Assert $p) => $p->where('universalProducts.total', 1)->where('universalProducts.data.0.name', 'Paracip 500'));
        $get(['search' => 'para', 'per_page' => 2])->assertInertia(fn (Assert $p) => $p->has('universalProducts.data', 2)->where('universalProducts.last_page', 2));
    }
}
