<?php

namespace Database\Factories;

use App\Models\Institution;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Institution> */
class InstitutionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('INS-####')),
            'name' => 'Institución Ficticia '.fake()->unique()->numerify('###'),
            'institution_type' => 'school',
            'timezone' => 'America/Bogota',
            'is_active' => true,
        ];
    }
}
