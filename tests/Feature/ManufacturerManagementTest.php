<?php

namespace Tests\Feature;

use App\Models\Manufacturer;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ManufacturerManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true])->save();
    }

    public function test_index_lists_with_product_counts_and_search(): void
    {
        UniversalProduct::create(['name' => 'Crocin', 'slug' => 'crocin', 'manufacturer' => 'GSK']);
        UniversalProduct::create(['name' => 'Calpol', 'slug' => 'calpol', 'manufacturer' => 'GSK']);
        Manufacturer::create(['name' => 'Cipla', 'slug' => 'cipla']);

        $this->actingAs($this->admin)->get(route('superadmin.manufacturers.index'))
            ->assertInertia(fn (Assert $p) => $p->component('SuperAdmin/Manufacturers/Index')
                ->where('manufacturers.data.0.name', 'Cipla')
                ->where('manufacturers.data.0.universal_products_count', 0)
                ->where('manufacturers.data.1.universal_products_count', 2));

        $this->actingAs($this->admin)->get(route('superadmin.manufacturers.index', ['search' => 'gs']))
            ->assertInertia(fn (Assert $p) => $p->has('manufacturers.data', 1));
    }

    public function test_add_refuses_another_spelling_of_an_existing_one(): void
    {
        $this->actingAs($this->admin)->post(route('superadmin.manufacturers.store'), ['name' => '  Dr. Reddys '])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('superadmin.manufacturers.store'), ['name' => 'DR REDDYS'])->assertSessionHasErrors('name');

        $this->assertSame(['Dr. Reddys'], Manufacturer::pluck('name')->all());
    }

    public function test_rename_updates_products_and_refuses_a_clash(): void
    {
        $p = UniversalProduct::create(['name' => 'Asthalin', 'slug' => 'asthalin', 'manufacturer' => 'Cipla']);
        Manufacturer::create(['name' => 'GSK', 'slug' => 'gsk']);
        $cipla = Manufacturer::where('name', 'Cipla')->first();

        $this->actingAs($this->admin)->put(route('superadmin.manufacturers.update', $cipla), ['name' => 'Cipla Ltd'])->assertSessionHasNoErrors();
        $this->assertSame('Cipla Ltd', $p->fresh()->manufacturer);
        $this->assertSame('cipla-ltd', $cipla->fresh()->slug);

        $this->actingAs($this->admin)->put(route('superadmin.manufacturers.update', $cipla), ['name' => 'gsk'])->assertSessionHasErrors('name');
        // Changing only the spelling of its own name is fine.
        $this->actingAs($this->admin)->put(route('superadmin.manufacturers.update', $cipla), ['name' => 'CIPLA LTD'])->assertSessionHasNoErrors();
    }

    public function test_merge_moves_products_and_deletes_the_source(): void
    {
        $a = UniversalProduct::create(['name' => 'Tylenol', 'slug' => 'tylenol', 'manufacturer' => 'J&J']);
        $b = UniversalProduct::create(['name' => 'Band-Aid', 'slug' => 'band-aid', 'manufacturer' => 'Johnson & Johnson']);
        $jj = Manufacturer::where('name', 'J&J')->first();
        $full = Manufacturer::where('name', 'Johnson & Johnson')->first();

        $this->actingAs($this->admin)->post(route('superadmin.manufacturers.merge', $jj), ['target_id' => $jj->id])->assertSessionHasErrors('target_id');

        $this->actingAs($this->admin)->post(route('superadmin.manufacturers.merge', $jj), ['target_id' => $full->id])->assertSessionHasNoErrors();

        $this->assertNull(Manufacturer::find($jj->id));
        $this->assertSame($full->id, $a->fresh()->manufacturer_id);
        $this->assertSame('Johnson & Johnson', $a->fresh()->manufacturer);
        $this->assertSame($full->id, $b->fresh()->manufacturer_id);
    }

    public function test_delete_only_when_unused(): void
    {
        UniversalProduct::create(['name' => 'Crocin', 'slug' => 'crocin', 'manufacturer' => 'GSK']);
        $gsk = Manufacturer::where('name', 'GSK')->first();
        $unused = Manufacturer::create(['name' => 'Old Co', 'slug' => 'old-co']);

        $this->actingAs($this->admin)->delete(route('superadmin.manufacturers.destroy', $gsk))->assertSessionHasErrors('manufacturer');
        $this->assertNotNull($gsk->fresh());

        $this->actingAs($this->admin)->delete(route('superadmin.manufacturers.destroy', $unused))->assertSessionHasNoErrors();
        $this->assertNull($unused->fresh());
    }

    public function test_shop_users_cannot_manage_manufacturers(): void
    {
        $user = User::factory()->create();
        $gsk = Manufacturer::create(['name' => 'GSK', 'slug' => 'gsk']);

        $this->actingAs($user)->get(route('superadmin.manufacturers.index'))->assertForbidden();
        $this->actingAs($user)->post(route('superadmin.manufacturers.store'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($user)->delete(route('superadmin.manufacturers.destroy', $gsk))->assertForbidden();
    }
}
