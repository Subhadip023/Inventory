<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\UniversalProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'universal_product_id' => UniversalProduct::factory(),
            'sku' => fake()->unique()->ean13(),
            'price' => fake()->randomFloat(2, 1, 100),
        ];
    }
}
