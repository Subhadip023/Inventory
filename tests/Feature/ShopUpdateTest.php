<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const OPTIONAL = [
        'shop_email' => 'shop@example.com', 'shop_phone_number' => '9876543210', 'gst_number' => '19ABCDE1234F1Z5',
        'pan_number' => 'ABCDE1234F', 'registration_number' => 'DL-1', 'reg_upi_id' => 'old@upi', 'pincode' => '700001',
        'landmark' => 'Near park', 'street_number' => '12', 'street_name' => 'Main Road',
    ];

    private const FIXED = [
        'type' => 2, 'wholesale_margin' => '15.00', 'wholesale_pricing' => 'cost_plus_markup', 'wholesale_markup' => '12.00',
        'city' => '5', 'state' => '6', 'country' => '7', 'logo' => 'shop/logo.png', 'registration_certificate' => 'shop_certificate/a.pdf',
    ];

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $owner = User::factory()->create();
        $this->shop = Shop::factory()->create(self::OPTIONAL + self::FIXED + ['user_id' => $owner->id]);
        $this->shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);
        $this->actingAs($owner);
    }

    private function save(array $data)
    {
        return $this->put("/shops/{$this->shop->id}", ['name' => $this->shop->name] + $data);
    }

    private function assertShop(array $expected): void
    {
        $this->assertEquals($expected, $this->shop->fresh()->only(array_keys($expected)));
    }

    public function test_optional_fields_can_be_cleared(): void
    {
        $this->save(array_fill_keys(array_keys(self::OPTIONAL), ''))->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertShop(array_fill_keys(array_keys(self::OPTIONAL), null) + self::FIXED);
    }

    public function test_fields_that_are_not_sent_are_kept(): void
    {
        $this->save([])->assertSessionHas('success');

        $this->assertShop(self::OPTIONAL + self::FIXED);
    }

    public function test_blank_city_keeps_the_saved_location(): void
    {
        $this->save(['city' => '', 'state' => 9, 'country' => 9])->assertSessionHas('success');
        $this->assertShop(self::FIXED);

        $this->save(['city' => 1, 'state' => 2, 'country' => 3])->assertSessionHas('success');
        $this->assertShop(['city' => '1', 'state' => '2', 'country' => '3']);
    }

    public function test_blank_pricing_is_refused_where_it_is_used(): void
    {
        $this->save(['wholesale_margin' => ''])->assertSessionHasErrors('wholesale_margin');
        $this->save(['wholesale_pricing' => 'cost_plus_markup', 'wholesale_markup' => ''])->assertSessionHasErrors('wholesale_markup');
        $this->save(['wholesale_pricing' => 'mrp_less_margin', 'wholesale_markup' => ''])->assertSessionHasNoErrors();
        $this->save(['type' => '', 'wholesale_pricing' => ''])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertShop(['type' => 2, 'wholesale_margin' => '15.00', 'wholesale_pricing' => 'mrp_less_margin', 'wholesale_markup' => '12.00']);
    }
}
