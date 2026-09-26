<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Sprint>
 */
class SprintFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->sentence(3);

        return [
            'project_id' => Project::factory(),
            'slug' => Str::slug($name).'-'.fake()->unique()->randomNumber(5),
            'name' => $name,
            'goal' => fake()->paragraph(),
            'start_date' => '2026-09-28',
            'end_date' => '2026-10-02',
            'acceptance_criteria' => [['text' => fake()->sentence(), 'done' => false]],
            'risks' => null,
            'status' => SprintStatus::PROPOSED,
            'shaped_by' => null,
            'approved_by' => null,
            'approved_at' => null,
        ];
    }
}
