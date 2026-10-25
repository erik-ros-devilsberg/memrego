<?php

namespace Database\Factories;

use App\Models\Sprint;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkPackage>
 */
class WorkPackageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sprint_id' => Sprint::factory(),
            'position' => fake()->unique()->numberBetween(1, 1_000_000),
            'title' => fake()->sentence(),
            'status' => WorkPackageStatus::OPEN,
            'assignee_id' => null,
        ];
    }
}
