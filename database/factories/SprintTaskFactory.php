<?php

namespace Database\Factories;

use App\Models\Sprint;
use App\Models\SprintTask;
use App\Models\SprintTaskStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SprintTask>
 */
class SprintTaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sprint_id' => Sprint::factory(),
            'position' => fake()->unique()->numberBetween(1, 1_000_000),
            'text' => fake()->sentence(),
            'status' => SprintTaskStatus::OPEN,
            'assignee_id' => null,
        ];
    }
}
