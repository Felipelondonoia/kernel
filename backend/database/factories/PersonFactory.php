<?php

namespace Database\Factories;

use App\Models\Institution;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Personas ficticias. Los documentos usan el prefijo 99 para no coincidir con documentos reales.
 *
 * @extends Factory<Person>
 */
class PersonFactory extends Factory
{
    public function definition(): array
    {
        return [
            'institution_id' => Institution::factory(),
            'document_type' => 'CC',
            'document_number' => '99'.fake()->unique()->numerify('########'),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'birth_date' => fake()->dateTimeBetween('-60 years', '-18 years')->format('Y-m-d'),
            'email' => fake()->unique()->safeEmail(),
        ];
    }
}
