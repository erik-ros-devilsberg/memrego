<?php

namespace Database\Factories;

use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'slug' => Str::slug($name).'-'.fake()->unique()->randomNumber(5),
            'name' => $name,
            'description' => fake()->sentence(),
            'kind' => fake()->randomElement(['brand', 'oss', 'agentic', 'internal']),
            'status' => 'active',
            'repo_url' => null,
            'config' => [],
        ];
    }
}
