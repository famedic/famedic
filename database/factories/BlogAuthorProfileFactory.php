<?php

namespace Database\Factories;

use App\Models\Administrator;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class BlogAuthorProfileFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->name();

        return [
            'administrator_id' => null,
            'display_name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(100, 99999),
            'headline' => 'Equipo médico Famedic',
            'bio' => fake()->sentence(12),
            'is_active' => true,
        ];
    }

    public function forAdministrator(Administrator $administrator): static
    {
        return $this->state(['administrator_id' => $administrator->id]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
