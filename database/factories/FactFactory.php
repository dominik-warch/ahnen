<?php

namespace Database\Factories;

use App\FactStatus;
use App\FactType;
use App\Models\Fact;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Fact>
 */
class FactFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_type' => 'person',
            'subject_id' => fn (): int => Person::create()->id,
            'type' => FactType::Surname,
            'value' => fake()->lastName(),
            'status' => FactStatus::Unchecked,
            'is_primary' => false,
        ];
    }
}
