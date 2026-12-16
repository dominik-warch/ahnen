<?php

namespace Database\Factories;

use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Source>
 */
class SourceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Kirchenbuch '.fake()->city().' '.fake()->year(),
            'description' => fake()->sentence(),
            'url' => fake()->url(),
        ];
    }
}
