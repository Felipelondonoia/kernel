<?php

namespace Database\Factories;

use App\Models\Institution;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Subject> */
class SubjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'institution_id' => Institution::factory(),
            'code' => strtoupper(fake()->unique()->bothify('S??##')),
            'name' => 'Asignatura '.fake()->unique()->numerify('###'),
            'default_weekly_hours' => 3,
            'is_active' => true,
        ];
    }
}
