<?php

namespace Database\Factories;

use App\Enums\BlogArticleStatus;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class BlogArticleFactory extends Factory
{
    public function definition(): array
    {
        $title = Str::ucfirst(fake()->unique()->words(5, true));

        return [
            'title' => $title,
            'slug' => Str::slug($title).'-'.fake()->unique()->numberBetween(100, 99999),
            'excerpt' => fake()->sentence(14),
            'blog_author_profile_id' => BlogAuthorProfile::factory(),
            'blog_category_id' => BlogCategory::factory(),
            'content' => [
                'version' => 1,
                'blocks' => [
                    ['id' => 'p1', 'type' => 'paragraph', 'data' => ['text' => fake()->paragraph()]],
                ],
            ],
            'status' => BlogArticleStatus::Draft,
            'published_at' => null,
        ];
    }

    public function published(?\DateTimeInterface $at = null): static
    {
        return $this->state(fn () => [
            'status' => BlogArticleStatus::Published,
            'published_at' => $at ?? now()->subDay(),
            'first_published_at' => $at ?? now()->subDay(),
        ]);
    }
}
