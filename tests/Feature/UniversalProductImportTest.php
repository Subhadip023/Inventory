<?php

namespace Tests\Feature;

use App\Models\MedicineCategory;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class UniversalProductImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true])->save();
        MedicineCategory::create(['name' => 'Tablet']);
        MedicineCategory::create(['name' => 'Syrup']);
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('products.csv', $content);
    }

    private function sample(): UploadedFile
    {
        // Excel-style: BOM, different header spellings, extra unknown column.
        return $this->csv("\xEF\xBB\xBF".implode("\n", [
            'Product Name,Composition,MFR,Form,HSN Code,GST %,Schedule,Rack',
            'Dolo 650,Paracetamol 650mg,Micro Labs,Tablets,3004 90 99,,OTC,A1',  // GST from HSN rule
            'DOLO-650,Paracetamol,micro labs,Tablet,30049099,5,,A2',              // same as row 2
            'Crocin,Paracetamol 500mg,GSK,Tablet,30049099,12,H,A3',               // 12% slab gone
            'Benadryl,,J&J,Syrup,30049011,18,Schedule H,B1',                       // valid but differs from rule
            ',no name,X,Tablet,30049099,5,,',                                      // missing name
            'Calpol,Paracetamol,GSK,Capsule,30049099,5,,',                         // unknown category
            'Existing Med,,Cipla,,30049099,5,,',                                   // already in catalogue
            'Plain Cotton,,Local,,,,,',                                            // no HSN, no GST
        ]));
    }

    public function test_preview_checks_every_row_without_saving(): void
    {
        UniversalProduct::create(['name' => 'Existing  Med', 'slug' => 'existing-med', 'manufacturer' => 'CIPLA', 'gst_rate' => 5]);

        $res = $this->actingAs($this->admin)
            ->post(route('universal-products.import.preview'), ['file' => $this->sample()])
            ->assertOk()
            ->json();

        $byLine = collect($res['rows'])->keyBy('line');
        $this->assertSame(['total' => 8, 'new' => 2, 'duplicate' => 2, 'skipped' => 0, 'error' => 4], $res['summary']);

        $this->assertSame('new', $byLine[2]['status']);
        $this->assertSame(5.0, (float) $byLine[2]['data']['gst_rate']);
        $this->assertSame('30049099', $byLine[2]['data']['hsn_code']);
        $this->assertSame('Tablet', $byLine[2]['data']['category']);
        $this->assertSame('OTC', $byLine[2]['data']['drug_schedule']);

        $this->assertSame('duplicate', $byLine[3]['status']);
        $this->assertSame('error', $byLine[4]['status']);
        $this->assertSame('new', $byLine[5]['status']);
        $this->assertSame('H', $byLine[5]['data']['drug_schedule']);
        $this->assertStringContainsString('differs', implode(' ', $byLine[5]['warnings']));
        $this->assertSame('error', $byLine[6]['status']);
        $this->assertStringContainsString('Unknown category', implode(' ', $byLine[7]['errors']));
        $this->assertSame('duplicate', $byLine[8]['status']);
        $this->assertSame('error', $byLine[9]['status']);

        $this->assertSame(1, UniversalProduct::count()); // nothing saved
    }

    public function test_import_saves_only_new_rows_with_unique_slugs(): void
    {
        UniversalProduct::create(['name' => 'Dolo 650', 'slug' => 'dolo-650-micro-labs', 'manufacturer' => 'Other Co', 'gst_rate' => 5]);

        $this->actingAs($this->admin)
            ->post(route('universal-products.import'), ['file' => $this->sample(), 'verified' => true])
            ->assertSessionHas('success');

        // 1 already there + 3 new (Dolo, Benadryl, Existing Med: not in the catalogue in this test).
        $this->assertSame(4, UniversalProduct::count());
        $dolo = UniversalProduct::where('manufacturer', 'Micro Labs')->firstOrFail();
        $this->assertSame('dolo-650-micro-labs-2', $dolo->slug); // slug taken: suffixed, no crash
        $this->assertTrue($dolo->verified);
        $this->assertEquals(5, $dolo->gst_rate);
        $this->assertDatabaseHas('universal_products', ['name' => 'Benadryl', 'gst_rate' => 18, 'drug_schedule' => 'H']);

        // Importing the same file again adds nothing.
        $this->actingAs($this->admin)->post(route('universal-products.import'), ['file' => $this->sample()]);
        $this->assertSame(4, UniversalProduct::count());
    }

    public function test_adding_same_name_from_another_manufacturer_by_hand_does_not_crash(): void
    {
        $base = ['name' => 'Paracetamol 500', 'hsn_code' => '30049099', 'gst_rate' => 5, 'drug_schedule' => 'OTC', 'verified' => true];

        $this->actingAs($this->admin)->post(route('universal-products.store'), $base + ['manufacturer' => 'Cipla'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('universal-products.store'), $base + ['manufacturer' => 'Cipla'])->assertSessionHasNoErrors();

        $this->assertSame(['paracetamol-500-cipla', 'paracetamol-500-cipla-2'], UniversalProduct::orderBy('id')->pluck('slug')->all());
    }

    public function test_large_file_imports_in_batches_and_preview_sends_a_sample(): void
    {
        $lines = ['name,manufacturer,category,hsn_code,gst_rate'];
        for ($i = 1; $i <= 3000; $i++) {
            $lines[] = "Med {$i},Maker ".($i % 7).",Tablet,30049099,5";
        }
        $lines[] = 'Med 1,Maker 1,Tablet,30049099,5';   // duplicate of row 2
        $lines[] = 'Bad Med,,Tablet,30049099,12';       // error
        $file = fn () => $this->csv(implode("\n", $lines));

        $res = $this->actingAs($this->admin)->post(route('universal-products.import.preview'), ['file' => $file()])->json();
        $this->assertSame(['total' => 3002, 'new' => 3000, 'duplicate' => 1, 'skipped' => 0, 'error' => 1], $res['summary']);
        $this->assertTrue($res['truncated']);
        $this->assertLessThanOrEqual(1 + 200 + 1, count($res['rows']));      // sample only
        $this->assertSame('error', collect($res['rows'])->firstWhere('line', 3003)['status']); // errors always shown

        $this->actingAs($this->admin)->post(route('universal-products.import'), ['file' => $file()])->assertSessionHas('success');
        $this->assertSame(3000, UniversalProduct::count());
        $this->assertSame(3000, UniversalProduct::distinct()->count('slug'));
        $this->assertNotNull(UniversalProduct::where('name', 'Med 2999')->value('created_at'));
    }

    public function test_row_limit_is_enforced_and_nothing_is_saved(): void
    {
        config(['imports.universal_products.max_rows' => 5]);
        $lines = ['name,gst_rate'];
        for ($i = 1; $i <= 6; $i++) {
            $lines[] = "Med {$i},5";
        }

        $this->actingAs($this->admin)
            ->post(route('universal-products.import'), ['file' => $this->csv(implode("\n", $lines))])
            ->assertSessionHasErrors('file');
        $this->assertSame(0, UniversalProduct::count());
    }

    public function test_page_reports_upload_limits(): void
    {
        $this->actingAs($this->admin)->get(route('universal-products.index'))
            ->assertInertia(fn ($page) => $page
                ->where('importLimits.app_mb', 50)
                ->has('importLimits.effective_mb')
                ->has('importLimits.server_mb'));
    }

    /** Header and rows as in the junioralive Indian-Medicine-Dataset (2022 snapshot). */
    private function datasetCsv(): UploadedFile
    {
        return $this->csv(implode("\n", [
            'product_id,brand_name,composition,dosage_form,pack_label,pack_type,pack_qty,case_qty,manufacturer,system,hsn_code,gst_percent,schedule,mrp_2022_reference,mrp_current,ptr,pts,nppa_ceiling_price,nrces_code,status,source',
            'SHP000001,A 1 5mg Tablet,Amlodipine (5mg),Tablet,strip of 10 tablets,strip,10,,Patson Laboratories Pvt Ltd,allopathy,,,,12.33,,,,,,Active,junioralive/Indian-Medicine-Dataset (2022 snapshot)',
            'SHP000002,A 250 Suspension,Paracetamol (250mg),Suspension,bottle of 60 ml Suspension,bottle,60,,Adventure Life Sciences Pvt Ltd,allopathy,,,,28.5,,,,,,Active,junioralive/Indian-Medicine-Dataset (2022 snapshot)',
            'SHP000003,Zyx Infusion,Something (1g),Infusion,bag of 100 ml,bag,1,,Zyx Pharma,allopathy,,,Schedule H,99,,,,,,Discontinued,x',
            'SHP000004,Old Brand Tablet,Thing (1mg),Tablet,strip,strip,10,,Old Co,allopathy,30049099,12,,10,,,,,,Active,x',
        ]));
    }

    public function test_public_dataset_header_is_recognised_and_options_apply(): void
    {
        // Without options: names are found, but no HSN/GST means errors.
        $plain = $this->actingAs($this->admin)
            ->post(route('universal-products.import.preview'), ['file' => $this->datasetCsv(), 'skip_discontinued' => false])
            ->assertOk()->json();
        $this->assertSame(4, $plain['summary']['total']);
        $this->assertSame(4, $plain['summary']['error']);
        $this->assertStringContainsString('set a default HSN', implode(' ', $plain['rows'][0]['errors']));

        // With default HSN + add categories + skip discontinued.
        $opts = ['default_hsn' => '3004 90 99', 'create_categories' => true, 'skip_discontinued' => true];
        $res = $this->actingAs($this->admin)
            ->post(route('universal-products.import.preview'), ['file' => $this->datasetCsv()] + $opts)
            ->assertOk()->json();
        $this->assertSame(['total' => 4, 'new' => 2, 'duplicate' => 0, 'skipped' => 1, 'error' => 1], $res['summary']);
        $rows = collect($res['rows'])->keyBy('line');
        $this->assertSame('A 1 5mg Tablet', $rows[2]['data']['name']);
        $this->assertSame('Amlodipine (5mg)', $rows[2]['data']['salt_composition']);
        $this->assertSame('Patson Laboratories Pvt Ltd', $rows[2]['data']['manufacturer']);
        $this->assertSame('30049099', $rows[2]['data']['hsn_code']);
        $this->assertSame(5.0, (float) $rows[2]['data']['gst_rate']);
        $this->assertSame(['Syrup', 'Tablet'], MedicineCategory::orderBy('name')->pluck('name')->all()); // "Suspension" isn't a category yet...
        $this->assertSame(['Suspension'], $res['new_categories']);  // ...so it will be created
        $this->assertSame('skipped', $rows[4]['status']);            // discontinued
        $this->assertSame('error', $rows[5]['status']);              // 12% in file

        $this->actingAs($this->admin)->post(route('universal-products.import'), ['file' => $this->datasetCsv()] + $opts)
            ->assertSessionHas('success', fn ($m) => str_contains($m, '2 products added') && str_contains($m, '1 new categories'));
        $this->assertSame(2, UniversalProduct::count());
        $this->assertSame('Suspension', UniversalProduct::where('name', 'A 250 Suspension')->first()->medicineCategory->name);
        $this->assertSame(0, \App\Models\MedicineCategory::where('name', 'Infusion')->count()); // only from a skipped row
    }

    public function test_semicolon_tab_utf16_and_title_line_files_are_read(): void
    {
        $rows = ["Name;Manufacturer;GST", "Dolo 650;Micro Labs;5"];
        $res = $this->actingAs($this->admin)->post(route('universal-products.import.preview'), ['file' => $this->csv(implode("\n", $rows))])->json();
        $this->assertSame(1, $res['summary']['new']);

        $tab = "Medicine List December 2026\n\nItem Name\tMFR\tGST %\nCrocin\tGSK\t5\n";
        $res = $this->actingAs($this->admin)->post(route('universal-products.import.preview'), ['file' => $this->csv($tab)])->json();
        $this->assertSame(1, $res['summary']['new']);
        $this->assertSame(4, $res['rows'][0]['line']);

        $utf16 = "\xFF\xFE".mb_convert_encoding("Product Name\tGST\r\nBenadryl\t5\r\n", 'UTF-16LE', 'UTF-8');
        $res = $this->actingAs($this->admin)->post(route('universal-products.import.preview'), ['file' => $this->csv($utf16)])->json();
        $this->assertSame('Benadryl', $res['rows'][0]['data']['name']);
    }

    public function test_bad_default_hsn_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('universal-products.import.preview'), ['file' => $this->datasetCsv(), 'default_hsn' => '12'])
            ->assertStatus(422)->assertJsonValidationErrors('default_hsn');
    }

    public function test_bad_files_are_rejected_clearly(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('universal-products.import.preview'), ['file' => $this->csv("Medicine Brand,Price\nDolo,30")])
            ->assertStatus(422)->assertJsonPath('errors.file.0', fn ($m) => str_contains($m, 'No product name column') && str_contains($m, 'Medicine Brand, Price'));

        $this->actingAs($this->admin)
            ->postJson(route('universal-products.import.preview'), ['file' => $this->csv("name,gst_rate\n")])
            ->assertStatus(422);

        $this->actingAs($this->admin)
            ->postJson(route('universal-products.import.preview'), ['file' => UploadedFile::fake()->create('list.pdf', 10, 'application/pdf')])
            ->assertStatus(422);
    }

    public function test_template_downloads_and_only_super_admin_can_import(): void
    {
        $this->actingAs($this->admin)->get(route('universal-products.import.template'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $user = User::factory()->create();
        $this->actingAs($user)->post(route('universal-products.import'), ['file' => $this->sample()])->assertForbidden();
        $this->assertSame(0, UniversalProduct::count());
    }
}
