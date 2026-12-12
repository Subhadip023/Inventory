<?php

namespace Tests\Feature;

use App\Models\UniversalProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicineGstRateTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_moves_only_chapter_30_items_at_12_percent_to_5(): void
    {
        $tablet = UniversalProduct::factory()->create(['hsn_code' => '30049099', 'gst_rate' => 12]);
        $vaccine = UniversalProduct::factory()->create(['hsn_code' => '30022010', 'gst_rate' => 5]);
        $nilRated = UniversalProduct::factory()->create(['hsn_code' => '30049011', 'gst_rate' => 0]);
        $supplement = UniversalProduct::factory()->create(['hsn_code' => '21069099', 'gst_rate' => 18]);
        $cosmetic12 = UniversalProduct::factory()->create(['hsn_code' => '33049990', 'gst_rate' => 12]);
        $noHsn = UniversalProduct::factory()->create(['hsn_code' => null, 'gst_rate' => 12]);

        (require database_path('migrations/2026_12_02_000000_update_medicine_gst_to_5_percent.php'))->up();

        $this->assertEquals(5, $tablet->fresh()->gst_rate);
        $this->assertEquals(5, $vaccine->fresh()->gst_rate);
        $this->assertEquals(0, $nilRated->fresh()->gst_rate);     // hand-set Nil is kept
        $this->assertEquals(18, $supplement->fresh()->gst_rate);  // not a medicine: untouched
        $this->assertEquals(12, $cosmetic12->fresh()->gst_rate);  // outside Chapter 30: untouched
        $this->assertEquals(12, $noHsn->fresh()->gst_rate);       // unknown HSN: left for review
    }

    public function test_seeded_medicines_are_not_at_12_percent(): void
    {
        // The seeder uses MySQL-only statements, so check its data rather than running it.
        $source = file_get_contents(database_path('seeders/UniversalProductSeeder.php'));
        preg_match_all("/'hsn_code' => '(\\d+)',\\s*'gst_rate' => ([\\d.]+)/", $source, $m, PREG_SET_ORDER);

        $this->assertNotEmpty($m);
        foreach ($m as [, $hsn, $rate]) {
            if (str_starts_with($hsn, '30')) {
                $this->assertContains((float) $rate, [0.0, 5.0], "Seeded medicine with HSN $hsn is at $rate%");
            }
        }
    }
}
