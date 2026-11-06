<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Repository>
 */
class RepositoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->slug(2);

        return [
            'project_id' => Project::factory(),
            'name' => $name,
            'url' => "https://example.com/{$name}.git",
            'default_branch' => 'main',
        ];
    }
}
