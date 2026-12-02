<?php

namespace Tests\Feature;

use App\Models\HsnGstRate;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HsnGstRateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true])->save();
    }

    public function test_longest_prefix_and_latest_effective_date_win(): void
    {
        // The migration seeds "30" -> 5% from 2025-09-22.
        HsnGstRate::create(['hsn_prefix' => '30', 'gst_rate' => 12, 'effective_from' => '2017-07-01']);
        HsnGstRate::create(['hsn_prefix' => '300490', 'gst_rate' => 0, 'effective_from' => '2025-09-22']);

        $this->assertSame(0.0, HsnGstRate::suggest('3004 90 99'));               // spaces ignored; 300490 rule is more specific
        $this->assertSame(0.0, HsnGstRate::suggest('30049099'));
        $this->assertSame(5.0, HsnGstRate::suggest('30021000'));
        $this->assertSame(12.0, HsnGstRate::suggest('30021000', '2025-01-01'));   // before the change
        $this->assertNull(HsnGstRate::suggest('21069099'));                       // no rule
        $this->assertNull(HsnGstRate::suggest(''));
    }

    public function test_preview_and_apply_update_only_mismatching_products_under_the_rule(): void
    {
        $rule = HsnGstRate::where('hsn_prefix', '30')->firstOrFail();
        $wrong = UniversalProduct::factory()->create(['hsn_code' => '30049099', 'gst_rate' => 12]);
        $missing = UniversalProduct::factory()->create(['hsn_code' => '3004 90 11', 'gst_rate' => null]);
        $right = UniversalProduct::factory()->create(['hsn_code' => '30049099', 'gst_rate' => 5]);
        $other = UniversalProduct::factory()->create(['hsn_code' => '33049990', 'gst_rate' => 18]);
        // A more specific rule owns this product, so the "30" rule must not touch it.
        HsnGstRate::create(['hsn_prefix' => '30022010', 'gst_rate' => 0, 'effective_from' => '2025-09-22']);
        $vaccine = UniversalProduct::factory()->create(['hsn_code' => '30022010', 'gst_rate' => 0]);

        $this->actingAs($this->admin)->getJson(route('superadmin.gst-rates.preview', $rule))
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('items.0.to', 5);

        $this->actingAs($this->admin)->post(route('superadmin.gst-rates.apply', $rule))->assertSessionHas('success');

        $this->assertEquals(5, $wrong->fresh()->gst_rate);
        $this->assertEquals(5, $missing->fresh()->gst_rate);
        $this->assertEquals(5, $right->fresh()->gst_rate);
        $this->assertEquals(18, $other->fresh()->gst_rate);
        $this->assertEquals(0, $vaccine->fresh()->gst_rate);
    }

    public function test_upcoming_rule_cannot_be_applied_yet(): void
    {
        $rule = HsnGstRate::create(['hsn_prefix' => '3004', 'gst_rate' => 0, 'effective_from' => now()->addMonth()->toDateString()]);
        $p = UniversalProduct::factory()->create(['hsn_code' => '30049099', 'gst_rate' => 5]);

        $this->actingAs($this->admin)->post(route('superadmin.gst-rates.apply', $rule))->assertSessionHas('error');
        $this->assertEquals(5, $p->fresh()->gst_rate);
        $this->assertSame(5.0, HsnGstRate::suggest('30049099')); // today the 5% rule still applies
    }

    public function test_rules_must_use_a_current_slab_and_unique_start_date(): void
    {
        $this->actingAs($this->admin)->post(route('superadmin.gst-rates.store'), [
            'hsn_prefix' => '2106', 'gst_rate' => 12, 'effective_from' => '2025-09-22',
        ])->assertSessionHasErrors('gst_rate'); // 12% slab no longer exists

        $this->actingAs($this->admin)->post(route('superadmin.gst-rates.store'), [
            'hsn_prefix' => '30', 'gst_rate' => 5, 'effective_from' => '2025-09-22',
        ])->assertSessionHasErrors('hsn_prefix'); // duplicate of the seeded rule

        $this->actingAs($this->admin)->post(route('superadmin.gst-rates.store'), [
            'hsn_prefix' => '3401 11', 'gst_rate' => '5.00', 'effective_from' => '2025-09-22',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('hsn_gst_rates', ['hsn_prefix' => '340111']);
    }

    public function test_catalogue_product_needs_a_valid_gst_slab(): void
    {
        $base = ['name' => 'Test Tab', 'hsn_code' => '30049099', 'drug_schedule' => 'H', 'verified' => true];

        $this->actingAs($this->admin)->post(route('universal-products.store'), $base)
            ->assertSessionHasErrors('gst_rate');
        $this->actingAs($this->admin)->post(route('universal-products.store'), $base + ['gst_rate' => 12])
            ->assertSessionHasErrors('gst_rate');
        $this->actingAs($this->admin)->post(route('universal-products.store'), $base + ['gst_rate' => '5.00'])
            ->assertSessionHasNoErrors();
    }

    public function test_only_super_admin_can_manage_rules(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('superadmin.gst-rates.index'))->assertForbidden();
        $this->actingAs($user)->getJson(route('superadmin.gst-rates.suggest', ['hsn' => '3004']))->assertForbidden();
    }
}
