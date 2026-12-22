<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Shop>
 */
class ShopFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'user_id' => \App\Models\User::factory(),
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name).'-'.fake()->unique()->numberBetween(1, 999999),
            'type' => 1,
            'gst_number' => fake()->unique()->numerify('19FACTO####F1Z5'),
        ];
    }

    /** A shop without a GSTIN, which may not charge GST. */
    public function gstUnregistered(): static
    {
        return $this->state(['gst_number' => null]);
    }
}
