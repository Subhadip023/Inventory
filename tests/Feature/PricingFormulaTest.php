<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PricingFormula;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\UniversalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Owners of wholesale shops write formulas that price batches without a rate. */
class PricingFormulaTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/store/pricing-formulas';

    private User $owner;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->shop = $this->makeShop();
    }

    private function makeShop(int $type = Shop::TYPE_WHOLESALE): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $this->owner->id, 'type' => $type]);
        $shop->users()->attach($this->owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    private function in(?Shop $shop = null, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->owner)->withSession(['current_shop' => ($shop ?? $this->shop)->id]);
    }

    private function formula(string $expression = 'COST * 1.5', ?Shop $shop = null, string $name = 'Mine'): PricingFormula
    {
        return PricingFormula::create(['shop_id' => ($shop ?? $this->shop)->id, 'name' => $name, 'expression' => $expression]);
    }

    /** 5% GST product; MRP 105 is ₹100 without GST. */
    private function batch(array $attrs, string $no = 'B1'): Batch
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id, 'price' => 0,
            'universal_product_id' => UniversalProduct::factory()->create(['gst_rate' => 5])->id]);

        return Batch::create($attrs + ['shop_id' => $this->shop->id, 'product_id' => $product->id, 'batch_no' => $no,
            'quantity' => 100, 'expiry_date' => now()->addYear()]);
    }

    public function test_formula_is_saved_checked_and_named_once_per_shop(): void
    {
        $this->in()->post(self::URL, ['name' => 'A', 'expression' => 'COST * 1.1'])->assertSessionHasNoErrors();
        $this->in()->post(self::URL, ['name' => 'A', 'expression' => 'COST'])->assertSessionHasErrors('name');
        $this->in()->post(self::URL, ['name' => 'B', 'expression' => 'COST *'])->assertSessionHasErrors('expression');

        $formula = PricingFormula::sole();
        $this->in()->put(self::URL."/{$formula->id}", ['name' => 'A', 'expression' => 'COST * 1.2'])->assertSessionHasNoErrors();
        $this->assertSame('COST * 1.2', $formula->fresh()->expression);

        $this->in()->get(self::URL)->assertInertia(fn (Assert $page) => $page
            ->component('PricingFormula/Index')
            ->has('formulas', 1)->where('formulas.0.active', false)
            ->has('changes', 2)->where('changes.0.action', 'edited')->where('changes.0.user', $this->owner->name)
            ->where('can_manage_pricing', true));
    }

    public function test_bill_uses_the_active_formula_and_old_bills_keep_their_rate(): void
    {
        $batch = $this->batch(['purchase_price' => 60, 'mrp' => 105]);
        $formula = $this->formula('COST * 1.5');
        $this->in()->post(self::URL."/{$formula->id}/activate")->assertSessionHas('success');

        $customer = Customer::create(['shop_id' => $this->shop->id, 'name' => 'City Chemists', 'dl_number' => 'DL-1']);
        $this->in()->post('/orders', ['customer_id' => $customer->id, 'discount' => 0,
            'items' => [['product' => ['value' => $batch->product_id], 'quantity' => 1]],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame('90.00', Order::with('orderItems')->sole()->orderItems->first()->price);

        $this->in()->put(self::URL."/{$formula->id}", ['name' => 'Mine', 'expression' => 'COST * 1.2']);
        $this->assertSame('90.00', Order::with('orderItems')->sole()->orderItems->first()->price);
        $this->in()->get('/orders/create')->assertInertia(fn (Assert $page) => $page
            ->where('usesFormula', true)
            ->where('products.0.batches.0.rate', 72)
            ->where('products.0.batches.0.rate_source', 'custom_formula'));
    }

    public function test_typed_rate_wins_and_unusable_result_falls_back(): void
    {
        $typed = $this->batch(['purchase_price' => 60, 'mrp' => 105, 'selling_price' => 65]);
        $noCost = $this->batch(['mrp' => 105]);
        $this->in()->post(self::URL.'/'.$this->formula()->id.'/activate');
        $shop = $this->shop->fresh();

        $this->assertSame(['rate' => 65.0, 'source' => 'selling_price'], $typed->priceFor($shop, null, 5));
        $this->assertSame(['rate' => 80.0, 'source' => 'mrp_less_margin'], $noCost->priceFor($shop, null, 5));
    }

    public function test_only_one_formula_is_active_and_it_cannot_be_deleted(): void
    {
        [$a, $b] = [$this->formula('COST * 1.1', name: 'A'), $this->formula('COST * 1.2', name: 'B')];
        $this->in()->post(self::URL."/{$a->id}/activate");
        $this->in()->post(self::URL."/{$b->id}/activate");
        $this->assertSame([$b->id], PricingFormula::where('is_active', true)->pluck('id')->all());

        $this->in()->delete(self::URL."/{$b->id}")->assertSessionHas('error');
        $this->in()->delete(self::URL."/{$a->id}")->assertSessionHas('success');

        $this->in()->post(self::URL.'/deactivate');
        $this->assertSame(Shop::PRICING_MRP_LESS_MARGIN, $this->shop->fresh()->wholesale_pricing);
        $this->in()->delete(self::URL."/{$b->id}")->assertSessionHas('success');
        $this->assertSame(0, PricingFormula::count());
    }

    public function test_preview_shows_the_effect_without_saving(): void
    {
        $this->batch(['purchase_price' => 60, 'mrp' => 105], 'OK');
        $this->batch(['purchase_price' => 1.10, 'mrp' => 3], 'LOSS');
        $this->batch(['mrp' => 105], 'NOCOST');
        $this->batch(['purchase_price' => 60, 'mrp' => 105, 'selling_price' => 70], 'TYPED');

        $this->in()->postJson(self::URL.'/preview', ['expression' => 'ROUND(COST * 1.1)', 'mrp' => 105, 'cost' => 70, 'gst' => 5])
            ->assertOk()
            ->assertJson(['error' => null, 'example' => 77, 'total' => 3, 'below_cost' => 1, 'fallback' => 1, 'changed' => 2])
            ->assertJsonPath('rows.0.batch_no', 'LOSS')
            ->assertJsonPath('rows.0.new', 1)
            ->assertJsonPath('rows.1.batch_no', 'NOCOST')
            ->assertJsonPath('rows.2.old', 80)
            ->assertJsonPath('rows.2.new', 66);
        $this->in()->postJson(self::URL.'/preview', ['expression' => 'COST *'])->assertOk()->assertJsonMissing(['error' => null]);

        $this->assertSame(0, PricingFormula::count());
        $this->assertSame(Shop::PRICING_MRP_LESS_MARGIN, $this->shop->fresh()->wholesale_pricing);
    }

    public function test_only_the_owner_of_a_wholesale_shop_has_access(): void
    {
        $formula = $this->formula();
        $staff = User::factory()->create();
        $this->shop->users()->attach($staff->id, ['role' => ShopUser::Shop_ROLES['staff']]);
        $retail = $this->makeShop(Shop::TYPE_RETAIL);

        foreach ([[$this->shop, $staff], [$this->shop, User::factory()->create()], [$retail, $this->owner]] as [$shop, $user]) {
            $this->in($shop, $user)->get(self::URL)->assertForbidden();
            $this->in($shop, $user)->post(self::URL, ['name' => 'X', 'expression' => 'COST'])->assertForbidden();
            $this->in($shop, $user)->put(self::URL."/{$formula->id}", ['name' => 'X', 'expression' => 'COST'])->assertForbidden();
            $this->in($shop, $user)->delete(self::URL."/{$formula->id}")->assertForbidden();
            $this->in($shop, $user)->post(self::URL."/{$formula->id}/activate")->assertForbidden();
            $this->in($shop, $user)->post(self::URL.'/deactivate')->assertForbidden();
            $this->in($shop, $user)->postJson(self::URL.'/preview', ['expression' => 'COST'])->assertForbidden();
        }
    }

    public function test_formula_of_another_shop_cannot_be_touched(): void
    {
        $foreign = $this->formula('COST', $this->makeShop());

        $this->in()->put(self::URL."/{$foreign->id}", ['name' => 'X', 'expression' => 'COST*2'])->assertNotFound();
        $this->in()->post(self::URL."/{$foreign->id}/activate")->assertNotFound();
        $this->in()->delete(self::URL."/{$foreign->id}")->assertNotFound();
        $this->assertSame('COST', $foreign->fresh()->expression);
    }

    public function test_shop_settings_keep_the_formula_and_can_switch_away_and_back(): void
    {
        $save = fn (string $method) => $this->in()->put("/shops/{$this->shop->id}", ['name' => $this->shop->name, 'wholesale_pricing' => $method]);

        $save(Shop::PRICING_CUSTOM_FORMULA)->assertSessionHasErrors('wholesale_pricing'); // none picked yet
        $formula = $this->formula();
        $this->in()->post(self::URL."/{$formula->id}/activate");
        $save(Shop::PRICING_CUSTOM_FORMULA)->assertSessionHasNoErrors();
        $this->assertSame($formula->id, $this->shop->fresh()->activeFormula()?->id);

        $save(Shop::PRICING_COST_PLUS_MARKUP)->assertSessionHasNoErrors();
        $this->assertNull($this->shop->fresh()->activeFormula());
        $save(Shop::PRICING_CUSTOM_FORMULA)->assertSessionHasNoErrors();
        $this->assertSame($formula->id, $this->shop->fresh()->activeFormula()?->id);
    }
}
