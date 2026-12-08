<?php

namespace Database\Factories;

use App\Models\Person;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Teacher> */
class TeacherFactory extends Factory
{
    public function definition(): array
    {
        return [
            'person_id' => fn (array $attrs) => Person::factory()->create(['institution_id' => $attrs['institution_id']])->id,
            'employee_code' => fake()->unique()->bothify('DOC-####'),
            'contract_type' => 'full_time',
            'max_weekly_hours' => 22,
            'status' => 'active',
        ];
    }
}
