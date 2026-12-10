<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\PostRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PostRevision> */
class PostRevisionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'post_id' => Post::factory(),
            'title' => fake()->sentence(4),
            'body_md' => fake()->paragraph(),
        ];
    }
}
