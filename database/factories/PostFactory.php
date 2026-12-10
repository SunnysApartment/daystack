<?php

namespace Database\Factories;

use App\Enums\PostStatus;
use App\Enums\Visibility;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Post> */
class PostFactory extends Factory
{
    public function definition(): array
    {
        return [
            'author_id' => User::factory(),
            'visibility' => Visibility::Public,
            'status' => PostStatus::Published,
            'title' => fake()->sentence(4),
            'body_md' => fake()->paragraphs(2, true),
            'published_at' => now(),
        ];
    }
}
